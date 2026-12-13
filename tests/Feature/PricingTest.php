<?php

namespace Tests\Feature;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\MixedCarton;
use App\Domain\Pricing\OfferMath;
use App\Domain\Pricing\OfferResolver;
use App\Domain\Pricing\Shipping;
use App\Domain\Pricing\Tax;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\OfferTarget;
use App\Enums\OfferType;
use App\Enums\OfferUnitScope;
use App\Enums\SellingUnitType;
use App\Enums\ShippingMethod;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Company;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Worked examples from docs/05 §10 used as fixtures. */
class PricingTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(now()->year, 12, 10)->setTime(12, 0));
        $this->seedCatalog();

        $company = Company::create(['legal_name' => 'Test LLC', 'display_name' => 'Test Store', 'business_type' => 'beauty_supply', 'status' => CompanyStatus::Approved]);
        $this->buyer = User::factory()->create(['company_id' => $company->id, 'company_role' => CompanyRole::Owner]);
    }

    private function product(string $sku): Product
    {
        return Product::with(['variants', 'sellingUnits', 'category', 'brand', 'media'])->where('item_number', $sku)->firstOrFail();
    }

    private function color(Product $p, string $name): int
    {
        return $p->variants->firstWhere('name', $name)->id;
    }

    private function addDesignCart(): void
    {
        $carts = app(CartService::class);
        $mx488 = $this->product('MX488');
        $b321 = $this->product('321');
        $b238 = $this->product('238');

        $carts->addLine($this->buyer, $mx488, $mx488->unit(SellingUnitType::Display), [$mx488->variants->first()->id => 6]);
        $carts->addLine($this->buyer, $b321, $b321->unit(SellingUnitType::Single), [$this->color($b321, 'Pink') => 24, $this->color($b321, 'Black') => 24, $this->color($b321, 'Lime') => 12]);
        $carts->addLine($this->buyer, $b238, $b238->unit(SellingUnitType::Single), [$this->color($b238, 'Pink') => 24, $this->color($b238, 'Black') => 24]);
        $blocks = collect(['MX488', 'MX4102', 'MX471', 'SH188-02'])->map(fn ($s) => ['product_id' => $this->product($s)->id])->all();
        $carts->addMixedCarton($this->buyer, $blocks, 2);
    }

    public function test_the_design_cart_totals_match_the_artboard(): void
    {
        $this->addDesignCart();
        $summary = app(CartPricer::class)->price(app(CartService::class)->cartFor($this->buyer));

        $this->assertSame(32880, $summary->regularCents);
        $this->assertSame(4176, $summary->discountCents);
        $this->assertSame(28704, $summary->subtotalCents);
        $this->assertSame(2500, Shipping::cost(ShippingMethod::Ground, $summary->subtotalCents));
        $this->assertSame(31204, $summary->subtotalCents + Shipping::cost(ShippingMethod::Ground, $summary->subtotalCents));
        $this->assertSame(33204, $summary->subtotalCents + Shipping::cost(ShippingMethod::Express, $summary->subtotalCents));
        $this->assertSame(28704, $summary->subtotalCents + Shipping::cost(ShippingMethod::Pickup, $summary->subtotalCents));
        $this->assertTrue($summary->meetsMinimum());
        $this->assertSame('Add $212.96 more for free shipping.', $summary->progress()['note']);
    }

    public function test_buy_five_get_one_lines_and_hints(): void
    {
        $offer = new Offer(['type' => OfferType::BuyXGetOne, 'value' => 5]);
        $cases = [4 => [9600, 'every 6th display is free'], 5 => [12000, 'add 1 more and it is free'], 6 => [12000, '1 display free · every 6th display is free'], 12 => [24000, '2 displays free · every 6th display is free']];

        foreach ($cases as $q => [$total, $hint]) {
            $price = OfferMath::apply($offer, 2400, $q, SellingUnitType::Display);
            $this->assertSame($total, $price->totalCents, "q=$q");
            $this->assertSame($hint, OfferMath::hint($price, 'display'), "q=$q");
        }
    }

    public function test_percent_offers_round_the_unit_price_half_up(): void
    {
        $offer = new Offer(['type' => OfferType::Percent, 'value' => 2000]);
        $this->assertSame(66, OfferMath::apply($offer, 83, 1, SellingUnitType::Single)->effectiveUnitCents);
        $this->assertSame(112, OfferMath::apply($offer, 140, 1, SellingUnitType::Single)->effectiveUnitCents);
    }

    public function test_offers_do_not_combine_and_the_best_one_wins(): void
    {
        $b321 = $this->product('321');
        // A weaker product offer next to the 20% hair-beads category offer.
        $weak = Offer::create(['name' => 'Ten cents', 'type' => OfferType::Amount, 'value' => 10, 'target_type' => OfferTarget::Products, 'unit_scope' => OfferUnitScope::Any, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $weak->targets()->create(['target_id' => $b321->id]);
        app(OfferResolver::class)->flush();

        $price = app(OfferResolver::class)->price($b321, $b321->unit(SellingUnitType::Single), 6);
        $this->assertSame('Holiday hair beads', $price->offer?->name);
        $this->assertSame(480, $price->totalCents);
    }

    public function test_unit_scope_min_qty_and_dates_are_respected(): void
    {
        $mx488 = $this->product('MX488');
        $resolver = app(OfferResolver::class);

        // The Muxi Lumina buy-5-get-1 is for displays only.
        $this->assertNull($resolver->best($mx488, $mx488->unit(SellingUnitType::Single), 12));
        // The carton deal only applies to cartons.
        $this->assertSame(129600, $resolver->price($mx488, $mx488->unit(SellingUnitType::Carton), 1)->totalCents);

        $this->travelTo(now()->addYears(2));
        $resolver->flush();
        $this->assertNull($resolver->best($mx488, $mx488->unit(SellingUnitType::Carton), 1), 'ended offers no longer apply');
    }

    public function test_minimum_order_blocks_checkout(): void
    {
        $b321 = $this->product('321');
        app(CartService::class)->addLine($this->buyer, $b321, $b321->unit(SellingUnitType::Single), [$this->color($b321, 'Pink') => 60]);
        $summary = app(CartPricer::class)->price(app(CartService::class)->cartFor($this->buyer));

        $this->assertSame(4800, $summary->subtotalCents);
        $this->assertFalse($summary->meetsMinimum());
        $this->assertSame('Add $202.00 more to check out.', $summary->progress()['note']);
    }

    public function test_free_shipping_starts_exactly_at_the_threshold(): void
    {
        $this->assertSame(0, Shipping::cost(ShippingMethod::Ground, 50000));
        $this->assertSame(2500, Shipping::cost(ShippingMethod::Ground, 49999));
        $this->assertSame(4500, Shipping::cost(ShippingMethod::Express, 90000));
        $this->assertFalse(Shipping::isAvailable(ShippingMethod::Express, groundOnly: true));
    }

    public function test_mixed_carton_rules_and_price(): void
    {
        $ids = fn (array $skus) => collect($skus)->map(fn ($s) => $this->product($s))->keyBy('id')->all();
        $gloss = $ids(['MX488', 'MX4102', 'MX471', 'SH188-02', 'MX425']);
        $keys = array_keys($gloss);

        $this->assertNull(MixedCarton::validate(array_fill_keys(array_slice($keys, 0, 4), 6), $gloss));
        $this->assertSame(4800, MixedCarton::price(array_fill_keys(array_slice($keys, 0, 4), 6), $gloss));
        $this->assertStringContainsString('up to 4 products', MixedCarton::validate(array_fill_keys($keys, 6), $gloss) ?? '');
        $this->assertStringContainsString('18 of 24', MixedCarton::validate(array_fill_keys(array_slice($keys, 0, 3), 6), $gloss) ?? '');

        $perfume = $ids(['AF-9PM-100']);
        $this->assertNotNull(MixedCarton::validate([array_key_first($perfume) => 24], $perfume), 'perfume never goes in a mixed carton');

        Settings::set('mixed_carton', ['cross_category' => false]);
        $mixed = $ids(['MX488', 'MX4102', '321', '238']);
        $this->assertSame('Every product in a carton must come from the same category.', MixedCarton::validate(array_fill_keys(array_keys($mixed), 6), $mixed));

        Settings::set('mixed_carton', ['pricing_mode' => 'fixed', 'fixed_price_cents' => 4800, 'extra_discount_bp' => 1000, 'cross_category' => true]);
        $this->assertSame(4320, MixedCarton::price(array_fill_keys(array_slice($keys, 0, 4), 6), $gloss));
    }

    public function test_tax_is_zero_with_a_current_certificate_and_charged_without(): void
    {
        $company = $this->buyer->company;
        $this->assertSame(['exempt' => false, 'rate_bp' => 625, 'cents' => 1794], Tax::quote($company, 28704, 'TX'));

        $company->documents()->create(['type' => 'resale_certificate', 'disk' => 'local', 'path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'status' => 'accepted', 'expires_at' => now()->addYear()]);
        $this->assertSame(['exempt' => true, 'rate_bp' => 0, 'cents' => 0], Tax::quote($company->fresh(), 28704, 'TX'));
    }

    public function test_quantities_must_follow_the_order_step_and_stock(): void
    {
        $b238 = $this->product('238');
        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('steps of 12');
        app(CartService::class)->addLine($this->buyer, $b238, $b238->unit(SellingUnitType::Single), [$this->color($b238, 'Pink') => 18]);
    }

    public function test_quick_order_parses_lines_and_reports_errors(): void
    {
        $results = app(CartService::class)->quickOrder($this->buyer, "MX488, 2 displays\n238, 48 packs\nNOPE, 3\n238, 5 packs");

        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
        $this->assertFalse($results[2]['ok']);
        $this->assertStringContainsString('No active product', $results[2]['message']);
        $this->assertFalse($results[3]['ok']);
    }
}

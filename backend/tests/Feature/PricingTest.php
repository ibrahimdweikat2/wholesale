<?php

namespace Tests\Feature;

use App\Domain\Pricing\CartPricer;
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

    private function addExampleCart(): void
    {
        $carts = app(CartService::class);
        $mx488 = $this->product('MX488');
        $b321 = $this->product('321');
        $b238 = $this->product('238');

        $carts->addLine($this->buyer, $mx488, $mx488->unit(SellingUnitType::Single), [$mx488->variants->first()->id => 6]);
        $carts->addLine($this->buyer, $b321, $b321->unit(SellingUnitType::Single), [$this->color($b321, 'Pink') => 24, $this->color($b321, 'Black') => 24, $this->color($b321, 'Lime') => 12]);
        $carts->addLine($this->buyer, $b238, $b238->unit(SellingUnitType::Single), [$this->color($b238, 'Pink') => 24, $this->color($b238, 'Black') => 24]);
        $mx471 = $this->product('MX471');
        $carts->addLine($this->buyer, $mx471, $mx471->unit(SellingUnitType::Single), [$mx471->variants->first()->id => 4]);
    }

    public function test_the_example_cart_totals(): void
    {
        $this->addExampleCart();
        $summary = app(CartPricer::class)->price(app(CartService::class)->cartFor($this->buyer));

        $this->assertSame(32880, $summary->regularCents);
        $this->assertSame(4176, $summary->discountCents);
        $this->assertSame(28704, $summary->subtotalCents);
        $this->assertSame(2500, Shipping::cost(ShippingMethod::Ground, $summary->subtotalCents));
        $this->assertSame(31204, $summary->subtotalCents + Shipping::cost(ShippingMethod::Ground, $summary->subtotalCents));
        $this->assertSame(33204, $summary->subtotalCents + Shipping::cost(ShippingMethod::Express, $summary->subtotalCents));
        $this->assertSame(28704, $summary->subtotalCents + Shipping::cost(ShippingMethod::Pickup, $summary->subtotalCents));
        $this->assertTrue($summary->meetsMinimum());
        $this->assertFalse($summary->hasFreeShipping());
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

    public function test_buy_five_get_one_counts_dozens_when_sold_by_the_dozen(): void
    {
        // Lip gloss: the dozen is the unit. Hair beads: priced per pack, 12 packs count as one.
        $offer = new Offer(['type' => OfferType::BuyXGetOne, 'value' => 5]);
        $cases = [1 => 'every 6th dozen is free', 5 => 'add 1 more dozen and it is free', 6 => '1 dozen free · every 6th dozen is free', 12 => '2 dozen free · every 6th dozen is free'];

        foreach ([['MX488', 1], ['486', 12]] as [$sku, $perDozen]) {
            $product = $this->product($sku);
            $unit = $product->unit(SellingUnitType::Single);
            foreach ($cases as $dozens => $hint) {
                $price = OfferMath::apply($offer, $unit->price_cents, $dozens * $perDozen, $unit->type, $unit->lot());
                $this->assertSame(($dozens - intdiv($dozens, 6)) * $perDozen * $unit->price_cents, $price->totalCents, "$sku, $dozens dozen");
                $this->assertSame($hint, OfferMath::hint($price, $unit->soldBy($product), $unit->lot()), "$sku, $dozens dozen");
            }
        }

        $mx488 = $this->product('MX488');
        $this->assertSame(12000, app(OfferResolver::class)->price($mx488, $mx488->unit(SellingUnitType::Single), 6)->totalCents, 'the running Muxi Lumina offer');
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

        $price = app(OfferResolver::class)->price($b321, $b321->unit(SellingUnitType::Single), 12);
        $this->assertSame('Holiday hair beads', $price->offer?->name);
        $this->assertSame(960, $price->totalCents);
    }

    public function test_unit_scope_min_qty_and_dates_are_respected(): void
    {
        $perfume = $this->product('AF-9PM-100');
        $resolver = app(OfferResolver::class);

        // The carton deal only applies to cartons, not to single bottles.
        $this->assertNull($resolver->best($perfume, $perfume->unit(SellingUnitType::Single), 24));
        $this->assertSame(48600, $resolver->price($perfume, $perfume->unit(SellingUnitType::Carton), 1)->totalCents);

        $this->travelTo(now()->addYears(2));
        $resolver->flush();
        $this->assertNull($resolver->best($perfume, $perfume->unit(SellingUnitType::Carton), 1), 'ended offers no longer apply');
    }

    /** @param array<string, mixed> $data */
    private function offerFor(Product $product, array $data): Offer
    {
        $offer = Offer::create($data + ['name' => 'Buy more', 'type' => OfferType::Percent, 'value' => 1000, 'target_type' => OfferTarget::Products, 'unit_scope' => OfferUnitScope::Single, 'show_on_sales' => true, 'starts_at' => now()->subDay(), 'ends_at' => now()->setDate(now()->year, 12, 31)]);
        $offer->targets()->create(['target_id' => $product->id]);
        app(OfferResolver::class)->flush();

        return $offer;
    }

    /** @return array<string, mixed> what the store sends about the unit a product is sold by */
    private function shown(Product $product): array
    {
        app()->forgetInstance(OfferResolver::class);

        return $this->actingAs($this->buyer)->getJson('/api/products/'.$product->slug)->assertOk()->json('product.units.0');
    }

    public function test_an_offer_with_a_minimum_shows_the_price_the_cart_charges(): void
    {
        $perfume = $this->product('AF-9PM-100');
        $bottle = $perfume->unit(SellingUnitType::Single);
        $bottle->update(['price_cents' => 2000]);
        $this->offerFor($perfume, ['min_qty' => 10]);

        $unit = $this->shown($perfume);
        $this->assertSame([2000, 2000, '10% off from 10 bottles'], [$unit['price'], $unit['effective'], $unit['deal']]);
        $this->assertSame([['from' => 10, 'price' => 1800]], $unit['later']);

        $resolver = app(OfferResolver::class);
        $bottle = $this->product('AF-9PM-100')->unit(SellingUnitType::Single);
        foreach ([1 => 2000, 9 => 2000, 10 => 1800, 24 => 1800] as $qty => $each) {
            $this->assertSame($qty * $each, $resolver->price($perfume, $bottle, $qty)->totalCents, "$qty bottles");
        }
    }

    public function test_a_second_offer_without_a_minimum_is_the_price_until_the_better_one_starts(): void
    {
        $perfume = $this->product('AF-9PM-100');
        $perfume->unit(SellingUnitType::Single)->update(['price_cents' => 2000]);
        $this->offerFor($perfume, ['value' => 1000]);
        $this->offerFor($perfume, ['value' => 2000, 'min_qty' => 10]);
        $this->offerFor($perfume, ['value' => 500, 'min_qty' => 5]); // never the best one

        $unit = $this->shown($perfume);
        $this->assertSame([1800, '20% off from 10 bottles'], [$unit['effective'], $unit['deal']]);
        $this->assertSame([['from' => 10, 'price' => 1600]], $unit['later']);
        $this->assertCount(3, $unit['offers']);
    }

    public function test_a_minimum_of_hair_beads_is_shown_in_dozens(): void
    {
        Offer::query()->update(['paused_at' => now()]);
        $beads = $this->product('321');
        $offer = $this->offerFor($beads, ['min_qty' => 3]);

        // The number of the offer counts dozens, as the store orders them. So do the prices.
        $unit = $this->shown($beads);
        $this->assertSame([1200, '10% off from 3 dozen'], [$unit['effective'], $unit['deal']]);
        $this->assertSame([['from' => 3, 'price' => 1080]], $unit['later']);
        $price = fn (int $packs) => app(OfferResolver::class)->price($beads, $beads->unit(SellingUnitType::Single), $packs)->totalCents;
        $this->assertSame([2400, 3240], [$price(24), $price(36)]);

        // One dozen is already enough: nothing to wait for.
        $offer->update(['min_qty' => 1]);
        $unit = $this->shown($beads);
        $this->assertSame([1080, '10% off', []], [$unit['effective'], $unit['deal'], $unit['later']]);
    }

    public function test_dollars_off_hair_beads_are_off_the_dozen(): void
    {
        Offer::query()->update(['paused_at' => now()]);
        $beads = $this->product('321');
        $offer = $this->offerFor($beads, ['type' => OfferType::Amount, 'value' => 200]);

        $this->assertSame(1000, $this->shown($beads)['effective'], '$12.00 a dozen, $2.00 off');
        $price = fn (int $packs) => app(OfferResolver::class)->price($beads, $beads->unit(SellingUnitType::Single), $packs);
        $this->assertSame([1000, 2000], [$price(12)->totalCents, $price(24)->totalCents]);

        // $1.00 cannot be divided by 12 packs. The dozen is still exactly $1.00 less.
        $offer->update(['value' => 100]);
        app(OfferResolver::class)->flush();
        $this->assertSame([1100, 3300], [$price(12)->totalCents, $price(36)->totalCents]);

        // An older offer that takes off everything is left out. Nothing is ever free by mistake.
        $offer->update(['value' => 1200]);
        app(OfferResolver::class)->flush();
        $this->assertSame([1200, null], [$price(12)->totalCents, $price(12)->offer]);
    }

    public function test_an_offer_that_makes_a_product_free_is_refused(): void
    {
        $beads = $this->product('321');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'company_id' => null, 'company_role' => null]));
        $save = fn (array $change) => $this->postJson('/api/admin/offers', $change + ['name' => 'Too much', 'type' => 'amount', 'value' => '12', 'target_type' => 'products', 'target_ids' => [$beads->id], 'unit_scope' => 'any']);

        $save([])->assertJsonPath('errors.value.0', fn (string $m) => str_contains($m, 'costs $12.00 a dozen, so it would be free'));
        $save(['type' => 'percent', 'value' => '100'])->assertJsonPath('errors.value.0', 'With 100% off it would be free. Write a smaller number.');
        $this->assertSame(0, Offer::where('name', 'Too much')->count());

        $save(['value' => '11.99'])->assertOk();
        $this->assertSame(1199, Offer::where('name', 'Too much')->value('value'));
    }

    public function test_saved_offers_on_hair_beads_keep_their_price_when_they_count_dozens(): void
    {
        $beads = $this->product('321');
        $perfume = $this->product('AF-9PM-100');
        $dollar = $this->offerFor($beads, ['type' => OfferType::Amount, 'value' => 10, 'min_qty' => 30]);
        $percent = $this->offerFor($beads, ['min_qty' => 24]);
        $bottles = $this->offerFor($perfume, ['type' => OfferType::Amount, 'value' => 200, 'min_qty' => 6]);
        $both = $this->offerFor($beads, ['type' => OfferType::Amount, 'value' => 10]);
        $both->targets()->create(['target_id' => $perfume->id]);

        $migration = require database_path('migrations/2026_12_25_000400_count_offers_by_the_dozen.php');
        $now = fn () => array_map(fn (Offer $o) => [$o->fresh()->value, $o->fresh()->min_qty], [$dollar, $percent, $bottles, $both]);
        $migration->up();
        $this->assertSame([[120, 3], [1000, 2], [200, 6], [10, null]], $now(), '10 cents off a pack are $1.20 off a dozen');
        $migration->down();
        $this->assertSame([[10, 36], [1000, 24], [200, 6], [10, null]], $now());
    }

    public function test_the_minimum_is_named_where_the_offer_is_advertised(): void
    {
        Offer::query()->update(['paused_at' => now()]);
        $perfume = $this->product('AF-9PM-100');
        $perfume->unit(SellingUnitType::Single)->update(['price_cents' => 2000]);
        $this->offerFor($perfume, ['min_qty' => 10]);

        // Visitors see no price, but they read what the offer asks for.
        $this->getJson('/api/products/'.$perfume->slug)->assertOk()
            ->assertJsonPath('product.deal', '10% off from 10 bottles')
            ->assertJsonPath('product.offerLink', '10% off from 10 bottles until December 31');
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('offers.0.detail', 'From 10 bottles, until December 31');
        $this->getJson('/api/home')->assertOk()->assertJsonPath('posters.items.0.line', 'New price from 10 bottles, until December 31.');

        $this->actingAs($this->buyer)->getJson('/api/home')->assertOk()
            ->assertJsonPath('posters.items.0.line', '$18.00 a bottle when you buy 10 bottles or more, in place of $20.00, until December 31.');
    }

    public function test_minimum_order_blocks_checkout(): void
    {
        Settings::set('order_rules', ['minimum_enabled' => true]);
        $b321 = $this->product('321');
        app(CartService::class)->addLine($this->buyer, $b321, $b321->unit(SellingUnitType::Single), [$this->color($b321, 'Pink') => 60]);
        $summary = app(CartPricer::class)->price(app(CartService::class)->cartFor($this->buyer));

        $this->assertSame(4800, $summary->subtotalCents);
        $this->assertFalse($summary->meetsMinimum());
        $this->assertSame('Add $202.00 more to check out.', $summary->missingText());
    }

    public function test_free_shipping_starts_exactly_at_the_threshold(): void
    {
        $this->assertSame(0, Shipping::cost(ShippingMethod::Ground, 50000));
        $this->assertSame(2500, Shipping::cost(ShippingMethod::Ground, 49999));
        $this->assertSame(4500, Shipping::cost(ShippingMethod::Express, 90000));
        $this->assertFalse(Shipping::isAvailable(ShippingMethod::Express, groundOnly: true));
    }

    public function test_tax_is_zero_with_a_current_certificate_and_charged_without(): void
    {
        $company = $this->buyer->company;
        $this->assertSame(['exempt' => false, 'rate_bp' => 625, 'cents' => 1794, 'missing' => null], Tax::quote($company, 28704, 'TX'));

        $company->documents()->create(['type' => 'resale_certificate', 'disk' => 'local', 'path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'status' => 'accepted', 'expires_at' => now()->addYear()]);
        $this->assertSame(['exempt' => true, 'rate_bp' => 0, 'cents' => 0, 'missing' => null], Tax::quote($company->fresh(), 28704, 'TX'));
    }

    public function test_quantities_must_follow_the_order_step_and_stock(): void
    {
        $b238 = $this->product('238');
        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage('sold by the dozen');
        app(CartService::class)->addLine($this->buyer, $b238, $b238->unit(SellingUnitType::Single), [$this->color($b238, 'Pink') => 18]);
    }

    public function test_quick_order_parses_lines_and_reports_errors(): void
    {
        $results = app(CartService::class)->quickOrder($this->buyer, "MX488, 2 dozen\n238, 48 packs\nNOPE, 3\n238, 5 packs");

        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
        $this->assertFalse($results[2]['ok']);
        $this->assertStringContainsString('We could not find', $results[2]['message']);
        $this->assertFalse($results[3]['ok']);
    }
}

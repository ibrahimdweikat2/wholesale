<?php

namespace Database\Seeders;

use App\Enums\AdminScope;
use App\Enums\ApplicationStatus;
use App\Enums\BusinessType;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SellingUnitType;
use App\Models\CartLine;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellingUnit;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderWorkflow;
use App\Services\PlaceOrder;
use App\Support\Settings;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use LogicException;

/**
 * Demo staff, stores, applications and orders matching the admin artboards.
 * Every demo password is "password", and one account is a super admin: never on a server that others can reach.
 */
class DemoAccountsSeeder extends Seeder
{
    public static function allowed(): bool
    {
        return app()->environment('local', 'testing');
    }

    public function run(CartService $carts, PlaceOrder $place, OrderWorkflow $workflow): void
    {
        if (! self::allowed()) {
            throw new LogicException('The demo accounts all have the password "password", so they are only made when APP_ENV is local.');
        }

        Notification::fake();

        // The demo stores pay by Zelle and check, which are offered only when the store says where the money goes.
        if (Settings::filled('payments.zelle_handle') === null) {
            Settings::set('payments', ['zelle_handle' => 'payments@lumiere.test', 'zelle_name' => 'Demo Wholesale LLC', 'check_payable_to' => 'Demo Wholesale LLC']);
        }

        $staff = [
            ['Owner', 'owner@lumiere.test', Role::SuperAdmin, null],
            ['Admin', 'admin@lumiere.test', Role::Admin, null],
            ['Warehouse lead', 'warehouse@lumiere.test', Role::Admin, AdminScope::Packing],
        ];
        foreach ($staff as [$name, $email, $role, $scope]) {
            User::create(['name' => $name, 'email' => $email, 'password' => 'password', 'role' => $role, 'admin_scope' => $scope, 'email_verified_at' => now()]);
        }
        $admin = User::where('email', 'admin@lumiere.test')->first();

        $stores = [
            'demo' => ['Demo Beauty Supply', BusinessType::BeautySupply, 'buyer@lumiere.test', 'Dana Buyer', ['412 Canal St', 'New Orleans', 'LA', '70130'], '2027-06-30'],
            'glow' => ['Glow Beauty Supply', BusinessType::BeautySupply, 'glow@lumiere.test', 'Grace Lee', ['88 Main St', 'Houston', 'TX', '77002'], '2027-01-31'],
            'crown' => ['Crown Braids Studio', BusinessType::BraidingSalon, 'crown@lumiere.test', 'Carla Brown', ['19 Peachtree Ave', 'Atlanta', 'GA', '30303'], '2027-08-31'],
            'pharmacy' => ['Main Street Pharmacy', BusinessType::Pharmacy, 'pharmacy@lumiere.test', 'Mike Stone', ['5 Main St', 'Baton Rouge', 'LA', '70801'], '2027-09-30'],
            'island' => ['Island Beauty Mart', BusinessType::BeautySupply, 'island@lumiere.test', 'Ivy Moss', ['200 Ocean Dr', 'Miami', 'FL', '33139'], '2027-02-28'],
            'bella' => ['Bella Nail and Beauty', BusinessType::NailSalon, 'bella@lumiere.test', 'Bella Ruiz', ['77 Elm St', 'Dallas', 'TX', '75201'], '2027-10-31'],
            'twist' => ['Twist and Braid Bar', BusinessType::BraidingSalon, 'twist@lumiere.test', 'Tara West', ['31 Bay St', 'Savannah', 'GA', '31401'], '2026-11-30'],
        ];
        /** @var array<string, Company> $companies */
        $companies = [];
        foreach ($stores as $key => [$name, $type, $email, $owner, $addr, $expiry]) {
            $companies[$key] = $this->company($name, $type, $email, $owner, $addr, CompanyStatus::Approved, $expiry, $admin);
        }
        $companies['twist']->update(['status' => CompanyStatus::OnHold, 'hold_reason' => 'Resale certificate expired']);

        // Applications waiting for review (Admin → Applications).
        $this->company('Rose Avenue Beauty', BusinessType::BeautySupply, 'rose@lumiere.test', 'Rosa Diaz', ['14 Rose Ave', 'Shreveport', 'LA', '71101'], CompanyStatus::Pending, null, null, true, 3);
        $this->company('Curl Lab Salon', BusinessType::Salon, 'curl@lumiere.test', 'Cam Lewis', ['9 Curl Rd', 'Austin', 'TX', '78701'], CompanyStatus::Pending, null, null, true, 2);
        $this->company('Kiki Kids Boutique', BusinessType::Boutique, 'kiki@lumiere.test', 'Kiki Park', ['3 Joy Ln', 'Orlando', 'FL', '32801'], CompanyStatus::Pending, null, null, false, 2);
        $this->company('Sunny Corner Store', BusinessType::Convenience, 'sunny@lumiere.test', 'Sam Sun', ['1 Corner St', 'Tampa', 'FL', '33602'], CompanyStatus::Pending, null, null, true, 1);
        $declined = $this->company('Party Favors Online', BusinessType::Online, 'party@lumiere.test', 'Pat Fay', ['600 Web Way', 'Austin', 'TX', '78702'], CompanyStatus::Declined, null, null, false, 18);
        $declined->applications()->update(['status' => ApplicationStatus::Declined, 'decision_note' => 'Online-only shops are not eligible yet.', 'decided_at' => now()->subDays(17)]);

        $P = Product::with(['variants', 'sellingUnits', 'category'])->get()->keyBy('item_number');
        $unit = fn (string $sku, SellingUnitType $t): SellingUnit => $P[$sku]->unit($t) ?? throw new LogicException($sku.' is not sold by the '.$t->value.'.');
        $color = fn (string $sku, string $name) => $P[$sku]->variants->firstWhere('name', $name)->id;
        $first = fn (string $sku) => $P[$sku]->variants->first()->id;

        // [number, company, method, shipping, status, placed date, lines(callback)]
        $orders = [
            ['LW-10420', 'glow', PaymentMethod::Card, 'ground', OrderStatus::Delivered, '-14 days', fn ($u) => [
                $carts->addLine($u, $P['313'], $unit('313', SellingUnitType::Single), [$color('313', 'Clear') => 72, $color('313', 'Black') => 72]),
                $carts->addLine($u, $P['256'], $unit('256', SellingUnitType::Single), [$color('256', 'Natural') => 60]),
                $carts->addLine($u, $P['238'], $unit('238', SellingUnitType::Single), [$color('238', 'Pink') => 72, $color('238', 'Black') => 72]),
            ]],
            ['LW-10431', 'demo', PaymentMethod::Check, 'ground', OrderStatus::Shipped, '-12 days', fn ($u) => [
                $carts->addLine($u, $P['313'], $unit('313', SellingUnitType::Single), [$color('313', 'Pink') => 120]),
                $carts->addLine($u, $P['321'], $unit('321', SellingUnitType::Single), [$color('321', 'Pink') => 60, $color('321', 'Blue') => 60]),
                $carts->addLine($u, $P['256'], $unit('256', SellingUnitType::Single), [$color('256', 'Dark wood') => 60]),
            ]],
            ['LW-10461', 'bella', PaymentMethod::Zelle, 'ground', OrderStatus::Shipped, '-6 days', fn ($u) => [
                $carts->addLine($u, $P['321'], $unit('321', SellingUnitType::Single), [$color('321', 'Black') => 60, $color('321', 'White') => 60]),
                $carts->addLine($u, $P['486'], $unit('486', SellingUnitType::Single), [$color('486', 'Pink') => 60, $color('486', 'Purple') => 60]),
                $carts->addLine($u, $P['238'], $unit('238', SellingUnitType::Single), [$color('238', 'Clear') => 144]),
            ]],
            ['LW-10466', 'pharmacy', PaymentMethod::Check, 'ground', OrderStatus::AwaitingPayment, '-7 days', fn ($u) => [
                $carts->addLine($u, $P['MX488'], $unit('MX488', SellingUnitType::Single), [$first('MX488') => 60]),
            ]],
            ['LW-10467', 'demo', PaymentMethod::Card, 'pickup', OrderStatus::Packing, '-5 days', fn ($u) => [
                $carts->addLine($u, $P['EM-BLO12'], $unit('EM-BLO12', SellingUnitType::Single), [$first('EM-BLO12') => 10]),
                $carts->addLine($u, $P['MX471'], $unit('MX471', SellingUnitType::Single), [$first('MX471') => 3]),
            ]],
            ['LW-10474', 'glow', PaymentMethod::Zelle, 'ground', OrderStatus::AwaitingPayment, '-2 days', fn ($u) => [
                $carts->addLine($u, $P['313'], $unit('313', SellingUnitType::Single), [$color('313', 'Red') => 72, $color('313', 'White') => 72]),
                $carts->addLine($u, $P['321'], $unit('321', SellingUnitType::Single), [$color('321', 'Lime') => 72]),
                $carts->addLine($u, $P['238'], $unit('238', SellingUnitType::Single), [$color('238', 'Purple') => 120]),
            ]],
            ['LW-10476', 'island', PaymentMethod::Card, 'express', OrderStatus::Packing, '-2 days', fn ($u) => [
                $carts->addLine($u, $P['238'], $unit('238', SellingUnitType::Single), [$color('238', 'Pink') => 120, $color('238', 'White') => 120]),
                $carts->addLine($u, $P['321'], $unit('321', SellingUnitType::Single), [$color('321', 'Turquoise') => 120]),
                $carts->addLine($u, $P['313'], $unit('313', SellingUnitType::Single), [$color('313', 'Clear') => 48]),
            ]],
            ['LW-10479', 'crown', PaymentMethod::Check, 'ground', OrderStatus::AwaitingPayment, '-2 days', fn ($u) => [
                $carts->addLine($u, $P['SH188-02'], $unit('SH188-02', SellingUnitType::Single), [$first('SH188-02') => 12]),
                $carts->addLine($u, $P['MX4102'], $unit('MX4102', SellingUnitType::Single), [$first('MX4102') => 12]),
                $carts->addLine($u, $P['321'], $unit('321', SellingUnitType::Single), [$color('321', 'Black') => 36, $color('321', 'Gold') => 12, $color('321', 'Silver') => 36]),
            ]],
            ['LW-10480', 'crown', PaymentMethod::Card, 'pickup', OrderStatus::Paid, '-1 day', fn ($u) => [
                $carts->addLine($u, $P['321'], $unit('321', SellingUnitType::Single), [$color('321', 'Hot pink') => 60, $color('321', 'Yellow') => 60]),
                $carts->addLine($u, $P['486'], $unit('486', SellingUnitType::Single), [$color('486', 'Green') => 120]),
                $carts->addLine($u, $P['238'], $unit('238', SellingUnitType::Single), [$color('238', 'Red') => 144]),
            ]],
            ['LW-10481', 'glow', PaymentMethod::Card, 'ground', OrderStatus::Paid, '-1 day', fn ($u) => [
                $carts->addLine($u, $P['313'], $unit('313', SellingUnitType::Single), [$color('313', 'Hot pink') => 120]),
                $carts->addLine($u, $P['256'], $unit('256', SellingUnitType::Single), [$color('256', 'Natural') => 60]),
                $carts->addLine($u, $P['238'], $unit('238', SellingUnitType::Single), [$color('238', 'Blue') => 144]),
                $carts->addLine($u, $P['321'], $unit('321', SellingUnitType::Single), [$color('321', 'Clear') => 24]),
            ]],
            // The example cart (docs/05 §10.1): subtotal $287.04, offers −$41.76, total $312.04.
            ['LW-10482', 'demo', PaymentMethod::Zelle, 'ground', OrderStatus::AwaitingPayment, '-3 hours', fn ($u) => $this->designCart($carts, $u, $P, $unit, $color, $first)],
        ];

        foreach ($orders as [$number, $key, $method, $shipping, $status, $when, $build]) {
            $user = $companies[$key]->owner;
            $build($user);
            $address = $companies[$key]->addresses()->first();
            $order = $place->handle($user, [
                'address_id' => $address->id,
                'shipping_method' => $shipping,
                'payment_method' => $method === PaymentMethod::Card ? 'zelle' : $method->value,
            ]);
            $placed = Carbon::now()->modify($when)->setTime(10, 15);
            $order->update(['number' => $number, 'placed_at' => $placed, 'created_at' => $placed]);

            if ($method === PaymentMethod::Card) {
                $order->update(['payment_method' => PaymentMethod::Card, 'hold_expires_at' => null]);
                $order->payment->update(['method' => PaymentMethod::Card, 'status' => PaymentStatus::Paid, 'card_brand' => 'visa', 'card_last4' => '4242', 'confirmed_at' => $placed]);
                $order->reservations()->update(['expires_at' => null]);
                $workflow->markPaid($order->fresh(), null, 'Card charged · Stripe');
            } elseif ($status !== OrderStatus::AwaitingPayment) {
                $order->payment->update(['status' => $method === PaymentMethod::Check ? PaymentStatus::Cleared : PaymentStatus::Paid, 'reference' => $method === PaymentMethod::Check ? '1042' : 'ZL-'.substr($number, 3), 'confirmed_at' => $placed->addDay(), 'confirmed_by' => $admin->id]);
                $workflow->markPaid($order->fresh(), $admin, 'Seeded payment');
            } elseif ($method === PaymentMethod::Check && $number === 'LW-10466') {
                $order->payment->update(['reference' => '5531']);
            }

            $order = $order->fresh();
            $steps = ['paid' => 0, 'packing' => 1, 'shipped' => 2, 'delivered' => 3][$status->value] ?? -1;
            for ($i = 0; $i < $steps; $i++) {
                $workflow->advance($order->fresh(), $admin, 'UPS', '1Z'.strtoupper(substr(md5($number), 0, 16)));
            }
            $order->fresh()->update(['paid_at' => $status !== OrderStatus::AwaitingPayment ? $placed->addHours(2) : null]);
        }

        // Put the example cart back into the demo buyer's order.
        $this->designCart($carts, $companies['demo']->owner, $P, $unit, $color, $first);
    }

    /**
     * @param  Collection<array-key, Product>  $P  by item number
     * @param  Closure(string, SellingUnitType): SellingUnit  $unit
     * @param  Closure(string, string): int  $color
     * @param  Closure(string): int  $first
     * @return list<CartLine>
     */
    private function designCart(CartService $carts, User $u, Collection $P, Closure $unit, Closure $color, Closure $first): array
    {
        return [
            $carts->addLine($u, $P['MX488'], $unit('MX488', SellingUnitType::Single), [$first('MX488') => 6]),
            $carts->addLine($u, $P['321'], $unit('321', SellingUnitType::Single), [$color('321', 'Pink') => 24, $color('321', 'Black') => 24, $color('321', 'Lime') => 12]),
            $carts->addLine($u, $P['238'], $unit('238', SellingUnitType::Single), [$color('238', 'Pink') => 12, $color('238', 'Black') => 12, $color('238', 'Purple') => 12, $color('238', 'White') => 12]),
            $carts->addLine($u, $P['MX471'], $unit('MX471', SellingUnitType::Single), [$first('MX471') => 4]),
        ];
    }

    /** @param array{0: string, 1: string, 2: string, 3: string} $addr */
    private function company(string $name, BusinessType $type, string $email, string $owner, array $addr, CompanyStatus $status, ?string $certExpiry, ?User $approver, bool $hasCert = true, int $daysAgo = 60): Company
    {
        $ein = sprintf('%02d-%07d', crc32($name) % 90 + 10, crc32($email) % 9000000 + 1000000);
        $company = Company::create([
            'legal_name' => $name.' LLC',
            'display_name' => $name,
            'business_type' => $type,
            'website' => strtolower(str_replace(' ', '', $name)).'.example',
            'ein' => $ein,
            'ein_last4' => substr($ein, -4),
            'phone' => '(555) 010-'.str_pad((string) (crc32($email) % 10000), 4, '0', STR_PAD_LEFT),
            'status' => $status,
            'approved_at' => $status === CompanyStatus::Approved ? now()->subDays($daysAgo) : null,
            'approved_by' => $approver?->id,
            'created_at' => now()->subDays($daysAgo),
        ]);

        $company->users()->create([
            'name' => $owner, 'email' => $email, 'password' => 'password', 'role' => Role::Buyer,
            'company_role' => CompanyRole::Owner, 'email_verified_at' => now()->subDays($daysAgo),
        ]);

        $company->addresses()->create([
            'label' => 'Store', 'recipient' => $name, 'line1' => $addr[0], 'city' => $addr[1], 'state' => $addr[2], 'zip' => $addr[3],
            'is_default' => true, 'is_storefront' => true,
        ]);

        if ($hasCert) {
            $path = 'certificates/'.$company->id.'/resale-certificate.pdf';
            Storage::disk('local')->put($path, $this->pdf($name));
            $company->documents()->create([
                'type' => 'resale_certificate', 'disk' => 'local', 'path' => $path, 'original_name' => 'resale-certificate.pdf',
                'mime' => 'application/pdf', 'size_bytes' => 600, 'issuing_state' => $addr[2],
                'expires_at' => $certExpiry ?? now()->addYear()->toDateString(),
                'status' => $status === CompanyStatus::Approved ? DocumentStatus::Accepted : DocumentStatus::PendingReview,
                'reviewed_by' => $approver?->id,
            ]);
        }

        $company->applications()->create([
            'submitted_by' => $company->owner->id,
            'status' => match ($status) {
                CompanyStatus::Approved, CompanyStatus::OnHold => ApplicationStatus::Approved,
                CompanyStatus::Declined => ApplicationStatus::Declined,
                default => ApplicationStatus::Pending,
            },
            'submitted_at' => now()->subDays($daysAgo),
            'decided_by' => $approver?->id,
            'decided_at' => $approver ? now()->subDays(max(0, $daysAgo - 1)) : null,
            'checklist' => $approver ? ['ein_matches' => true, 'certificate_valid' => true, 'storefront_address' => true] : null,
        ]);

        return $company->fresh(['owner']);
    }

    private function pdf(string $store): string
    {
        $text = 'Resale certificate (demo) - '.$store;

        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 300]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n"
            .'4 0 obj<</Length '.(strlen($text) + 40).">>stream\nBT /F1 18 Tf 40 150 Td ($text) Tj ET\nendstream endobj\n"
            ."5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
    }
}

<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Arr;

/**
 * Typed key/value settings grouped by area, read once per request (or job). Defaults mirror the design; values in
 * square brackets are placeholders the owner still has to fill in (docs/10, part B).
 */
final class Settings
{
    /**
     * Where the container keeps the stored values during one request (AppServiceProvider). Not in the cache: that is a
     * table too, so it saves nothing, and filling it while an order is placed can lock two orders against each other.
     */
    public const STORED = 'settings.stored';

    /** @return array<string, array<string, mixed>> */
    public static function defaults(): array
    {
        return [
            'store' => [
                'legal_name' => '[Company legal name]',
                'site_name' => 'AMANA',
                'support_email' => '[support@amana.example]',
                'support_phone' => '[Phone]',
                'warehouse_location' => '[Warehouse district, city]',
                'warehouse_state' => 'TX',
                'timezone' => 'America/Chicago',
                'approval_sla' => '1 business day',
            ],
            'order_rules' => [
                // Read these four through App\Domain\Pricing\OrderRules.
                'minimum_enabled' => false,
                'minimum_cents' => 25000,
                'free_shipping_enabled' => true,
                'free_shipping_cents' => 50000,
                'ground_cents' => 2500,
                'express_cents' => 4500,
                'hold_business_days' => 5,
                'pickup_enabled' => true,
                'handling_text' => '1–2 business days',
            ],
            'payments' => [
                'card_enabled' => true,
                'payout_account' => '[bank account name]',
                'zelle_enabled' => true,
                'zelle_handle' => '[payments@amana.example]',
                'zelle_name' => '[Company legal name]',
                'check_enabled' => true,
                'check_payable_to' => '[Company legal name]',
            ],
            'tax' => [
                'require_certificate_to_approve' => false,
                'charge_tax_without_certificate' => true,
            ],
            'alerts' => [
                'new_order' => true,
                'new_application' => true,
                'money_sent' => true,
                'offline_payment_paid' => false,
            ],
            'appearance' => [
                'palette' => 'purple_gold',
            ],
            'home' => [
                // The admin has opened Admin → Home page: from then on only the saved posters show.
                'started' => false,
                'posters_auto' => true,
                'pictures_auto' => true,
                // The admin's own picture for "I want to look first". Null: the one that comes with the platform.
                'look_picture' => null,
            ],
            'calendar' => [
                'holidays' => [
                    '2026-12-25', '2027-01-01', '2027-01-18', '2027-02-15', '2027-05-31', '2027-06-18',
                    '2027-07-05', '2027-09-06', '2027-10-11', '2027-11-11', '2027-11-25', '2027-12-24', '2027-12-31',
                ],
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        /** @var array<string, array<string, mixed>> $stored */
        $stored = app(self::STORED);

        return array_replace_recursive(self::defaults(), $stored);
    }

    /** @return array<string, array<string, mixed>> */
    public static function readStored(): array
    {
        $out = [];
        foreach (Setting::query()->get(['group', 'key', 'value']) as $row) {
            $out[$row->group][$row->key] = $row->value;
        }

        return $out;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return Arr::get(self::all(), $key, $default);
    }

    /** A text the owner has filled in, or null while it is still a [placeholder]. */
    public static function filled(string $key): ?string
    {
        $value = trim((string) self::get($key));

        return $value === '' || str_starts_with($value, '[') ? null : $value;
    }

    /** @return array<string, mixed> */
    public static function group(string $group): array
    {
        return self::all()[$group] ?? [];
    }

    /** @param array<string, mixed> $values */
    public static function set(string $group, array $values, ?User $by = null): void
    {
        $defaults = self::defaults()[$group] ?? [];
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, $defaults)) {
                continue;
            }
            Setting::updateOrCreate(
                ['group' => $group, 'key' => $key],
                ['value' => $value, 'updated_by' => $by?->id],
            );
        }
        self::flush();
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::STORED);
    }
}

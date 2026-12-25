<?php

namespace App\Domain\Pricing;

use App\Enums\ShippingMethod;
use App\Support\Money;
use App\Support\Settings;

/** Shipping options and costs (docs/05 §5). */
final class Shipping
{
    public static function cost(ShippingMethod $method, int $subtotalCents): int
    {
        $rules = Settings::group('order_rules');
        $free = OrderRules::freeShippingCents();

        return match ($method) {
            ShippingMethod::Ground => $free !== null && $subtotalCents >= $free ? 0 : (int) $rules['ground_cents'],
            ShippingMethod::Express => (int) $rules['express_cents'],
            ShippingMethod::Pickup => 0,
        };
    }

    public static function isAvailable(ShippingMethod $method, bool $groundOnly): bool
    {
        return match ($method) {
            ShippingMethod::Ground => true,
            ShippingMethod::Express => ! $groundOnly,
            ShippingMethod::Pickup => (bool) Settings::get('order_rules.pickup_enabled'),
        };
    }

    /** @return list<array{id: string, name: string, sub: string, cents: int, price: string}> */
    public static function options(int $subtotalCents, bool $groundOnly): array
    {
        $warehouse = Settings::filled('store.warehouse_location');
        $out = [];
        foreach (ShippingMethod::cases() as $method) {
            if (! self::isAvailable($method, $groundOnly)) {
                continue;
            }
            $cents = self::cost($method, $subtotalCents);
            $out[] = [
                'id' => $method->value,
                'name' => match ($method) {
                    ShippingMethod::Ground => 'Ground shipping',
                    ShippingMethod::Express => 'Express shipping',
                    ShippingMethod::Pickup => 'Pick it up yourself',
                },
                'sub' => match ($method) {
                    ShippingMethod::Ground => '3 to 5 business days',
                    ShippingMethod::Express => '1 to 2 business days',
                    ShippingMethod::Pickup => ($warehouse ? 'Our warehouse, '.$warehouse : 'At our warehouse').'. Ready the next business day',
                },
                'cents' => $cents,
                'price' => $cents === 0 ? 'Free' : Money::format($cents),
            ];
        }

        return $out;
    }
}

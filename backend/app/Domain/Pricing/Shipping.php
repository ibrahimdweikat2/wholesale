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

        return match ($method) {
            ShippingMethod::Ground => $subtotalCents >= (int) $rules['free_shipping_cents'] ? 0 : (int) $rules['ground_cents'],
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
        $rules = Settings::group('order_rules');
        $store = Settings::group('store');
        $out = [];
        foreach (ShippingMethod::cases() as $method) {
            if (! self::isAvailable($method, $groundOnly)) {
                continue;
            }
            $cents = self::cost($method, $subtotalCents);
            $out[] = [
                'id' => $method->value,
                'name' => $method->label(),
                'sub' => match ($method) {
                    ShippingMethod::Ground => '3–5 business days · free over '.Money::format((int) $rules['free_shipping_cents']),
                    ShippingMethod::Express => '1–2 business days',
                    ShippingMethod::Pickup => $store['warehouse_location'].' · ready next business day',
                },
                'cents' => $cents,
                'price' => $cents === 0 ? 'Free' : Money::format($cents),
            ];
        }

        return $out;
    }
}

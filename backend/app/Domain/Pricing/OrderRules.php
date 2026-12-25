<?php

namespace App\Domain\Pricing;

use App\Support\Settings;

/**
 * The two amounts of an order that the owner can switch off (Admin → Settings → Orders). A switched-off rule keeps its
 * amount for later, so read them here and not from the settings (docs/05 §5).
 */
final class OrderRules
{
    /** What an order must reach before it can be placed. 0 when stores may order for any amount. */
    public static function minimumCents(): int
    {
        return Settings::get('order_rules.minimum_enabled') ? (int) Settings::get('order_rules.minimum_cents') : 0;
    }

    /** From this amount on ground shipping is free. Null when it never is. */
    public static function freeShippingCents(): ?int
    {
        return Settings::get('order_rules.free_shipping_enabled') ? (int) Settings::get('order_rules.free_shipping_cents') : null;
    }
}

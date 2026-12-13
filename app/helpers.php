<?php

use App\Support\Money;
use App\Support\Settings;

if (! function_exists('settings')) {
    /** Read a setting by dot key, for example settings('order_rules.minimum_cents'). */
    function settings(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}

if (! function_exists('money')) {
    function money(int $cents): string
    {
        return Money::format($cents);
    }
}

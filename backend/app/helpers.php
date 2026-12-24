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

if (! function_exists('frontend_url')) {
    /** Absolute URL of a page of the React app, for example frontend_url('/account/orders/AW-10482'). */
    function frontend_url(string $path = ''): string
    {
        $base = (string) config('app.frontend_url');

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }
}

if (! function_exists('spa_path')) {
    /**
     * The React screen for an API URL, for links the API builds itself (pagination):
     * http://localhost:8000/api/catalog?page=2 → /catalog?page=2
     */
    function spa_path(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);
        $path = preg_replace('#^/api(?=/|$)#', '', $path) ?: '/';

        return $path.($query ? '?'.$query : '');
    }
}

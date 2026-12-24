<?php

namespace App\Support;

/** Resolves the storefront palette into CSS custom properties. */
final class Theme
{
    /** @return array<string, array<string, mixed>> */
    public static function palettes(): array
    {
        /** @var array<string, array<string, mixed>> $palettes */
        $palettes = config('themes.palettes');

        return $palettes;
    }

    public static function currentKey(): string
    {
        $key = (string) Settings::get('appearance.palette', config('themes.default'));

        return array_key_exists($key, self::palettes()) ? $key : (string) config('themes.default');
    }

    /** @return array<string, mixed> */
    public static function palette(?string $key = null): array
    {
        return self::palettes()[$key ?? self::currentKey()];
    }

    /** @return array<string, string> CSS variable name => value */
    public static function cssVariables(?string $key = null): array
    {
        $p = self::palette($key);

        return [
            '--lw-canvas' => $p['cv'],
            '--lw-surface' => $p['sf'],
            '--lw-ink' => $p['ink'],
            '--lw-muted' => $p['mu'],
            '--lw-accent' => $p['ac'],
            '--lw-on-accent' => $p['onac'],
            '--lw-link' => self::readableAccent($p),
            '--lw-line' => $p['ln'],
            '--lw-dark' => $p['dk'],
            '--lw-on-dark' => $p['ondk'],
        ];
    }

    /**
     * Links, icons and outlines are drawn in the accent on the page itself. A light accent (the lime of
     * "Stone and lime") cannot be read there, so those palettes use the ink.
     *
     * @param  array<string, mixed>  $palette
     */
    private static function readableAccent(array $palette): string
    {
        $readable = self::contrast($palette['ac'], $palette['cv']) >= 4.5 && self::contrast($palette['ac'], $palette['sf']) >= 4.5;

        return $readable ? $palette['ac'] : $palette['ink'];
    }

    /** WCAG contrast ratio of two hex colors, from 1 to 21. */
    public static function contrast(string $a, string $b): float
    {
        $luminance = function (string $hex): float {
            $channels = array_map(function (string $c): float {
                $v = hexdec($c) / 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        $l = [$luminance($a), $luminance($b)];

        return (max($l) + 0.05) / (min($l) + 0.05);
    }

    public static function inlineStyle(?string $key = null): string
    {
        $out = [];
        foreach (self::cssVariables($key) as $name => $value) {
            $out[] = $name.':'.$value;
        }

        return implode(';', $out);
    }
}

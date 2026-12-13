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
        $vars = [
            '--lw-canvas' => $p['cv'],
            '--lw-surface' => $p['sf'],
            '--lw-ink' => $p['ink'],
            '--lw-muted' => $p['mu'],
            '--lw-accent' => $p['ac'],
            '--lw-on-accent' => $p['onac'],
            '--lw-line' => $p['ln'],
            '--lw-dark' => $p['dk'],
            '--lw-on-dark' => $p['ondk'],
        ];
        foreach (array_values($p['cats']) as $i => $c) {
            $vars['--lw-tile-'.($i + 1)] = $c;
        }
        foreach (array_values($p['mixc']) as $i => $c) {
            $vars['--lw-mix-'.($i + 1)] = $c;
        }

        return $vars;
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

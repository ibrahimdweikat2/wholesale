<?php

namespace Tests\Feature;

use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Storefront palettes: picking one, and readable text in all of them (docs/07 §2, docs/09). */
class ThemeTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    public function test_the_super_admin_applies_the_logo_theme_to_the_storefront(): void
    {
        $this->seedEverything();
        $this->actingAs($this->user('owner@lumiere.test'));

        $this->assertContains('purple_gold', array_column($this->getJson('/api/admin/appearance')->assertOk()->json('palettes'), 'key'));
        $this->putJson('/api/admin/appearance', ['palette' => 'purple_gold'])->assertOk();

        $session = $this->getJson('/api/session')->assertOk()
            ->assertJsonPath('theme.key', 'purple_gold')
            ->assertJsonPath('theme.vars.--lw-accent', '#4B0F68');

        // An "Ink" top bar takes the dark color of the theme, as in the Appearance preview.
        $this->assertSame(['#1C0A26', '#F8EED6'], [$session->json('topBar.bg'), $session->json('topBar.fg')]);
    }

    public function test_text_is_readable_in_every_palette(): void
    {
        foreach (Theme::palettes() as $key => $p) {
            foreach ([['ink', 'cv'], ['mu', 'cv'], ['mu', 'sf'], ['onac', 'ac'], ['ondk', 'dk']] as [$text, $background]) {
                $this->assertGreaterThanOrEqual(4.5, $this->contrast($p[$text], $p[$background]), "$key: $text on $background");
            }
        }
    }

    /** WCAG contrast ratio of two hex colors. */
    private function contrast(string $a, string $b): float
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
}

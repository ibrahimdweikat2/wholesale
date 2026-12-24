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
        $this->assertSame(['#35074B', '#FFFFFF'], [$session->json('topBar.bg'), $session->json('topBar.fg')]);
    }

    public function test_text_is_readable_in_every_palette(): void
    {
        foreach (Theme::palettes() as $key => $p) {
            foreach ([['ink', 'cv'], ['mu', 'cv'], ['mu', 'sf'], ['onac', 'ac'], ['ondk', 'dk']] as [$text, $background]) {
                $this->assertGreaterThanOrEqual(4.5, Theme::contrast($p[$text], $p[$background]), "$key: $text on $background");
            }
        }
    }

    public function test_links_are_readable_in_every_palette(): void
    {
        foreach (Theme::palettes() as $key => $p) {
            $link = Theme::cssVariables($key)['--lw-link'];
            foreach (['cv', 'sf'] as $background) {
                $this->assertGreaterThanOrEqual(4.5, Theme::contrast($link, $p[$background]), "$key: link on $background");
            }
        }
        $this->assertSame('#4B0F68', Theme::cssVariables('purple_gold')['--lw-link']);
        $this->assertSame('#0C0A08', Theme::cssVariables('stone_lime')['--lw-link']);
    }
}

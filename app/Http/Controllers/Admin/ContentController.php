<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TopBarColor;
use App\Enums\TopBarLink;
use App\Http\Controllers\Controller;
use App\Models\TopBarMessage;
use App\Support\Audit;
use App\Support\Settings;
use App\Support\Theme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Super admin: home top bar and appearance (theme). */
class ContentController extends Controller
{
    public function topBar(): Response
    {
        $current = TopBarMessage::current();

        return Inertia::render('admin/top-bar', [
            'current' => $current ? [
                'text' => $current->text_desktop,
                'mobile' => $current->text_mobile,
                'link' => $current->link_target->value,
                'linkText' => $current->link_text,
                'color' => $current->color->value,
                'live' => $current->is_live,
                'everywhere' => $current->show_everywhere,
            ] : null,
            'history' => TopBarMessage::whereNotNull('published_at')->latest('published_at')->skip(1)->take(6)->get()
                ->map(fn (TopBarMessage $m) => [
                    'text' => $m->text_desktop,
                    'mobile' => $m->text_mobile,
                    'when' => 'Ran '.$m->published_at?->format('M j').' – '.($m->unpublished_at?->format('M j') ?? '…'),
                ]),
            'colors' => TopBarColor::options(),
            'links' => array_map(fn (TopBarLink $l) => ['id' => $l->value, 'name' => $l->label()], TopBarLink::cases()),
            'heroImage' => asset('storage/content/hero.jpg'),
        ]);
    }

    public function publishTopBar(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:200'],
            'mobile' => ['required', 'string', 'max:100'],
            'link' => ['required', Rule::enum(TopBarLink::class)],
            'linkText' => ['nullable', 'string', 'max:60'],
            'color' => ['required', Rule::enum(TopBarColor::class)],
            'live' => ['boolean'],
            'everywhere' => ['boolean'],
        ]);

        TopBarMessage::whereNull('unpublished_at')->whereNotNull('published_at')->update(['unpublished_at' => now()]);
        TopBarMessage::create([
            'text_desktop' => $data['text'],
            'text_mobile' => $data['mobile'],
            'link_target' => $data['link'],
            'link_text' => $data['linkText'] ?? null,
            'color' => $data['color'],
            'is_live' => (bool) ($data['live'] ?? false),
            'show_everywhere' => (bool) ($data['everywhere'] ?? false),
            'published_at' => now(),
            'published_by' => $request->user()->id,
        ]);
        Audit::log('content.top_bar_published', null, $data);
        $this->toast(($data['live'] ?? false) ? 'Published. The new top bar is live on the home page.' : 'Saved. The top bar is hidden until you turn it on.');

        return back();
    }

    public function appearance(): Response
    {
        return Inertia::render('admin/appearance', [
            'current' => Theme::currentKey(),
            'palettes' => collect(Theme::palettes())->map(fn ($p, $key) => ['key' => $key] + $p)->values(),
            'heroImage' => asset('storage/content/hero.jpg'),
        ]);
    }

    public function saveAppearance(Request $request): RedirectResponse
    {
        $data = $request->validate(['palette' => ['required', Rule::in(array_keys(Theme::palettes()))]]);
        Settings::set('appearance', ['palette' => $data['palette']], $request->user());
        Audit::log('content.theme_changed', null, $data);
        $this->toast('Theme changed to '.Theme::palette($data['palette'])['name'].'. Every buyer page uses it now.');

        return back();
    }
}

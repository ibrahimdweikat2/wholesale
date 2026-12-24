<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TopBarColor;
use App\Enums\TopBarLink;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\TopBarMessage;
use App\Support\Audit;
use App\Support\BusinessCalendar;
use App\Support\Settings;
use App\Support\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Store content: the top message (admins) and the colors (super admin only). */
class ContentController extends Controller
{
    public function topBar(): JsonResponse
    {
        $current = TopBarMessage::current();

        return $this->page([
            'current' => $current ? [
                'text' => $current->text_desktop,
                'link' => $current->link_target->value,
                'linkId' => $current->link_id,
                'linkText' => $current->link_text,
                'endsOn' => $current->ends_at ? BusinessCalendar::local($current->ends_at)->toDateString() : null,
                'live' => $current->is_live,
                'shown' => $current->isShown(),
            ] : null,
            'history' => TopBarMessage::whereNotNull('published_at')->latest('published_at')->latest('id')->skip(1)->take(4)->get()
                ->unique('text_desktop')->values()
                ->map(fn (TopBarMessage $m) => [
                    'text' => $m->text_desktop,
                    'when' => 'Since '.($m->published_at ? BusinessCalendar::local($m->published_at)->format('M j') : ''),
                ]),
            'categories' => Category::where('is_active', true)->orderBy('sort')->get(['id', 'name']),
            'products' => Product::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function publishTopBar(Request $request): JsonResponse
    {
        $data = $request->validate([
            // One short line, also on a phone.
            'text' => ['required', 'string', 'max:80'],
            'link' => ['required', Rule::enum(TopBarLink::class)],
            'linkId' => ['nullable', 'integer', Rule::requiredIf(in_array($request->input('link'), ['category', 'product'], true))],
            'linkText' => ['nullable', 'string', 'max:40', Rule::requiredIf($request->input('link', 'none') !== 'none')],
            'endsOn' => ['nullable', 'date_format:Y-m-d'],
            'live' => ['boolean'],
        ], [
            'text.required' => 'Write the message.',
            'text.max' => 'Keep it under 80 letters, so it fits on a phone.',
            'linkId.required' => 'Choose what opens.',
            'linkText.required' => 'Write the words of the link, for example "See the sale".',
        ]);

        TopBarMessage::whereNull('unpublished_at')->whereNotNull('published_at')->update(['unpublished_at' => now()]);
        TopBarMessage::create([
            'text_desktop' => $data['text'],
            'text_mobile' => $data['text'],
            'link_target' => $data['link'],
            'link_id' => in_array($data['link'], ['category', 'product'], true) ? $data['linkId'] : null,
            'link_text' => $data['linkText'] ?? null,
            'color' => TopBarColor::Ink,
            'is_live' => (bool) ($data['live'] ?? false),
            'show_everywhere' => true,
            'published_at' => now(),
            'ends_at' => isset($data['endsOn']) ? BusinessCalendar::endOfDay($data['endsOn']) : null,
            'published_by' => $request->user()->id,
        ]);
        Audit::log('content.top_bar_published', null, $data);
        $this->toast(($data['live'] ?? false) ? 'Saved. Stores see the message now.' : 'Saved. Nobody sees the message until you turn it on.');

        return $this->done();
    }

    public function appearance(): JsonResponse
    {
        return $this->page([
            'current' => Theme::currentKey(),
            'palettes' => collect(Theme::palettes())->map(fn (array $p, string $key) => [
                'key' => $key,
                'name' => $p['name'],
                // The three colors of its little picture, and all of them to try it on the store.
                'colors' => [$p['ac'], $p['cats'][1], $p['cats'][0]],
                'vars' => Theme::cssVariables($key),
            ])->values(),
        ]);
    }

    public function saveAppearance(Request $request): JsonResponse
    {
        $data = $request->validate(['palette' => ['required', Rule::in(array_keys(Theme::palettes()))]]);
        Settings::set('appearance', ['palette' => $data['palette']], $request->user());
        Audit::log('content.theme_changed', null, $data);
        $this->toast('Saved. The store has the colors "'.Theme::palette($data['palette'])['name'].'" now.');

        return $this->done();
    }
}

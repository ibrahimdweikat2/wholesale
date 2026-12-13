<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Pricing\MixedCarton;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MixedCartonRulesController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/mixed-cartons', [
            'rules' => MixedCarton::rules(),
            'categories' => Category::whereNull('parent_id')->withCount(['products' => fn ($q) => $q->active()])->orderBy('sort')->get()
                ->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'count' => $c->products_count, 'allowed' => $c->mix_allowed, 'color' => $c->tile_color->hex()]),
            'products' => Product::active()->with(['media', 'category'])->orderBy('category_id')->orderBy('name')->get()
                ->map(fn (Product $p) => ['id' => $p->id, 'sku' => $p->item_number, 'name' => $p->name, 'categoryId' => $p->category_id, 'img' => $p->coverUrl(), 'fits' => $p->fits_mixed_carton, 'groundOnly' => $p->ground_only]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'size' => ['required', Rule::in([12, 24, 36, 48])],
            'max' => ['required', Rule::in([2, 3, 4, 6])],
            'cross' => ['required', 'boolean'],
            'mode' => ['required', Rule::in(['sum', 'fixed'])],
            'fixed' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'discount' => ['required', 'integer', 'min:0', 'max:9000'],
            'categories' => ['array'],
            'categories.*' => ['integer'],
            'products' => ['array'],
            'products.*' => ['integer'],
        ]);

        DB::transaction(function () use ($data, $request) {
            Settings::set('mixed_carton', [
                'size' => (int) $data['size'],
                'max_products' => (int) $data['max'],
                'cross_category' => (bool) $data['cross'],
                'pricing_mode' => $data['mode'],
                'fixed_price_cents' => (int) ($data['fixed'] ?? 0),
                'extra_discount_bp' => (int) $data['discount'],
            ], $request->user());

            Category::query()->update(['mix_allowed' => false]);
            Category::whereIn('id', $data['categories'] ?? [])->update(['mix_allowed' => true]);
            Product::query()->update(['fits_mixed_carton' => false]);
            Product::whereIn('id', $data['products'] ?? [])->update(['fits_mixed_carton' => true]);
        });

        Audit::log('settings.mixed_carton_updated', null, $data);
        $this->toast('Mixed carton rules saved.');

        return back();
    }
}

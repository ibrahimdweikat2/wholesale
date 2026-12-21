<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DozenMode;
use App\Enums\SellingUnitType;
use App\Enums\TileColor;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogPhotos;
use App\Services\DozenRule;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = Category::withCount(['products' => fn ($q) => $q->active()])->orderBy('sort')->orderBy('name')->get();

        return $this->page([
            'categories' => $categories->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'parentId' => $c->parent_id,
                'parent' => $c->parent?->name,
                'count' => $c->products_count,
                'color' => $c->tile_color->value,
                'hex' => $c->tile_color->hex(),
                'cover' => $c->coverUrl(),
                'summary' => $c->summary,
                'showOnHome' => $c->show_on_home,
                'dozenMode' => $c->dozen_mode->value,
                'active' => $c->is_active,
            ]),
            'tileColors' => TileColor::options(),
            'dozenModes' => array_map(fn (DozenMode $m) => ['id' => $m->value, 'name' => $m->label()], DozenMode::cases()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $category = new Category;
        $this->save($request, $category);
        Audit::log('category.created', $category);
        $this->toast($category->name.' was added. Assign products to it from Products.');

        return $this->done();
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $this->save($request, $category);
        Audit::log('category.updated', $category);
        $this->toast($category->name.' saved.');

        return $this->done();
    }

    public function destroy(Category $category): JsonResponse
    {
        if ($category->products()->exists()) {
            $this->toast('Move or archive its products before deleting '.$category->name.'.', 'error');

            return $this->done();
        }
        $category->delete();
        $this->toast('Category deleted.');

        return $this->done();
    }

    private function save(Request $request, Category $category): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'parent_id' => ['nullable', 'exists:categories,id', Rule::notIn([$category->id])],
            'tile_color' => ['required', Rule::enum(TileColor::class)],
            'summary' => ['nullable', 'string', 'max:120'],
            'show_on_home' => ['boolean'],
            'dozen_mode' => ['nullable', Rule::enum(DozenMode::class)],
            'cover' => ['nullable', 'image', 'max:8192'],
        ]);

        $mode = DozenMode::from($data['dozen_mode'] ?? DozenMode::Off->value);
        $changed = $category->exists && $mode !== $category->dozen_mode;
        if ($changed && $mode !== DozenMode::Off) {
            $unpriced = $category->products()->whereDoesntHave('sellingUnits', fn ($u) => $u->where('type', SellingUnitType::Single)->where('price_cents', '>', 0))->value('name');
            if ($unpriced) {
                throw ValidationException::withMessages(['dozen_mode' => 'Set a single price for '.$unpriced.' first. A dozen is priced from it.']);
            }
        }

        $category->fill([
            'name' => $data['name'],
            'parent_id' => $data['parent_id'] ?? null,
            'tile_color' => $data['tile_color'],
            'summary' => $data['summary'] ?? null,
            'show_on_home' => (bool) ($data['show_on_home'] ?? false),
            'dozen_mode' => $mode,
        ]);
        if (! $category->exists) {
            $category->slug = Str::slug($data['name']).(Category::where('slug', Str::slug($data['name']))->exists() ? '-'.Str::random(4) : '');
            $category->sort = max(0, (int) Category::max('sort')) + 1;
        }
        if ($request->hasFile('cover')) {
            $photo = app(CatalogPhotos::class)->convert($request->file('cover'), 'cover');
            if ($category->cover_path) {
                Storage::disk('public')->delete($category->cover_path);
            }
            $category->cover_path = app(CatalogPhotos::class)->save($photo, 'categories');
        }
        DB::transaction(function () use ($category, $changed, $mode) {
            $category->save();
            if ($changed) {
                $category->products->each(fn (Product $p) => app(DozenRule::class)->apply($p, $mode));
            }
        });
    }
}

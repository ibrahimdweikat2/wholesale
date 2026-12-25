<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BaseUnit;
use App\Enums\DozenMode;
use App\Enums\SellingUnitType;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogPhotos;
use App\Services\DozenRule;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        // Groups inside another one stand right under it.
        $all = $this->ordered();
        $top = $all->filter(fn (Category $c) => ! $c->parent_id || ! $all->contains('id', $c->parent_id));
        $rows = $top->flatMap(fn (Category $c) => [$c, ...$all->where('parent_id', $c->id)]);
        $level = fn (Category $c) => $c->parent_id ? $all->where('parent_id', $c->parent_id) : $top;

        return $this->page([
            'categories' => $rows->values()->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'parentId' => $c->parent_id,
                'parent' => $c->parent?->name,
                'first' => $level($c)->first()?->id === $c->id,
                'last' => $level($c)->last()?->id === $c->id,
                'count' => $c->products_count,
                'cover' => $c->coverUrl(),
                'dozenMode' => $c->dozen_mode->value,
            ]),
        ]);
    }

    /** One place up or down, among the categories of the same level. The menu of the store has the same order. */
    public function move(Request $request, Category $category): JsonResponse
    {
        $by = (int) $request->validate(['by' => ['required', 'integer', Rule::in([-1, 1])]])['by'];

        DB::transaction(function () use ($category, $by) {
            $ids = $this->ordered()->where('parent_id', $category->parent_id)->pluck('id')->values()->all();
            $from = (int) array_search($category->id, $ids, true);
            $to = $from + $by;
            if (isset($ids[$to])) {
                [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            }
            foreach ($ids as $i => $id) {
                Category::whereKey($id)->update(['sort' => $i + 1]);
            }
        });

        return $this->done();
    }

    /** @return Collection<int, Category> */
    private function ordered(): Collection
    {
        return Category::with('parent')->withCount(['products' => fn ($q) => $q->active()])->orderBy('sort')->orderBy('name')->get();
    }

    public function store(Request $request): JsonResponse
    {
        $category = new Category;
        $this->save($request, $category);
        Audit::log('category.created', $category);
        $this->toast($category->name.' is added. Choose it when you add or change a product.');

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
            $this->toast('Move the products of '.$category->name.' to another category first.', 'error');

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
            'dozen_mode' => ['nullable', Rule::enum(DozenMode::class)],
            'cover' => ['nullable', 'image', 'max:8192'],
        ]);

        $mode = DozenMode::from($data['dozen_mode'] ?? DozenMode::Off->value);
        $changed = $category->exists && $mode !== $category->dozen_mode;
        if ($changed && $mode !== DozenMode::Off) {
            $unpriced = $category->products()->whereDoesntHave('sellingUnits', fn ($u) => $u->where('type', SellingUnitType::Single)->where('price_cents', '>', 0))->value('name');
            if ($unpriced) {
                throw ValidationException::withMessages(['dozen_mode' => 'Give '.$unpriced.' a price for one piece first. We make the price of a dozen from it.']);
            }
            // Its price is for 12 already: made into a dozen again, it would cost 12 times as much.
            $counted = $category->products()->where('base_unit', BaseUnit::Dozen)->orderBy('name')->value('name');
            if ($counted) {
                throw ValidationException::withMessages(['dozen_mode' => $counted.' is counted in dozens already. Open it first, choose piece, pack or bottle under “What do you call one of it?”, and write the price of one.']);
            }
        }

        $category->fill([
            'name' => $data['name'],
            'parent_id' => $data['parent_id'] ?? null,
            'dozen_mode' => $mode,
        ]);
        if (! $category->exists) {
            $category->slug = Str::slug($data['name']).(Category::where('slug', Str::slug($data['name']))->exists() ? '-'.Str::random(4) : '');
            $category->sort = max(0, (int) Category::max('sort')) + 1;
        }
        $photos = app(CatalogPhotos::class);
        $before = $category->cover_path;
        if ($request->hasFile('cover')) {
            $category->cover_path = $photos->save($photos->convert($request->file('cover'), 'cover'), 'categories');
        }
        DB::transaction(function () use ($category, $changed, $mode) {
            $category->save();
            if ($changed) {
                $category->products->each(fn (Product $p) => app(DozenRule::class)->apply($p, $mode));
            }
        });
        if ($category->cover_path !== $before) {
            $photos->forget([$before]);
        }
    }
}

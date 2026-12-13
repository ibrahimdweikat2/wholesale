<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TileColor;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        $categories = Category::withCount(['products' => fn ($q) => $q->active()])->orderBy('sort')->orderBy('name')->get();

        return Inertia::render('admin/categories', [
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
                'mixAllowed' => $c->mix_allowed,
                'active' => $c->is_active,
            ]),
            'tileColors' => TileColor::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $category = new Category;
        $this->save($request, $category);
        Audit::log('category.created', $category);
        $this->toast($category->name.' was added. Assign products to it from Products.');

        return back();
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $this->save($request, $category);
        Audit::log('category.updated', $category);
        $this->toast($category->name.' saved.');

        return back();
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->products()->exists()) {
            $this->toast('Move or archive its products before deleting '.$category->name.'.', 'error');

            return back();
        }
        $category->delete();
        $this->toast('Category deleted.');

        return back();
    }

    private function save(Request $request, Category $category): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'parent_id' => ['nullable', 'exists:categories,id', Rule::notIn([$category->id])],
            'tile_color' => ['required', Rule::enum(TileColor::class)],
            'summary' => ['nullable', 'string', 'max:120'],
            'show_on_home' => ['boolean'],
            'mix_allowed' => ['boolean'],
            'cover' => ['nullable', 'image', 'max:8192'],
        ]);

        $category->fill([
            'name' => $data['name'],
            'parent_id' => $data['parent_id'] ?? null,
            'tile_color' => $data['tile_color'],
            'summary' => $data['summary'] ?? null,
            'show_on_home' => (bool) ($data['show_on_home'] ?? false),
            'mix_allowed' => (bool) ($data['mix_allowed'] ?? false),
        ]);
        if (! $category->exists) {
            $category->slug = Str::slug($data['name']).(Category::where('slug', Str::slug($data['name']))->exists() ? '-'.Str::random(4) : '');
            $category->sort = (int) Category::max('sort') + 1;
        }
        if ($request->hasFile('cover')) {
            if ($category->cover_path) {
                Storage::disk('public')->delete($category->cover_path);
            }
            $category->cover_path = $request->file('cover')->store('categories', 'public');
        }
        $category->save();
    }
}

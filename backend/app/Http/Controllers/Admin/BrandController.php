<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\CatalogPhotos;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BrandController extends Controller
{
    public function index(): JsonResponse
    {
        return $this->page([
            'brands' => Brand::withCount(['products' => fn ($q) => $q->active()])->with(['products.category'])->orderBy('sort')->orderBy('name')->get()
                ->map(fn (Brand $b) => [
                    'id' => $b->id,
                    'name' => $b->name,
                    'initial' => mb_strtoupper(mb_substr($b->name, 0, 1)),
                    'logo' => $b->logoUrl(),
                    'website' => $b->website,
                    'origin' => $b->origin_country,
                    'about' => $b->about,
                    'inStrip' => $b->show_in_strip,
                    'meta' => $b->products_count.' '.($b->products_count === 1 ? 'product' : 'products').($b->products->first() ? ' · '.mb_strtolower($b->products->first()->category->name) : ''),
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $brand = new Brand;
        $this->save($request, $brand);
        Audit::log('brand.created', $brand);
        $this->toast($brand->name.' was added. Pick it as the brand when you add its products.');

        return $this->done();
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $this->save($request, $brand);
        Audit::log('brand.updated', $brand);
        $this->toast($brand->name.' saved.');

        return $this->done();
    }

    public function destroy(Brand $brand): JsonResponse
    {
        if ($brand->products()->exists()) {
            $this->toast('This brand still has products.', 'error');

            return $this->done();
        }
        $brand->delete();
        $this->toast('Brand deleted.');

        return $this->done();
    }

    private function save(Request $request, Brand $brand): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'website' => ['nullable', 'string', 'max:160'],
            'origin_country' => ['nullable', 'string', 'max:60'],
            'about' => ['nullable', 'string', 'max:2000'],
            'show_in_strip' => ['boolean'],
            'logo' => ['nullable', 'image', 'max:4096'],
        ]);

        $brand->fill([
            'name' => $data['name'],
            'website' => $data['website'] ?? null,
            'origin_country' => $data['origin_country'] ?? null,
            'about' => $data['about'] ?? null,
            'show_in_strip' => (bool) ($data['show_in_strip'] ?? false),
        ]);
        if (! $brand->exists) {
            $brand->slug = Str::slug($data['name']).(Brand::where('slug', Str::slug($data['name']))->exists() ? '-'.Str::random(4) : '');
        }
        if ($request->hasFile('logo')) {
            $photo = app(CatalogPhotos::class)->convert($request->file('logo'), 'logo', CatalogPhotos::LOGO);
            if ($brand->logo_path) {
                Storage::disk('public')->delete($brand->logo_path);
            }
            $brand->logo_path = app(CatalogPhotos::class)->save($photo, 'brands');
        }
        $brand->save();
    }
}

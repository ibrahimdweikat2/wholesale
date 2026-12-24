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
            'brands' => Brand::withCount(['products' => fn ($q) => $q->active()])->withExists('products as used')->orderBy('name')->get()
                ->map(fn (Brand $b) => [
                    'id' => $b->id,
                    'name' => $b->name,
                    'logo' => $b->logoUrl(),
                    'count' => $b->products_count,
                    // Also hidden products keep a brand from being deleted.
                    'used' => (bool) $b->getAttribute('used'),
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $brand = new Brand;
        $this->save($request, $brand);
        Audit::log('brand.created', $brand);
        $this->toast($brand->name.' is added. Choose it when you add or change a product.');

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
            'logo' => ['nullable', 'image', 'max:4096'],
        ]);

        $brand->name = $data['name'];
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

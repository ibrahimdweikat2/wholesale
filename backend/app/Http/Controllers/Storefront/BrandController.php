<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

/** Every brand with something to buy, from A to Z. */
class BrandController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return $this->page([
            'brands' => Brand::selling()->map(fn (Brand $b) => [
                ...$b->tile(),
                'count' => $b->products->count(),
                'sells' => $b->products->map(fn (Product $p) => $p->category->name)->unique()->values(),
            ]),
        ]);
    }
}

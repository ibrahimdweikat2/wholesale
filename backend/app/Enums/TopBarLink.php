<?php

namespace App\Enums;

use App\Models\Category;
use App\Models\Product;

enum TopBarLink: string
{
    case None = 'none';
    case Sales = 'sales';
    case Catalog = 'catalog';
    case Category = 'category';
    case Product = 'product';
    case Apply = 'apply';

    /** @param int|null $id the category or product. Null when it is not in the store any more. */
    public function url(?int $id = null): ?string
    {
        return match ($this) {
            self::None => null,
            self::Category => ($slug = Category::whereKey($id)->where('is_active', true)->value('slug')) ? '/catalog/'.$slug : null,
            self::Product => ($slug = Product::active()->whereKey($id)->value('slug')) ? '/products/'.$slug : null,
            self::Sales => '/sales',
            self::Catalog => '/catalog',
            self::Apply => '/apply',
        };
    }
}

<?php

namespace App\Domain\Pricing;

use App\Models\CartLine;

final readonly class PricedLine
{
    public function __construct(
        public CartLine $line,
        public LinePrice $price,
        public ?string $hint,
        public bool $groundOnly,
        public bool $shipsFree,
    ) {}
}

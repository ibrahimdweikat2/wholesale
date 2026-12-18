<?php

namespace App\Http\Controllers\Cart;

use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\CartLine;
use App\Models\Product;
use App\Models\SellingUnit;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartLineController extends Controller
{
    /**
     * Add to the order. mode=add merges into an existing line (cards, quick add);
     * mode=set replaces the color split (product page "Add to order / update order").
     */
    public function store(Request $request, CartService $carts): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'unit_id' => ['required', 'integer', 'exists:selling_units,id'],
            'items' => ['nullable', 'array'],
            'items.*' => ['integer', 'min:0', 'max:100000'],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'mode' => ['nullable', 'in:add,set,adjust'],
            'delta' => ['nullable', 'integer', 'min:-100000', 'max:100000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $product = Product::with(['variants', 'sellingUnits'])->findOrFail((int) $data['product_id']);
        $unit = SellingUnit::where('product_id', $product->id)->findOrFail((int) $data['unit_id']);
        $unit->setRelation('product', $product);
        $items = [];
        foreach ((array) ($data['items'] ?? []) as $variant => $quantity) {
            $items[(int) $variant] = (int) $quantity;
        }

        try {
            if (($data['mode'] ?? 'add') === 'adjust') {
                // Card steppers: change the line for this product/unit by ±delta.
                $line = $carts->cartFor($user)->lines()->where('product_id', $product->id)->where('selling_unit_id', $unit->id)->first();
                $delta = (int) ($data['delta'] ?? 0);
                if ($line) {
                    $carts->updateQuantity($line, $line->quantity + $delta);
                } elseif ($delta > 0) {
                    $carts->addLine($user, $product, $unit, [], $delta);
                }
            } elseif (($data['mode'] ?? 'add') === 'set') {
                $line = $carts->setLineItems($user, $product, $unit, $items);
                $this->toast($line ? $product->name.' updated in your order.' : $product->name.' removed from your order.');
            } else {
                $carts->addLine($user, $product, $unit, $items, (int) ($data['quantity'] ?? 0));
                $this->toast($product->name.' added to your order.');
            }
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->cartDone();
    }

    public function update(Request $request, CartLine $line, CartService $carts): JsonResponse
    {
        $this->authorizeLine($request, $line);
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:100000']]);

        try {
            $carts->updateQuantity($line, (int) $data['quantity']);
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->cartDone();
    }

    public function destroy(Request $request, CartLine $line): JsonResponse
    {
        $this->authorizeLine($request, $line);
        $line->delete();

        return $this->cartDone();
    }

    private function authorizeLine(Request $request, CartLine $line): void
    {
        abort_unless($line->cart()->where('user_id', $request->user()->id)->exists(), 404);
    }
}

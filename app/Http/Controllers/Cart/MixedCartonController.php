<?php

namespace App\Http\Controllers\Cart;

use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MixedCartonController extends Controller
{
    public function store(Request $request, CartService $carts): RedirectResponse
    {
        $data = $request->validate([
            'blocks' => ['required', 'array', 'min:1', 'max:48'],
            'blocks.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'blocks.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'cartons' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $carts->addMixedCarton($user, $data['blocks'], (int) ($data['cartons'] ?? 1));
            $this->toast('Mixed carton added to your order.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return back();
    }
}

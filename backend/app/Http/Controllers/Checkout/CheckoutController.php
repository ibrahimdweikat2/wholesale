<?php

namespace App\Http\Controllers\Checkout;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\Tax;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Cart\CartController;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckPhotos;
use App\Services\PlaceOrder;
use App\Support\Money;
use App\Support\SessionPayload;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function show(Request $request, CartService $carts, CartPricer $pricer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $cart = $carts->cartFor($user);
        $summary = $pricer->price($cart);
        try {
            $carts->assertOrderable($cart);
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'warning');

            return $this->goTo('/cart');
        }
        if (! $summary->meetsMinimum()) {
            $this->toast($summary->isEmpty() ? 'Your cart is empty.' : $summary->missingText(), 'info');

            return $this->goTo('/cart');
        }

        $company = $user->company;
        $addresses = $company->addresses()->orderByDesc('is_default')->orderBy('id')->get();
        $tax = [];
        $taxMissing = [];
        $quotes = Tax::quotes($company, $summary->subtotalCents, $addresses->pluck('state', 'id')->all() + ['pickup' => null]);
        foreach ($quotes as $key => $quote) {
            $tax[(string) $key] = $quote['cents'];
            if ($quote['missing'] !== null) {
                $taxMissing[(string) $key] = Tax::missingText($quote['missing']);
            }
        }

        return $this->page([
            'addresses' => $addresses->map(fn (Address $a) => [
                'id' => $a->id, 'name' => $a->label ?: $company->display_name, 'recipient' => $a->recipient,
                'l1' => $a->line1.($a->line2 ? ', '.$a->line2 : ''), 'l2' => $a->city.', '.$a->state.' '.$a->zip,
            ]),
            'delivery' => $summary->deliveryOptions(),
            'payments' => array_map(fn (PaymentMethod $m) => [
                'id' => $m->value,
                'name' => $m->label(),
                'sub' => match ($m) {
                    PaymentMethod::Card => 'Pay now on the next page. We ship sooner.',
                    PaymentMethod::Zelle => 'Send the money from your bank app after you place the order.',
                    PaymentMethod::Check => 'Take a photo of your check and add it here. You do not mail anything.',
                },
            ], PlaceOrder::enabledMethods()),
            'payee' => [
                'zelle' => Settings::filled('payments.zelle_handle'),
                'zelleName' => Settings::filled('payments.zelle_name'),
                'checkPayable' => Settings::filled('payments.check_payable_to'),
                'holdDays' => (int) Settings::get('order_rules.hold_business_days'),
            ],
            'shippingNote' => CartController::shippingNote($summary),
            'review' => array_map(fn ($l) => CartController::presentLine($l), $summary->lines),
            'totals' => [
                'subtotal' => $summary->subtotalCents,
                'discount' => $summary->discountCents,
                'tax' => (object) $tax,
                // Destinations whose state has no tax rate: the order cannot be placed there, and why.
                'taxMissing' => (object) $taxMissing,
                'exempt' => $quotes['pickup']['exempt'],
            ],
            'groundOnly' => $summary->groundOnly,
            'states' => self::states(),
        ]);
    }

    public function store(Request $request, PlaceOrder $placeOrder): JsonResponse
    {
        $data = $request->validate([
            'address_id' => ['nullable', 'integer'],
            'shipping_method' => ['required', Rule::in(['ground', 'express', 'pickup'])],
            'payment_method' => ['required', Rule::in(['card', 'zelle', 'check'])],
            'po_number' => ['nullable', 'string', 'max:60'],
            'warehouse_note' => ['nullable', 'string', 'max:500'],
            'check_photo' => ['nullable', 'required_if:payment_method,check', ...CheckPhotos::RULES],
            // The total on the buyer's screen, in cents.
            'expected_total' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
        ], CheckPhotos::MESSAGES);

        /** @var User $user */
        $user = $request->user();

        try {
            $order = $placeOrder->handle($user, [
                'address_id' => isset($data['address_id']) ? (int) $data['address_id'] : null,
                'shipping_method' => (string) $data['shipping_method'],
                'payment_method' => (string) $data['payment_method'],
                'po_number' => $data['po_number'] ?? null,
                'warehouse_note' => $data['warehouse_note'] ?? null,
                'check_photo' => $request->file('check_photo'),
                'expected_total' => isset($data['expected_total']) ? (int) $data['expected_total'] : null,
            ]);
        } catch (BusinessRuleViolation $e) {
            throw ValidationException::withMessages(['checkout' => $e->getMessage()]);
        }

        $next = $order->payment_method === PaymentMethod::Card ? '/checkout/orders/'.$order->number.'/pay' : '/orders/'.$order->number.'/placed';

        // The cart is empty now: send its badge along.
        return $this->goTo($next, app(SessionPayload::class)->cart($user));
    }

    /** @return list<string> */
    public static function states(): array
    {
        return ['AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'DC', 'FL', 'GA', 'HI', 'ID', 'IL', 'IN', 'IA', 'KS', 'KY', 'LA', 'ME', 'MD', 'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH', 'NJ', 'NM', 'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY'];
    }

    public static function money(int $cents): string
    {
        return Money::format($cents);
    }
}

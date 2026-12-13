<?php

namespace App\Http\Controllers\Checkout;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\Shipping;
use App\Domain\Pricing\Tax;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Cart\CartController;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\User;
use App\Services\CartService;
use App\Services\PlaceOrder;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function show(Request $request, CartService $carts, CartPricer $pricer): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $summary = $pricer->price($carts->cartFor($user));
        if (! $summary->meetsMinimum()) {
            $this->toast($summary->isEmpty() ? 'Your order is empty.' : $summary->progress()['note'], 'info');

            return redirect('/cart');
        }

        $company = $user->company;
        $addresses = $company->addresses()->orderByDesc('is_default')->orderBy('id')->get();
        $tax = [];
        foreach ($addresses as $a) {
            $tax[(string) $a->id] = Tax::quote($company, $summary->subtotalCents, $a->state)['cents'];
        }
        $tax['pickup'] = Tax::quote($company, $summary->subtotalCents, null)['cents'];
        $payments = Settings::group('payments');

        return Inertia::render('checkout/show', [
            'addresses' => $addresses->map(fn (Address $a) => [
                'id' => $a->id, 'name' => $a->label ?: $company->display_name, 'recipient' => $a->recipient,
                'l1' => $a->line1.($a->line2 ? ', '.$a->line2 : ''), 'l2' => $a->city.', '.$a->state.' '.$a->zip,
            ]),
            'delivery' => Shipping::options($summary->subtotalCents, $summary->groundOnly),
            'payments' => array_map(fn (PaymentMethod $m) => [
                'id' => $m->value,
                'name' => $m->label(),
                'sub' => match ($m) {
                    PaymentMethod::Card => 'Visa, Mastercard, Amex · Stripe',
                    PaymentMethod::Zelle => 'Pay from your bank app',
                    PaymentMethod::Check => 'Mail a business check',
                },
            ], PlaceOrder::enabledMethods()),
            'payee' => [
                'zelle' => $payments['zelle_handle'],
                'zelleName' => $payments['zelle_name'],
                'checkPayable' => $payments['check_payable_to'],
                'checkMail' => $payments['check_mail_to'],
                'holdDays' => (int) Settings::get('order_rules.hold_business_days'),
            ],
            'review' => array_map(fn ($l) => CartController::presentLine($l), $summary->lines),
            'totals' => [
                'subtotal' => $summary->subtotalCents,
                'discount' => $summary->discountCents,
                'tax' => $tax,
                'exempt' => $company->isTaxExempt(),
            ],
            'states' => self::states(),
        ]);
    }

    public function store(Request $request, PlaceOrder $placeOrder): RedirectResponse
    {
        $data = $request->validate([
            'address_id' => ['nullable', 'integer'],
            'shipping_method' => ['required', Rule::in(['ground', 'express', 'pickup'])],
            'payment_method' => ['required', Rule::in(['card', 'zelle', 'check'])],
            'po_number' => ['nullable', 'string', 'max:60'],
            'warehouse_note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $order = $placeOrder->handle($user, $data);
        } catch (BusinessRuleViolation $e) {
            return back()->withErrors(['checkout' => $e->getMessage()]);
        }

        if ($order->payment_method === PaymentMethod::Card) {
            return redirect('/checkout/orders/'.$order->number.'/pay');
        }

        return redirect('/orders/'.$order->number.'/placed');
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

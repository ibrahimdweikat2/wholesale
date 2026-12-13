<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\OrderWorkflow;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = (string) $request->query('tab', 'confirm');

        $open = Payment::with('order.company')
            ->whereIn('status', [PaymentStatus::Waiting, PaymentStatus::Mailed, PaymentStatus::Received])
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::AwaitingPayment))
            ->oldest()->get();
        $confirmed = Payment::with('order.company')->whereIn('method', [PaymentMethod::Zelle, PaymentMethod::Check])
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Cleared])->latest('confirmed_at')->take(50)->get();
        $card = Payment::with('order.company')->where('method', PaymentMethod::Card)->latest()->take(50)->get();
        $cardWeek = Payment::where('method', PaymentMethod::Card)->where('status', PaymentStatus::Paid)->where('confirmed_at', '>=', now()->subDays(7));

        return Inertia::render('admin/payments', [
            'tab' => $tab,
            'stats' => [
                'toAmount' => Money::format((int) $open->sum('amount_cents')),
                'toCount' => $open->count(),
                'zelle' => $open->where('method', PaymentMethod::Zelle)->count(),
                'checks' => $open->where('method', PaymentMethod::Check)->count(),
                'cardWeek' => Money::format((int) (clone $cardWeek)->sum('amount_cents')),
                'cardWeekCount' => (clone $cardWeek)->count(),
            ],
            'tabs' => [
                ['id' => 'confirm', 'name' => 'To confirm', 'count' => $open->count()],
                ['id' => 'done', 'name' => 'Confirmed', 'count' => $confirmed->count()],
                ['id' => 'card', 'name' => 'Card · Stripe', 'count' => $card->count()],
            ],
            'open' => $open->map(fn (Payment $p) => [
                'id' => $p->id,
                'number' => $p->order->number,
                'amount' => Money::format($p->amount_cents),
                'method' => $p->method->label(),
                'color' => $p->method->color(),
                'who' => $p->order->company->display_name,
                'when' => 'placed '.$p->order->placed_at->format('M j').($p->order->hold_expired_at ? ' · hold expired' : ($p->order->hold_expires_at ? ' · held until '.$p->order->hold_expires_at->format('M j') : '')),
                'isCheck' => $p->method === PaymentMethod::Check,
                'stage' => $p->status->label(),
                'reference' => $p->reference,
                'label' => $p->method === PaymentMethod::Check ? ($p->status === PaymentStatus::Mailed ? 'Mark received' : 'Mark cleared') : 'Mark as paid',
                'needsRef' => $p->method === PaymentMethod::Zelle || $p->status === PaymentStatus::Mailed,
            ]),
            'confirmed' => $confirmed->map(fn (Payment $p) => [
                'id' => $p->id, 'number' => $p->order->number, 'amount' => Money::format($p->amount_cents),
                'method' => $p->method->label(), 'color' => $p->method->color(), 'who' => $p->order->company->display_name,
                'when' => ($p->method === PaymentMethod::Check ? 'Cleared ' : 'Confirmed ').$p->confirmed_at?->format('M j'),
                'reference' => $p->reference,
            ]),
            'card' => $card->map(fn (Payment $p) => [
                'id' => $p->id, 'number' => $p->order->number, 'who' => $p->order->company->display_name,
                'amount' => Money::format($p->amount_cents),
                'card' => $p->card_brand ? ucfirst($p->card_brand).' ending '.$p->card_last4 : 'Card',
                'status' => $p->status->label().' · Stripe',
                'color' => $p->status === PaymentStatus::Paid ? '#CDEFE3' : ($p->status === PaymentStatus::Failed ? '#F9D3DF' : '#F6EBB5'),
            ]),
        ]);
    }

    public function advance(Request $request, Payment $payment, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:80']]);

        try {
            $workflow->advanceOfflinePayment($payment, $request->user(), $data['reference'] ?? null);
            $payment->refresh();
            $this->toast($payment->order->number.': '.mb_strtolower($payment->status->label()).($payment->status->isSettled() ? ' · moved to the packing queue' : '').'.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return back();
    }
}

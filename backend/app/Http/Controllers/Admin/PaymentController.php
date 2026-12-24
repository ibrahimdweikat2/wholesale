<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Notifications\Mailer;
use App\Services\OrderWorkflow;
use App\Support\Audit;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tab = $this->queryText($request, 'tab', 'confirm');

        $open = Payment::with('order.company')
            ->whereIn('status', [PaymentStatus::Waiting, PaymentStatus::Received])
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::AwaitingPayment))
            ->oldest()->get();
        $confirmed = Payment::with('order.company')->whereIn('method', [PaymentMethod::Zelle, PaymentMethod::Check])
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Cleared])->latest('confirmed_at')->take(50)->get();
        $card = Payment::with('order.company')->where('method', PaymentMethod::Card)->latest()->take(50)->get();
        $cardWeek = Payment::where('method', PaymentMethod::Card)->where('status', PaymentStatus::Paid)->where('confirmed_at', '>=', now()->subDays(7));

        return $this->page([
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
                ['id' => 'confirm', 'name' => 'To check', 'count' => $open->count()],
                ['id' => 'done', 'name' => 'Confirmed', 'count' => $confirmed->count()],
                ['id' => 'card', 'name' => 'Card payments', 'count' => $card->count()],
            ],
            'open' => $open->map(fn (Payment $p) => [
                'id' => $p->id,
                'number' => $p->order->number,
                'amount' => Money::format($p->amount_cents),
                'method' => $p->method->label(),
                'who' => $p->order->company->display_name,
                'placed' => BusinessCalendar::local($p->order->placed_at)->format('F j'),
                'heldUntil' => $p->order->hold_expired_at ? null : ($p->order->hold_expires_at ? BusinessCalendar::local($p->order->hold_expires_at)->format('F j') : null),
                'late' => $p->order->hold_expired_at !== null,
                'lastDay' => $p->order->hold_expired_at === null && $p->order->hold_expires_at !== null && BusinessCalendar::local($p->order->hold_expires_at)->isSameDay(BusinessCalendar::local(now())),
                'when' => 'placed '.$p->order->placed_at->format('M j').($p->order->hold_expired_at ? ' · hold expired' : ($p->order->hold_expires_at ? ' · held until '.$p->order->hold_expires_at->format('M j') : '')),
                'isCheck' => $p->method === PaymentMethod::Check,
                'status' => $p->status->value,
                'stage' => $p->status === PaymentStatus::Received ? $p->status->label() : ($p->check_photo ? 'Photo received' : 'No photo yet'),
                'photo' => $p->checkPhotoUrl(),
                'sentOn' => $p->buyer_sent_at ? BusinessCalendar::local($p->buyer_sent_at)->format('M j') : null,
                'depositedOn' => $p->received_at ? BusinessCalendar::local($p->received_at)->format('F j') : null,
                'reference' => $p->reference,
                'label' => $p->method === PaymentMethod::Check ? ($p->status === PaymentStatus::Waiting ? 'Mark deposited' : 'Mark cleared') : 'Mark as paid',
                'needsRef' => $p->method === PaymentMethod::Check && $p->status === PaymentStatus::Waiting,
            ]),
            'confirmed' => $confirmed->map(fn (Payment $p) => [
                'id' => $p->id, 'number' => $p->order->number, 'amount' => Money::format($p->amount_cents),
                'method' => $p->method->label(), 'who' => $p->order->company->display_name,
                'when' => ($p->method === PaymentMethod::Check ? 'Cleared ' : 'Confirmed ').$p->confirmed_at?->format('M j'),
                'reference' => $p->reference,
                'photo' => $p->checkPhotoUrl(),
            ]),
            'card' => $card->map(fn (Payment $p) => [
                'id' => $p->id, 'number' => $p->order->number, 'who' => $p->order->company->display_name,
                'amount' => Money::format($p->amount_cents),
                'card' => $p->card_brand ? ucfirst($p->card_brand).' ending '.$p->card_last4 : 'Card',
                'when' => BusinessCalendar::local($p->confirmed_at ?? $p->created_at)->format('M j'),
                'state' => $p->status->value,
                'refunded' => $p->refunded_cents > 0 ? Money::format($p->refunded_cents) : null,
                'status' => $p->status->label(),
            ]),
        ]);
    }

    /** An email to the store: the money is not there yet, or we cannot read the photo of its check. */
    public function remind(Request $request, Payment $payment): JsonResponse
    {
        $about = $request->validate(['about' => ['required', Rule::in(['money', 'photo'])]])['about'];
        $order = $payment->order;

        if ($order->status !== OrderStatus::AwaitingPayment || $payment->status !== PaymentStatus::Waiting) {
            $this->toast('This order is not waiting for payment any more. Nothing was sent.', 'error');
        } elseif (! Cache::add('payment-reminder:'.$about.':'.$payment->id, true, now()->addHours(20))) {
            $this->toast('You already wrote to '.$order->company->display_name.' about this today.', 'warning');
        } else {
            Mailer::paymentReminder($order, $about);
            Audit::log('payment.reminded', $payment, ['order' => $order->number, 'about' => $about]);
            $this->toast('We emailed '.$order->company->display_name.' about '.$order->number.'.');
        }

        return $this->done();
    }

    public function advance(Request $request, Payment $payment, OrderWorkflow $workflow): JsonResponse
    {
        // "expected_status" is the status on the admin's screen: a stale or repeated click changes nothing.
        $data = $request->validate([
            'expected_status' => ['required', Rule::enum(PaymentStatus::class)],
            'reference' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $workflow->advanceOfflinePayment($payment, $request->user(), $data['reference'] ?? null, PaymentStatus::from($data['expected_status']));
            $payment->refresh();
            $this->toast($payment->order->number.': '.mb_strtolower($payment->status->label()).($payment->status->isSettled() ? ' · moved to the packing queue' : '').'.');
        } catch (BusinessRuleViolation $e) {
            $this->toast($e->getMessage(), 'error');
        }

        return $this->done();
    }
}

<?php

namespace App\Support;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AccountApplication;
use App\Models\CartLine;
use App\Models\Company;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TopBarMessage;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Validation\Rules\Password;

/**
 * What every screen of the React app needs: who is signed in, what they may do,
 * the cart badge, the top bar, the theme and the store rules.
 * (Before the split this was HandleInertiaRequests::share().)
 */
final class SessionPayload
{
    public function __construct(private readonly CartService $carts) {}

    /** @return array<string, mixed> */
    public function for(?User $user): array
    {
        $user?->loadMissing('company');

        return [
            'name' => Settings::get('store.site_name'),
            'auth' => ['user' => $user ? $this->user($user) : null],
            'can' => [
                'seePrices' => (bool) $user?->canSeePrices(),
                'order' => (bool) $user?->canOrder(),
                'staff' => (bool) $user?->isStaff(),
                'admin' => (bool) $user?->isFullAdmin(),
                'superAdmin' => (bool) $user?->isSuperAdmin(),
                'packingOnly' => (bool) $user?->isPackingOnly(),
            ],
            ...$this->cart($user),
            'topBar' => $this->topBar(),
            'theme' => ['key' => Theme::currentKey(), 'vars' => Theme::cssVariables()],
            'store' => [
                'minimum' => (int) Settings::get('order_rules.minimum_cents'),
                'freeShipping' => (int) Settings::get('order_rules.free_shipping_cents'),
                'approvalSla' => Settings::get('store.approval_sla'),
                'siteName' => Settings::get('store.site_name'),
            ],
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];
    }

    /**
     * The cart badge and, per "productId:unitId", the quantity in the cart, so
     * product cards can show their stepper state.
     *
     * @return array{cartCount: int, cartQty: array<string, int>|object}
     */
    public function cart(?User $user): array
    {
        if (! $user?->isBuyer() || ! $user->company_id) {
            return ['cartCount' => 0, 'cartQty' => (object) []];
        }

        $qty = CartLine::query()->whereHas('cart', fn ($q) => $q->where('user_id', $user->id))
            ->get(['product_id', 'selling_unit_id', 'quantity'])
            ->mapWithKeys(fn ($l) => [$l->product_id.':'.$l->selling_unit_id => $l->quantity]);

        return [
            'cartCount' => $this->carts->count($user),
            'cartQty' => $qty->isEmpty() ? (object) [] : $qty->all(),
        ];
    }

    /** @return array<string, int> */
    public function adminCounts(): array
    {
        return [
            'orders' => Order::whereNotIn('status', [OrderStatus::Delivered, OrderStatus::Cancelled])->count(),
            'applications' => AccountApplication::where('status', ApplicationStatus::Pending)->count(),
            'customers' => Company::whereIn('status', [CompanyStatus::Approved, CompanyStatus::OnHold])->whereHas('certificatesToReview')->count(),
            'payments' => Payment::whereIn('status', [PaymentStatus::Waiting, PaymentStatus::Received])
                ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::AwaitingPayment))->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'emailVerified' => $user->hasVerifiedEmail(),
            'role' => $user->role->value,
            'roleLabel' => $user->roleLabel(),
            'isOwner' => $user->isCompanyOwner(),
            'company' => $user->company ? [
                'id' => $user->company->id,
                'name' => $user->company->display_name,
                'status' => $user->company->status->value,
                'statusLabel' => $user->company->status->label(),
                'initial' => $user->company->initial(),
            ] : null,
        ];
    }

    /**
     * The live top bar. "showEverywhere" false means home page only; the React
     * app decides per screen (it used to be decided per request path).
     *
     * @return array<string, mixed>|null
     */
    private function topBar(): ?array
    {
        $bar = TopBarMessage::current();
        if (! $bar || ! $bar->is_live) {
            return null;
        }

        return [
            'text' => $bar->text_desktop,
            'mobile' => $bar->text_mobile,
            'link' => $bar->link_target->url(),
            'linkText' => $bar->link_target->url() ? $bar->link_text : null,
            'bg' => $bar->color->background(),
            'fg' => $bar->color->text(),
            'showEverywhere' => (bool) $bar->show_everywhere,
        ];
    }
}

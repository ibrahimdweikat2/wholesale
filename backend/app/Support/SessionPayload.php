<?php

namespace App\Support;

use App\Domain\Pricing\CartPricer;
use App\Domain\Pricing\OrderRules;
use App\Enums\ApplicationStatus;
use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\AccountApplication;
use App\Models\CartLine;
use App\Models\Category;
use App\Models\Company;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\TopBarMessage;
use App\Models\User;
use App\Services\CartService;
use App\Services\PlaceOrder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

/**
 * What every screen of the React app needs: who is signed in, what they may do,
 * the cart badge, the top bar, the theme and the store rules.
 * (Before the split this was HandleInertiaRequests::share().)
 */
final class SessionPayload
{
    public function __construct(private readonly CartService $carts, private readonly CartPricer $pricer) {}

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
                // 0 when the owner has switched the rule off: the app leaves the sentence out.
                'minimum' => OrderRules::minimumCents(),
                'freeShipping' => OrderRules::freeShippingCents() ?? 0,
                'approvalSla' => Settings::get('store.approval_sla'),
                'siteName' => Settings::get('store.site_name'),
                // Null until the owner fills them in: the app leaves the sentence out.
                'phone' => Settings::filled('store.support_phone'),
                'email' => Settings::filled('store.support_email'),
                'warehouse' => Settings::filled('store.warehouse_location'),
                'groundCents' => (int) Settings::get('order_rules.ground_cents'),
                'expressCents' => (int) Settings::get('order_rules.express_cents'),
                'pickup' => (bool) Settings::get('order_rules.pickup_enabled'),
                'handling' => Settings::get('order_rules.handling_text'),
                'holdDays' => (int) Settings::get('order_rules.hold_business_days'),
                // What the checkout offers today, so the help page promises nothing else.
                'payBy' => array_map(fn (PaymentMethod $m) => $m->value, PlaceOrder::enabledMethods()),
            ],
            'categories' => $this->categories(),
            'productCount' => Product::active()->count(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];
    }

    /**
     * "Shop by category" in the menu and the tiles on the home page. A category without a photo of its own
     * borrows the photos of its products.
     *
     * @return list<array{name: string, slug: string, count: int, images: list<string>}>
     */
    private function categories(): array
    {
        $rows = Category::selling();
        $bare = $rows->whereNull('cover_path')->pluck('id');
        // Also the photos of the groups inside a category.
        $inside = Category::query()->whereIn('parent_id', $bare)->pluck('parent_id', 'id');
        $covers = $bare->isEmpty() ? collect() : Product::active()->whereIn('category_id', $bare->merge($inside->keys()))->has('media')->with('media')
            ->orderByRaw('CASE WHEN best_seller_sort IS NULL THEN 1 ELSE 0 END')->orderBy('best_seller_sort')->orderBy('id')
            ->get()->groupBy(fn (Product $p): int => (int) ($inside[$p->category_id] ?? $p->category_id));

        return array_values($rows->map(fn (Category $c) => [
            'name' => $c->name,
            'slug' => $c->slug,
            'count' => (int) $c->getAttribute('products_count'),
            'images' => $c->cover_path
                ? [Storage::disk('public')->url($c->cover_path)]
                : array_values($covers->get($c->id, collect())->take(4)->map(fn (Product $p) => $p->coverUrl())->all()),
        ])->all());
    }

    /**
     * The cart badge and, per "productId:unitId", the quantity in the cart, so
     * product cards can show their stepper state.
     *
     * The total is a wholesale price, so it is null for everybody who may not order.
     *
     * @return array{cartCount: int, cartQty: array<string, int>|object, cartTotal: int|null, cartShipsFree: bool}
     */
    public function cart(?User $user): array
    {
        if (! $user?->isBuyer() || ! $user->company_id) {
            return ['cartCount' => 0, 'cartQty' => (object) [], 'cartTotal' => null, 'cartShipsFree' => false];
        }

        $qty = CartLine::query()->whereHas('cart', fn ($q) => $q->where('user_id', $user->id))
            ->get(['product_id', 'selling_unit_id', 'quantity'])
            ->mapWithKeys(fn ($l) => [$l->product_id.':'.$l->selling_unit_id => $l->quantity]);

        $summary = $user->canOrder() ? $this->pricer->price($this->carts->cartFor($user)) : null;

        return [
            'cartCount' => $this->carts->count($user),
            'cartQty' => $qty->isEmpty() ? (object) [] : $qty->all(),
            'cartTotal' => $summary?->subtotalCents,
            'cartShipsFree' => $summary !== null && $summary->shipsFree,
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
        if (! $bar || ! $bar->isShown()) {
            return null;
        }
        $url = $bar->link_target->url($bar->link_id);

        return [
            'text' => $bar->text_desktop,
            'mobile' => $bar->text_mobile,
            'link' => $url,
            'linkText' => $url ? $bar->link_text : null,
            'bg' => $bar->color->background(),
            'fg' => $bar->color->text(),
            'showEverywhere' => (bool) $bar->show_everywhere,
        ];
    }
}

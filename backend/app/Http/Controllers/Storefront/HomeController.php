<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProductPresenter;
use App\Models\Brand;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use App\Services\BestSellers;
use App\Services\HomeContent;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** At most this many new products. A row with more than four products becomes a swiper there. */
    private const ROW = 12;

    public function __invoke(Request $request, ProductPresenter $presenter, HomeContent $home, BestSellers $best): JsonResponse
    {
        $priced = $this->priced($request);
        /** @var User|null $user */
        $user = $request->user();
        $with = ['brand', 'category', 'media', 'variants', 'sellingUnits'];

        $new = Product::active()->with($with)->whereDate('new_until', '>=', now()->toDateString())->latest('published_at')->take(self::ROW)->get();
        if ($new->isEmpty()) {
            $new = Product::active()->with($with)->latest('published_at')->take(self::ROW)->get();
        }

        return $this->page([
            'posters' => ['auto' => (bool) Settings::get('home.posters_auto'), 'items' => $home->posters($priced)],
            'pictures' => $home->pictures(),
            'bestSellers' => $best->top($with)->map(fn (Product $p) => $presenter->card($p, $priced))->values(),
            'newProducts' => $new->map(fn (Product $p) => $presenter->card($p, $priced))->values(),
            'brands' => Brand::selling()->map(fn (Brand $b) => $b->tile()),
            'lookPicture' => $home->lookPicture(),
            ...$this->orders($user),
        ]);
    }

    /**
     * What a signed-in store sees first: an order that waits for its payment, and its last two orders.
     *
     * @return array{waiting: array<string, mixed>|null, recentOrders: list<array<string, mixed>>}
     */
    private function orders(?User $user): array
    {
        if (! $user?->isBuyer() || ! $user->company_id) {
            return ['waiting' => null, 'recentOrders' => []];
        }

        $waiting = Order::where('company_id', $user->company_id)->where('status', OrderStatus::AwaitingPayment)
            ->with('payment')->oldest('placed_at')->first();

        return [
            'waiting' => $waiting ? [
                'number' => $waiting->number,
                'total' => Money::format($waiting->total_cents),
                'method' => $waiting->payment_method->value,
                // Nothing left to do for the store: we have the photo of the check, or it told us the money is sent.
                'sent' => (bool) ($waiting->payment?->check_photo || $waiting->payment?->buyer_sent_at),
                'holdUntil' => $waiting->hold_expires_at ? BusinessCalendar::local($waiting->hold_expires_at)->format('l, F j') : null,
            ] : null,
            'recentOrders' => array_values(Order::where('company_id', $user->company_id)->where('status', '!=', OrderStatus::Cancelled)
                ->with('lines')->latest('placed_at')->take(2)->get()
                ->map(fn (Order $o) => [
                    'number' => $o->number,
                    'date' => BusinessCalendar::local($o->placed_at)->format('F j'),
                    'count' => $o->lines->count(),
                    'status' => $o->status->value,
                    'statusLabel' => $o->status->buyerLabel(),
                    'thumbs' => $o->lines->take(4)->filter(fn (OrderLine $l) => $l->imageUrl() !== null)->map(fn (OrderLine $l) => ['src' => $l->imageUrl(), 'name' => $l->product_name])->values(),
                ])->all()),
        ];
    }
}

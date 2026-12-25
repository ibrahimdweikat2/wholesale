<?php

namespace App\Models;

use App\Domain\Pricing\OrderRules;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ShippingMethod;
use App\Models\Concerns\OwnedByCompany;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property int $company_id
 * @property int|null $placed_by
 * @property OrderStatus $status
 * @property PaymentMethod $payment_method
 * @property ShippingMethod $shipping_method
 * @property int $regular_subtotal_cents
 * @property int $discount_cents
 * @property int $subtotal_cents
 * @property int $shipping_cents
 * @property int $tax_rate_bp
 * @property int $tax_cents
 * @property bool $tax_exempt
 * @property int $total_cents
 * @property array<string, mixed> $ship_to
 * @property string|null $po_number
 * @property string|null $warehouse_note
 * @property string|null $carrier
 * @property string|null $tracking_number
 * @property Carbon|null $hold_expires_at
 * @property Carbon|null $hold_expired_at
 * @property Carbon $placed_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $packing_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property-read Company $company
 * @property-read Collection<int, OrderLine> $lines
 * @property-read Payment|null $payment
 */
class Order extends Model
{
    use OwnedByCompany;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_method' => PaymentMethod::class,
            'shipping_method' => ShippingMethod::class,
            'ship_to' => 'array',
            'tax_exempt' => 'boolean',
            'hold_expires_at' => 'datetime',
            'hold_expired_at' => 'datetime',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'packing_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * Orders that were paid for, or are on the way: what a store has really bought.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeBought(Builder $query): void
    {
        $query->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::AwaitingPayment]);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** The next step is the store's: send the Zelle payment, finish the card payment or add the photo of the check. */
    public function waitsForBuyer(): bool
    {
        return $this->status === OrderStatus::AwaitingPayment && match ($this->payment_method) {
            PaymentMethod::Card => true,
            PaymentMethod::Zelle => $this->payment?->buyer_sent_at === null,
            PaymentMethod::Check => $this->payment?->check_photo === null,
        };
    }

    /** "Tuesday, December 22": the last day its products are kept. Null when nothing is kept any more. */
    public function heldUntil(): ?string
    {
        return $this->hold_expires_at === null || $this->hold_expired_at !== null ? null : BusinessCalendar::local($this->hold_expires_at)->format('l, F j');
    }

    /** Only while no money is on its way: a Zelle payment that was not sent, or a check that was not deposited. */
    public function buyerMayCancel(): bool
    {
        return $this->status === OrderStatus::AwaitingPayment && $this->payment_method->isOffline()
            && $this->payment?->status === PaymentStatus::Waiting && $this->payment->buyer_sent_at === null;
    }

    /** @return BelongsTo<User, $this> */
    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by');
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('sort');
    }

    /** @return HasMany<OrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasOne<Payment, $this> */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /** @return HasMany<StockReservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function isPickup(): bool
    {
        return $this->shipping_method === ShippingMethod::Pickup;
    }

    public function shipToLabel(): string
    {
        if ($this->isPickup()) {
            return 'Pickup at the warehouse';
        }
        $a = $this->ship_to;

        return ($a['line1'] ?? '').(empty($a['line2']) ? '' : ', '.$a['line2']).', '.($a['city'] ?? '').', '.($a['state'] ?? '').' '.($a['zip'] ?? '');
    }

    public function shippingDescription(): string
    {
        $free = OrderRules::freeShippingCents();

        return match ($this->shipping_method) {
            // The amount only when it is the reason: small orders ship free because of their products.
            ShippingMethod::Ground => $this->shipping_cents === 0
                ? 'Ground · free'.($free > 0 && $this->subtotal_cents >= $free ? ' over '.Money::format($free) : '')
                : 'Ground, 3–5 business days',
            ShippingMethod::Express => 'Express, 1–2 business days',
            ShippingMethod::Pickup => 'Pickup at the warehouse',
        };
    }

    /** Line count and unit summary, for example "4 lines · 116 units". */
    public function itemsSummary(): string
    {
        return $this->lines->count().' '.($this->lines->count() === 1 ? 'product' : 'products');
    }
}

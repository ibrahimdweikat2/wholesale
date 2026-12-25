<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\OwnedThrough;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property PaymentMethod $method
 * @property PaymentStatus $status
 * @property int $amount_cents
 * @property string|null $reference
 * @property string|null $check_photo Path on the private disk (App\Services\CheckPhotos)
 * @property string|null $stripe_payment_intent_id
 * @property string|null $card_brand
 * @property string|null $card_last4
 * @property int $refunded_cents
 * @property Carbon|null $received_at
 * @property Carbon|null $buyer_sent_at The store says it sent the Zelle payment
 * @property Carbon|null $confirmed_at
 * @property int|null $confirmed_by
 * @property-read Order $order
 */
class Payment extends Model
{
    use OwnedThrough;

    protected $guarded = [];

    /** @return array{class-string<Order>, string} */
    protected static function owner(): array
    {
        return [Order::class, 'order_id'];
    }

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'received_at' => 'datetime',
            'buyer_sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    /** Only full admins and the store itself can open it. The version changes when the photo is replaced. */
    public function checkPhotoUrl(): ?string
    {
        return $this->check_photo ? route('payments.check-photo', ['payment' => $this->id, 'v' => substr(md5($this->check_photo), 0, 8)]) : null;
    }

    /** The buyer can add or replace the photo until the check is deposited. */
    public function acceptsCheckPhoto(): bool
    {
        return $this->method === PaymentMethod::Check && $this->status === PaymentStatus::Waiting && $this->order->status === OrderStatus::AwaitingPayment;
    }

    /** The store can tell us that the Zelle payment is on its way. It changes nothing but the admin's list. */
    public function acceptsSentNote(): bool
    {
        return $this->method === PaymentMethod::Zelle && $this->status === PaymentStatus::Waiting
            && $this->buyer_sent_at === null && $this->order->status === OrderStatus::AwaitingPayment;
    }

    /** What is left for the back office to do with the money when the order is cancelled, or null. */
    public function returnStep(): ?string
    {
        $amount = Money::format($this->amount_cents);

        return match (true) {
            $this->status === PaymentStatus::Refunded => null,
            $this->status->isSettled() => $this->method === PaymentMethod::Card ? 'Refund the card in Stripe.' : 'Send '.$amount.' back to the store.',
            $this->status === PaymentStatus::Received => 'The check is at the bank. When it clears, send '.$amount.' back to the store.',
            $this->buyer_sent_at !== null => 'The store says it sent '.$amount.' with Zelle. If it arrives, send it back.',
            default => null,
        };
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}

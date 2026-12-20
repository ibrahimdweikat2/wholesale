<?php

namespace App\Notifications;

use App\Enums\CompanyStatus;
use App\Enums\PushTopic;
use App\Enums\Role;
use App\Events\AdminAlerted;
use App\Jobs\AnnounceOffer;
use App\Models\Company;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Notification;

/**
 * Every notification on phones and computers (docs/01 §4). Admins also hear the first two in the open back
 * office. The super admin and the packing team get none, by the choice of the owner (ADR-030).
 */
final class Alerts
{
    /** Zelle and check orders when they are placed, card orders once they are paid. */
    public static function newOrder(Order $order): void
    {
        self::toAdmins(
            'New order '.$order->number.' · '.Money::format($order->total_cents),
            $order->company->display_name.' · '.($order->payment_method->isOffline() ? $order->payment_method->label().', waiting for payment' : 'Paid by card'),
            '/admin/orders?selected='.$order->number,
            'order-'.$order->number,
        );
    }

    public static function newApplication(Company $company): void
    {
        self::toAdmins(
            'New account application',
            $company->display_name.' · '.$company->business_type->label(),
            '/admin/applications',
            'application-'.$company->id,
        );
    }

    /** To everybody of the store, with the tracking number. A pickup order has none; its store gets the email only. */
    public static function orderShipped(Order $order): void
    {
        if ($order->isPickup() || blank($order->tracking_number)) {
            return;
        }

        self::push($order->company->users()->has('pushSubscriptions')->get(), new PushAlert(
            PushTopic::Orders,
            'Order '.$order->number.' shipped',
            $order->carrier.' · Tracking number '.$order->tracking_number,
            '/account/orders/'.$order->number,
            'shipped-'.$order->number,
        ));
    }

    /** Runs in a job (AnnounceOffer). The name of an offer is for admins only, so buyers read what they save and on what. */
    public static function newOffer(Offer $offer): void
    {
        $buyers = User::query()->where('role', Role::Buyer)->has('pushSubscriptions')
            ->whereHas('company', fn ($q) => $q->where('status', CompanyStatus::Approved))->get();

        self::push($buyers, (new PushAlert(
            PushTopic::Offers,
            'New offer: '.$offer->badgeText(),
            implode(' · ', array_filter([$offer->buyerScope(), $offer->endsOn() ? 'Until '.$offer->endsOn() : null])),
            $offer->show_on_sales ? '/sales' : '/catalog',
            'offer-'.$offer->id,
        ))->onQueue(AnnounceOffer::QUEUE));
    }

    private static function toAdmins(string $title, string $body, string $url, string $tag): void
    {
        // After the answer, so a buyer never waits for it.
        defer(fn () => event(new AdminAlerted($title, $body, $url, $tag)), $tag, always: true);

        self::push(
            User::query()->where('role', Role::Admin)->whereNull('admin_scope')->has('pushSubscriptions')->get(),
            new PushAlert(PushTopic::Store, $title, $body, $url, $tag),
        );
    }

    /**
     * An order, a shipment or an offer never fails because of its notification.
     *
     * @param  iterable<User>  $users
     */
    private static function push(iterable $users, PushAlert $alert): void
    {
        if (self::publicKey() !== null) {
            rescue(fn () => Notification::send($users, $alert));
        }
    }

    /** Browsers need it to turn notifications on. Null: this server has no keys yet, so nobody can. */
    public static function publicKey(): ?string
    {
        return filled(config('webpush.vapid.private_key')) ? (config('webpush.vapid.public_key') ?: null) : null;
    }
}

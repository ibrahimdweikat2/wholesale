<?php

namespace App\Notifications;

use App\Domain\Pricing\OrderRules;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\AccountApplication;
use App\Models\Company;
use App\Models\Order;
use App\Models\User;
use App\Services\SignInLock;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;

/** All transactional emails (docs/01 §4). Staff alerts respect Admin → Settings → Emails. */
final class Mailer
{
    public static function applicationReceived(Company $company): void
    {
        self::toCompany($company, new Notice(
            'We received your wholesale application',
            [
                'Thanks for applying to '.Settings::get('store.site_name').'. We are checking your store.',
                'You will get an email within '.Settings::get('store.approval_sla').' once your account is approved.',
            ],
            'See your application', frontend_url('/account'),
        ));

        if (Settings::get('alerts.new_application')) {
            self::toStaff(new Notice(
                'New account application: '.$company->display_name,
                [$company->display_name.' ('.$company->business_type->label().') applied for a wholesale account.'],
                'Review applications', frontend_url('/admin/applications'),
            ));
        }
    }

    public static function documentRequested(AccountApplication $application, ?string $note): void
    {
        self::toCompany($application->company, new Notice(
            'Please upload a document to finish your application',
            [
                'We need one more document before we can approve your wholesale account.',
                $note ? 'Note from our team: '.$note : 'Please upload a signed, current state resale certificate.',
            ],
            'Upload the document', frontend_url('/account/documents'),
        ));
    }

    public static function applicationApproved(Company $company): void
    {
        $minimum = OrderRules::minimumCents();
        $free = OrderRules::freeShippingCents();
        $rules = array_values(array_filter([
            $minimum > 0 ? 'minimum order '.Money::format($minimum) : null,
            $free > 0 ? 'free shipping over '.Money::format($free) : null,
        ]));

        self::toCompany($company, new Notice(
            'Your wholesale account is approved',
            array_filter([
                'Welcome to '.Settings::get('store.site_name').'. Your account is approved and wholesale prices are now visible.',
                $rules === [] ? null : ucfirst(implode(' · ', $rules)).'.',
            ]),
            'Start ordering', frontend_url('/catalog'),
        ));
    }

    public static function applicationDeclined(Company $company, ?string $note): void
    {
        self::toCompany($company, new Notice(
            'About your wholesale application',
            array_values(array_filter([
                'We could not approve your wholesale account this time.',
                $note ? 'Reason: '.$note : null,
                'You can correct your details and apply again. Sign in with this email address to start.',
            ])),
            // The account page works signed in and signed out (it asks to sign in first); its button opens the form.
            'Apply again', frontend_url('/account'),
        ));
    }

    /** An approved store sent a new certificate: staff review it under Customers. */
    public static function certificateUploaded(Company $company): void
    {
        if (Settings::get('alerts.new_application')) {
            self::toStaff(new Notice(
                'New resale certificate to review: '.$company->display_name,
                [$company->display_name.' uploaded a new resale certificate. Until it is accepted, orders use the certificate on file.'],
                'Review the certificate', frontend_url('/admin/customers?status=review&selected='.$company->id),
            ));
        }
    }

    public static function certificateAccepted(Company $company): void
    {
        self::toCompany($company, new Notice(
            'Your new resale certificate is accepted',
            ['Thank you. Your new resale certificate is on file, so your orders are tax-exempt.'],
            'See your documents', frontend_url('/account/documents'),
        ));
    }

    public static function certificateRejected(Company $company, string $note): void
    {
        self::toCompany($company, new Notice(
            'We could not accept your resale certificate',
            ['We could not accept the resale certificate you uploaded.', 'Reason: '.$note, 'Please upload a signed, current one to keep tax-exempt pricing.'],
            'Upload a certificate', frontend_url('/account/documents'),
        ));
    }

    public static function orderPlaced(Order $order): void
    {
        $lines = ['Thanks! We received order '.$order->number.' for '.Money::format($order->total_cents).'.'];
        $after = [];
        if ($order->payment_method === PaymentMethod::Zelle) {
            $lines[] = 'Send '.Money::format($order->total_cents).' with Zelle to '.Settings::get('payments.zelle_handle').' and put '.$order->number.' in the memo.';
        } elseif ($order->payment_method === PaymentMethod::Check) {
            $lines[] = 'We have the photo of your check, so there is nothing to mail. We ship once it clears, usually 3–5 business days.';
        }
        if ($order->hold_expires_at) {
            $after[] = 'We are holding your stock until '.$order->hold_expires_at->setTimezone(BusinessCalendar::timezone())->format('l, M j').'.';
        }

        self::toCompany($order->company, new Notice('Order '.$order->number.' placed', $lines, 'View your order', frontend_url('/account/orders/'.$order->number), $after));

        if (Settings::get('alerts.new_order')) {
            self::toStaff(new Notice(
                'New order '.$order->number.' · '.Money::format($order->total_cents),
                [$order->company->display_name.' placed '.$order->number.' ('.$order->payment_method->label().').'],
                'Open the order', frontend_url('/admin/orders?selected='.$order->number),
            ));
        }
    }

    /** The store pressed "I sent the money" on a Zelle order. */
    public static function moneySent(Order $order): void
    {
        if (Settings::get('alerts.money_sent')) {
            self::toStaff(new Notice(
                $order->company->display_name.' says it sent the money for '.$order->number,
                ['Look for '.Money::format($order->total_cents).' in Zelle, with '.$order->number.' in the memo. When it is there, press "The money arrived".'],
                'Check the payment', frontend_url('/admin/payments'),
            ));
        }
    }

    public static function paymentConfirmed(Order $order): void
    {
        self::toCompany($order->company, new Notice(
            'Payment received for '.$order->number,
            ['We received your payment of '.Money::format($order->total_cents).'. Your order is going to the packing queue.'],
            'View your order', frontend_url('/account/orders/'.$order->number),
        ));

        if ($order->payment_method->isOffline() && Settings::get('alerts.offline_payment_paid')) {
            self::toStaff(new Notice(
                $order->payment_method->label().' payment marked paid: '.$order->number,
                [$order->number.' from '.$order->company->display_name.' is paid and ready to pack.'],
                'Packing queue', frontend_url('/admin'),
            ));
        }
    }

    /** Whoever cancelled it: an admin, somebody of the store ($actor), the clock or a refund in Stripe (null). */
    public static function orderCancelled(Order $order, ?User $actor): void
    {
        $total = Money::format($order->total_cents);
        $payment = $order->payment;
        $own = $actor !== null && $actor->company_id === $order->company_id;

        self::toCompany($order->company, new Notice(
            'Order '.$order->number.' was cancelled',
            array_values(array_filter([
                $own ? $actor->name.' cancelled order '.$order->number.' for '.$total.'.' : 'We cancelled order '.$order->number.' for '.$total.'.',
                $own || blank($order->cancel_reason) ? null : 'Reason: '.rtrim((string) $order->cancel_reason, '. ').'.',
                match (true) {
                    $payment?->status === PaymentStatus::Refunded => 'We sent '.Money::format($payment->refunded_cents).' back to your card. Your bank shows it in 5 to 10 days.',
                    (bool) $payment?->status->isSettled() => 'You already paid this order. We will write to you about your money.',
                    $payment?->status === PaymentStatus::Received => 'Your check is already at the bank. We will write to you about your money.',
                    $payment?->buyer_sent_at !== null => 'If you already sent the money, reply to this email and we send it back.',
                    default => 'You do not have to pay it.',
                },
            ])),
            'See the order', frontend_url('/account/orders/'.$order->number),
        ));
    }

    /** An admin looked and did not find the money ("money") or cannot read the check ("photo"). */
    public static function paymentReminder(Order $order, string $about): void
    {
        $total = Money::format($order->total_cents);
        $payee = Settings::filled('payments.zelle_handle');
        $lines = match (true) {
            $about === 'photo' => ['We cannot read the photo of your check for '.$order->number.'.', 'Please take a new photo in good light, with all four corners of the check in it, and add it to your order.'],
            $order->payment_method === PaymentMethod::Zelle => ['We looked, but your payment of '.$total.' for '.$order->number.' is not here yet.', 'Please send it with Zelle'.($payee ? ' to '.$payee : '').' and put '.$order->number.' in the memo. If you sent it already, reply to this email.'],
            default => ['We are waiting for your check of '.$total.' for '.$order->number.'.', 'Please add a photo of the front of the check to your order. You do not mail it.'],
        };
        if ($order->heldUntil() && $order->hold_expires_at?->isFuture()) {
            $lines[] = 'We are holding your products until '.$order->heldUntil().'.';
        }

        self::toCompany($order->company, new Notice(
            $about === 'photo' ? 'Please send a new photo of your check for '.$order->number : 'We are waiting for your payment for '.$order->number,
            $lines, 'Open your order', frontend_url('/account/orders/'.$order->number),
        ));
    }

    public static function orderShipped(Order $order): void
    {
        $lines = $order->isPickup()
            ? ['Order '.$order->number.' is ready for pickup at '.Settings::get('store.warehouse_location').'.']
            : ['Order '.$order->number.' is on its way.', 'Carrier: '.$order->carrier.' · Tracking: '.$order->tracking_number];

        self::toCompany($order->company, new Notice(
            $order->isPickup() ? 'Order '.$order->number.' is ready for pickup' : 'Order '.$order->number.' shipped',
            $lines, 'View your order', frontend_url('/account/orders/'.$order->number),
        ));
    }

    public static function holdExpiring(Order $order): void
    {
        // A store that already sent the photo of its check has nothing left to do.
        if (! $order->payment?->check_photo) {
            self::toCompany($order->company, new Notice(
                'Your stock hold for '.$order->number.' ends soon',
                ['We are holding your stock for '.$order->number.' until '.$order->hold_expires_at?->setTimezone(BusinessCalendar::timezone())->format('l, M j').'.', $order->payment_method === PaymentMethod::Check
                    ? 'Please upload a photo of your check for '.Money::format($order->total_cents).'.'
                    : 'Please send '.Money::format($order->total_cents).' with the order number in the memo.'],
                'How to pay', frontend_url('/account/orders/'.$order->number),
            ));
        }
        self::toStaff(new Notice('Stock hold ends soon: '.$order->number, [$order->company->display_name.' has not paid '.$order->number.' yet.'], 'Open payments', frontend_url('/admin/payments')));
    }

    /** An admin asks an approved store for a new certificate. */
    public static function certificateAsked(Company $company): void
    {
        self::toCompany($company, new Notice(
            'Please send us a new resale certificate',
            ['The resale certificate we have for '.$company->display_name.' is no longer valid.', 'Add a new one to keep buying without sales tax. A photo or a PDF is fine.'],
            'Add a certificate', frontend_url('/account/documents'),
        ));
    }

    public static function certificateExpiring(Company $company, string $date): void
    {
        self::toCompany($company, new Notice(
            'Your resale certificate expires soon',
            ['The resale certificate on file expires on '.$date.'. Upload a new one to keep tax-exempt pricing.'],
            'Upload a certificate', frontend_url('/account/documents'),
        ));
    }

    /** To the old address: the only person who can tell that somebody else changed it. */
    public static function emailChanged(string $before, string $after): void
    {
        $support = (string) Settings::get('store.support_email');

        Notification::route('mail', $before)->notify(new Notice(
            'The email address of your account was changed',
            [
                'Your '.Settings::get('store.site_name').' account now signs in with '.$after.' instead of this address.',
                'If you did not do this, somebody else has used your account. Tell us right away'.(filter_var($support, FILTER_VALIDATE_EMAIL) ? ' at '.$support : '').'.',
            ],
        ));
    }

    /** At most one a day (SignInLock). */
    public static function signInClosed(User $user): void
    {
        $user->notify(new Notice(
            'Somebody typed a wrong password '.SignInLock::TRIES.' times',
            [
                'To keep your '.Settings::get('store.site_name').' account safe, nobody can sign in to it for '.SignInLock::MINUTES.' minutes.',
                'Was it you? Wait '.SignInLock::MINUTES.' minutes, or make a new password now. That opens your account right away.',
            ],
            'Make a new password', frontend_url('/forgot-password'),
            ['Was it not you? None of these tries got into your account. You do not have to do anything.'],
        ));
    }

    public static function invitation(string $email, string $name, string $token, string $who): void
    {
        Notification::route('mail', $email)->notify(new Notice(
            'You are invited to '.Settings::get('store.site_name'),
            [$who.' invited you to join '.Settings::get('store.site_name').'.'],
            'Accept the invitation', frontend_url('/invitations/'.$token),
            ['The link expires in 7 days.'],
            'Hello '.$name.',',
        ));
    }

    private static function toCompany(Company $company, Notice $notice): void
    {
        $users = $company->users()->get();
        if ($users->isNotEmpty()) {
            Notification::send($users, $notice);
        }
    }

    private static function toStaff(Notice $notice): void
    {
        $staff = User::whereIn('role', ['admin', 'super_admin'])->whereNull('admin_scope')->get();
        if ($staff->isNotEmpty()) {
            Notification::send($staff, $notice);
        }
    }
}

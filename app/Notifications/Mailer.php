<?php

namespace App\Notifications;

use App\Enums\PaymentMethod;
use App\Models\AccountApplication;
use App\Models\Company;
use App\Models\Order;
use App\Models\User;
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
                'Thanks for applying to '.Settings::get('store.site_name').'. We are checking your store and resale certificate.',
                'You will get an email within '.Settings::get('store.approval_sla').' once your account is approved.',
            ],
            'See your application', url('/account'),
        ));

        if (Settings::get('alerts.new_application')) {
            self::toStaff(new Notice(
                'New account application: '.$company->display_name,
                [$company->display_name.' ('.$company->business_type->label().') applied for a wholesale account.'],
                'Review applications', url('/admin/applications'),
            ));
        }
    }

    public static function documentRequested(AccountApplication $application, ?string $note): void
    {
        self::toCompany($application->company, new Notice(
            'Please upload a document to finish your application',
            array_values(array_filter([
                'We need one more document before we can approve your wholesale account.',
                $note ? 'Note from our team: '.$note : 'Please upload a signed, current state resale certificate.',
            ])),
            'Upload the document', url('/account/documents'),
        ));
    }

    public static function applicationApproved(Company $company): void
    {
        self::toCompany($company, new Notice(
            'Your wholesale account is approved',
            [
                'Welcome to '.Settings::get('store.site_name').'. Your account is approved and wholesale prices are now visible.',
                'Minimum order '.Money::format((int) Settings::get('order_rules.minimum_cents')).' · free shipping over '.Money::format((int) Settings::get('order_rules.free_shipping_cents')).'.',
            ],
            'Start ordering', url('/catalog'),
        ));
    }

    public static function applicationDeclined(Company $company, ?string $note): void
    {
        self::toCompany($company, new Notice(
            'About your wholesale application',
            array_values(array_filter([
                'We could not approve your wholesale account this time.',
                $note ? 'Reason: '.$note : null,
                'You can apply again once you have a signed resale certificate for a retail store or salon.',
            ])),
            'Apply again', url('/apply'),
        ));
    }

    public static function orderPlaced(Order $order): void
    {
        $lines = ['Thanks! We received order '.$order->number.' for '.Money::format($order->total_cents).'.'];
        $after = [];
        if ($order->payment_method === PaymentMethod::Zelle) {
            $lines[] = 'Send '.Money::format($order->total_cents).' with Zelle to '.Settings::get('payments.zelle_handle').' and put '.$order->number.' in the memo.';
        } elseif ($order->payment_method === PaymentMethod::Check) {
            $lines[] = 'Make the check payable to '.Settings::get('payments.check_payable_to').' for '.Money::format($order->total_cents).' and mail it to '.Settings::get('payments.check_mail_to').'. Write '.$order->number.' on the memo line.';
        }
        if ($order->hold_expires_at) {
            $after[] = 'We are holding your stock until '.$order->hold_expires_at->setTimezone(BusinessCalendar::timezone())->format('l, M j').'.';
        }

        self::toCompany($order->company, new Notice('Order '.$order->number.' placed', $lines, 'View your order', url('/account/orders/'.$order->number), $after));

        if (Settings::get('alerts.new_order')) {
            self::toStaff(new Notice(
                'New order '.$order->number.' · '.Money::format($order->total_cents),
                [$order->company->display_name.' placed '.$order->number.' ('.$order->payment_method->label().').'],
                'Open the order', url('/admin/orders?selected='.$order->number),
            ));
        }
    }

    public static function paymentConfirmed(Order $order): void
    {
        self::toCompany($order->company, new Notice(
            'Payment received for '.$order->number,
            ['We received your payment of '.Money::format($order->total_cents).'. Your order is going to the packing queue.'],
            'View your order', url('/account/orders/'.$order->number),
        ));

        if ($order->payment_method->isOffline() && Settings::get('alerts.offline_payment_paid')) {
            self::toStaff(new Notice(
                $order->payment_method->label().' payment marked paid: '.$order->number,
                [$order->number.' from '.$order->company->display_name.' is paid and ready to pack.'],
                'Packing queue', url('/admin'),
            ));
        }
    }

    public static function orderShipped(Order $order): void
    {
        $lines = $order->isPickup()
            ? ['Order '.$order->number.' is ready for pickup at '.Settings::get('store.warehouse_location').'.']
            : ['Order '.$order->number.' is on its way.', 'Carrier: '.$order->carrier.' · Tracking: '.$order->tracking_number];

        self::toCompany($order->company, new Notice(
            $order->isPickup() ? 'Order '.$order->number.' is ready for pickup' : 'Order '.$order->number.' shipped',
            $lines, 'View your order', url('/account/orders/'.$order->number),
        ));
    }

    public static function holdExpiring(Order $order): void
    {
        self::toCompany($order->company, new Notice(
            'Your stock hold for '.$order->number.' ends soon',
            ['We are holding your stock for '.$order->number.' until '.$order->hold_expires_at?->setTimezone(BusinessCalendar::timezone())->format('l, M j').'.', 'Please send '.Money::format($order->total_cents).' with the order number in the memo.'],
            'How to pay', url('/account/orders/'.$order->number),
        ));
        self::toStaff(new Notice('Stock hold ends soon: '.$order->number, [$order->company->display_name.' has not paid '.$order->number.' yet.'], 'Open payments', url('/admin/payments')));
    }

    public static function certificateExpiring(Company $company, string $date): void
    {
        self::toCompany($company, new Notice(
            'Your resale certificate expires soon',
            ['The resale certificate on file expires on '.$date.'. Upload a new one to keep tax-exempt pricing.'],
            'Upload a certificate', url('/account/documents'),
        ));
    }

    public static function invitation(string $email, string $name, string $token, string $who): void
    {
        Notification::route('mail', $email)->notify(new Notice(
            'You are invited to '.Settings::get('store.site_name'),
            [$who.' invited you to join '.Settings::get('store.site_name').'.'],
            'Accept the invitation', url('/invitations/'.$token),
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

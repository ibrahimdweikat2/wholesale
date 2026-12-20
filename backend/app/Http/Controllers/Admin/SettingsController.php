<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminScope;
use App\Enums\Role;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Controller;
use App\Models\TaxRate;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Mailer;
use App\Rules\PersonName;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    private const AMOUNT = 'Write an amount, for example 250.00.';

    private const RATE = 'Write the rate in percent, between 0 and 20.';

    public function edit(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->page([
            'settings' => [
                'store' => Settings::group('store'),
                'order_rules' => Settings::group('order_rules'),
                'payments' => Settings::group('payments'),
                'tax' => Settings::group('tax'),
                'alerts' => Settings::group('alerts'),
            ],
            'stripeConnected' => filled(config('cashier.key')) && filled(config('cashier.secret')),
            'stripeTestMode' => str_contains((string) config('cashier.secret'), '_test_'),
            'stripeWebhook' => filled(config('cashier.webhook.secret')),
            // Admins do not see that there is a super admin (ADR-032): not here, and not in the messages below.
            'team' => User::whereIn('role', $user->isSuperAdmin() ? [Role::Admin, Role::SuperAdmin] : [Role::Admin])->orderByDesc('role')->orderBy('name')->get()
                ->map(fn (User $u) => ['id' => $u->id, 'initial' => mb_strtoupper(mb_substr($u->name, 0, 1)), 'name' => $u->name, 'email' => $u->email, 'role' => $u->roleLabel(), 'you' => $u->id === $user->id, 'canManage' => $this->canManage($user, $u)]),
            'invites' => TeamInvitation::whereNull('company_id')->whereNull('accepted_at')->where('expires_at', '>', now())->get()
                ->filter(fn (TeamInvitation $i) => $this->knows($user, $i->role))
                ->map(fn (TeamInvitation $i) => ['id' => $i->id, 'email' => $i->email, 'role' => $i->admin_scope ? 'Admin · packing only' : $i->role->label()])->values(),
            ...($user->isSuperAdmin() ? ['canGrantSuperAdmin' => true] : []),
            // Every state, with the sales tax rate in percent; null = no rate yet, so stores without a certificate cannot order there.
            'taxRates' => TaxRate::percentByState(CheckoutController::states()),
            'timezones' => ['America/New_York', 'America/Chicago', 'America/Denver', 'America/Phoenix', 'America/Los_Angeles'],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store.legal_name' => ['required', 'string', 'max:160'],
            'store.site_name' => ['required', 'string', 'max:80'],
            'store.support_email' => ['required', 'string', 'max:160'],
            'store.support_phone' => ['nullable', 'string', 'max:40'],
            'store.warehouse_location' => ['required', 'string', 'max:160'],
            'store.warehouse_state' => ['required', 'string', 'size:2', 'alpha:ascii'],
            'store.timezone' => ['required', 'timezone'],
            'store.approval_sla' => ['required', 'string', 'max:60'],
            'order_rules.minimum_cents' => ['required', 'integer', 'min:0'],
            'order_rules.free_shipping_cents' => ['required', 'integer', 'min:0'],
            'order_rules.ground_cents' => ['required', 'integer', 'min:0'],
            'order_rules.express_cents' => ['required', 'integer', 'min:0'],
            'order_rules.hold_business_days' => ['required', 'integer', 'min:1', 'max:30'],
            'order_rules.pickup_enabled' => ['required', 'boolean'],
            'order_rules.handling_text' => ['required', 'string', 'max:60'],
            'payments.card_enabled' => ['required', 'boolean'],
            'payments.payout_account' => ['nullable', 'string', 'max:120'],
            'payments.zelle_enabled' => ['required', 'boolean'],
            'payments.zelle_handle' => ['nullable', 'required_if_accepted:payments.zelle_enabled', 'string', 'max:160'],
            'payments.zelle_name' => ['nullable', 'required_if_accepted:payments.zelle_enabled', 'string', 'max:160'],
            'payments.check_enabled' => ['required', 'boolean'],
            'payments.check_payable_to' => ['nullable', 'required_if_accepted:payments.check_enabled', 'string', 'max:160'],
            'tax.require_certificate_to_approve' => ['required', 'boolean'],
            'tax.charge_tax_without_certificate' => ['required', 'boolean'],
            'alerts.new_application' => ['required', 'boolean'],
            'tax_rates' => ['sometimes', 'array:'.implode(',', CheckoutController::states())],
            'tax_rates.*' => ['nullable', 'numeric', 'min:0', 'max:20'],
        ], [
            'payments.zelle_handle.required_if_accepted' => 'Add the Zelle email or phone, or turn Zelle off.',
            'payments.zelle_name.required_if_accepted' => 'Add the name buyers will see in Zelle, or turn Zelle off.',
            'payments.check_payable_to.required_if_accepted' => 'Add who checks are payable to, or turn checks off.',
            ...collect(['minimum_cents', 'free_shipping_cents', 'ground_cents', 'express_cents'])
                ->flatMap(fn (string $k) => ["order_rules.$k.required" => self::AMOUNT, "order_rules.$k.integer" => self::AMOUNT, "order_rules.$k.min" => self::AMOUNT])->all(),
            'tax_rates.*.numeric' => self::RATE,
            'tax_rates.*.min' => self::RATE,
            'tax_rates.*.max' => self::RATE,
        ], ['store.warehouse_state' => 'warehouse state', 'order_rules.hold_business_days' => 'number of days', 'order_rules.handling_text' => 'handling time']);

        $rates = $data['tax_rates'] ?? null;
        $settings = Arr::except($data, 'tax_rates');
        $settings['store']['warehouse_state'] = strtoupper($settings['store']['warehouse_state']);

        DB::transaction(function () use ($settings, $rates, $request) {
            foreach ($settings as $group => $values) {
                Settings::set($group, $values, $request->user());
            }
            if ($rates !== null) {
                TaxRate::saveStates($rates);
            }
        });
        Audit::log('settings.updated', null, $data);
        $this->toast('Settings saved.');

        return $this->done();
    }

    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', new PersonName],
            'email' => ['required', 'string', 'email', 'max:190', TeamInvitation::freeEmail()],
            'role' => ['required', Rule::in($this->grantableRoles($request->user()))],
        ]);

        $token = TeamInvitation::issue([
            'email' => Str::lower($data['email']),
            'name' => $data['name'],
            'role' => $data['role'] === 'super_admin' ? Role::SuperAdmin : Role::Admin,
            'admin_scope' => $data['role'] === 'packing' ? AdminScope::Packing : null,
            'invited_by' => $request->user()->id,
        ]);
        Mailer::invitation($data['email'], $data['name'], $token, $request->user()->isSuperAdmin() ? null : $request->user()->name);
        Audit::log('team.invited', null, ['email' => $data['email'], 'role' => $data['role']]);
        $this->toast('Invitation sent to '.$data['email'].'.');

        return $this->done();
    }

    /** The link in the email stops working at once, for example when it went to the wrong address. */
    public function cancelInvitation(Request $request, TeamInvitation $invitation): JsonResponse
    {
        abort_unless($invitation->company_id === null && $invitation->accepted_at === null, 404);
        abort_unless($this->knows($request->user(), $invitation->role), 404);

        $invitation->delete();
        Audit::log('team.invitation_cancelled', null, ['email' => $invitation->email]);
        $this->toast('The invitation to '.$invitation->email.' was cancelled.');

        return $this->done();
    }

    public function updateMember(Request $request, User $member): JsonResponse
    {
        abort_unless($this->knows($request->user(), $member->role), 404);
        abort_unless($this->canManage($request->user(), $member), 403);
        $data = $request->validate(['role' => ['required', Rule::in([...$this->grantableRoles($request->user()), 'remove'])]]);

        if ($data['role'] === 'remove') {
            $member->delete();
            Audit::log('team.removed', null, ['email' => $member->email]);
            $this->toast($member->name.' was removed.');

            return $this->done();
        }

        $member->update([
            'role' => $data['role'] === 'super_admin' ? Role::SuperAdmin : Role::Admin,
            'admin_scope' => $data['role'] === 'packing' ? AdminScope::Packing : null,
        ]);
        Audit::log('team.role_changed', $member, ['role' => $data['role']]);
        $this->toast($member->name.' is now '.$member->fresh()->roleLabel().'.');

        return $this->done();
    }

    /** Nobody changes their own role. Who is a super admin is checked before this (knows()). */
    private function canManage(User $actor, User $member): bool
    {
        return $member->isStaff() && $member->id !== $actor->id;
    }

    /** For an admin a super admin does not exist: they cannot see, change, remove or cancel one. */
    private function knows(User $actor, Role $role): bool
    {
        return $actor->isSuperAdmin() || $role !== Role::SuperAdmin;
    }

    /** @return list<string> */
    private function grantableRoles(User $actor): array
    {
        return $actor->isSuperAdmin() ? ['admin', 'packing', 'super_admin'] : ['admin', 'packing'];
    }
}

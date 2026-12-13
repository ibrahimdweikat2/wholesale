<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminScope;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Mailer;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('admin/settings', [
            'settings' => [
                'store' => Settings::group('store'),
                'order_rules' => Settings::group('order_rules'),
                'payments' => Settings::group('payments'),
                'tax' => Settings::group('tax'),
                'alerts' => Settings::group('alerts'),
            ],
            'stripeConnected' => filled(config('cashier.key')) && filled(config('cashier.secret')),
            'team' => User::whereIn('role', [Role::Admin, Role::SuperAdmin])->orderByDesc('role')->orderBy('name')->get()
                ->map(fn (User $u) => ['id' => $u->id, 'initial' => mb_strtoupper(mb_substr($u->name, 0, 1)), 'name' => $u->name, 'email' => $u->email, 'role' => $u->roleLabel(), 'you' => $u->id === $user->id]),
            'invites' => TeamInvitation::whereNull('company_id')->whereNull('accepted_at')->where('expires_at', '>', now())->get()
                ->map(fn (TeamInvitation $i) => ['email' => $i->email, 'role' => $i->admin_scope ? 'Admin · packing only' : $i->role->label()]),
            'canManageTeam' => $user->isSuperAdmin(),
            'timezones' => ['America/New_York', 'America/Chicago', 'America/Denver', 'America/Phoenix', 'America/Los_Angeles'],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store.legal_name' => ['required', 'string', 'max:160'],
            'store.site_name' => ['required', 'string', 'max:80'],
            'store.support_email' => ['required', 'string', 'max:160'],
            'store.support_phone' => ['nullable', 'string', 'max:40'],
            'store.warehouse_location' => ['required', 'string', 'max:160'],
            'store.warehouse_state' => ['required', 'string', 'size:2'],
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
            'payments.zelle_handle' => ['nullable', 'string', 'max:160'],
            'payments.zelle_name' => ['nullable', 'string', 'max:160'],
            'payments.check_enabled' => ['required', 'boolean'],
            'payments.check_payable_to' => ['nullable', 'string', 'max:160'],
            'payments.check_mail_to' => ['nullable', 'string', 'max:255'],
            'tax.require_certificate_to_approve' => ['required', 'boolean'],
            'tax.charge_tax_without_certificate' => ['required', 'boolean'],
            'alerts.new_order' => ['required', 'boolean'],
            'alerts.new_application' => ['required', 'boolean'],
            'alerts.offline_payment_paid' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($data, $request) {
            foreach ($data as $group => $values) {
                Settings::set($group, $values, $request->user());
            }
        });
        Audit::log('settings.updated', null, $data);
        $this->toast('Settings saved.');

        return back();
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role' => ['required', Rule::in(['admin', 'packing', 'super_admin'])],
        ]);

        $token = Str::random(48);
        TeamInvitation::create([
            'email' => Str::lower($data['email']),
            'name' => $data['name'],
            'role' => $data['role'] === 'super_admin' ? Role::SuperAdmin : Role::Admin,
            'admin_scope' => $data['role'] === 'packing' ? AdminScope::Packing : null,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(7),
        ]);
        Mailer::invitation($data['email'], $data['name'], $token, $request->user()->name);
        Audit::log('team.invited', null, ['email' => $data['email'], 'role' => $data['role']]);
        $this->toast('Invitation sent to '.$data['email'].'.');

        return back();
    }

    public function updateMember(Request $request, User $member): RedirectResponse
    {
        abort_unless($member->isStaff() && $member->id !== $request->user()->id, 403);
        $data = $request->validate(['role' => ['required', Rule::in(['admin', 'packing', 'super_admin', 'remove'])]]);

        if ($data['role'] === 'remove') {
            $member->delete();
            Audit::log('team.removed', null, ['email' => $member->email]);
            $this->toast($member->name.' was removed.');

            return back();
        }

        $member->update([
            'role' => $data['role'] === 'super_admin' ? Role::SuperAdmin : Role::Admin,
            'admin_scope' => $data['role'] === 'packing' ? AdminScope::Packing : null,
        ]);
        Audit::log('team.role_changed', $member, ['role' => $data['role']]);
        $this->toast($member->name.' is now '.$member->fresh()->roleLabel().'.');

        return back();
    }
}

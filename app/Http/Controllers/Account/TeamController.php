<?php

namespace App\Http\Controllers\Account;

use App\Enums\CompanyRole;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Mailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        return Inertia::render('account/team', [
            'members' => $company->users()->orderBy('id')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email,
                'role' => $u->company_role?->label() ?? 'Member', 'you' => $u->id === $user->id,
            ]),
            'invites' => TeamInvitation::where('company_id', $company->id)->whereNull('accepted_at')->where('expires_at', '>', now())
                ->get()->map(fn (TeamInvitation $i) => ['email' => $i->email, 'expires' => $i->expires_at->format('M j')]),
            'canManage' => $user->isCompanyOwner(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isCompanyOwner(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
        ]);

        $token = Str::random(48);
        TeamInvitation::create([
            'email' => Str::lower($data['email']),
            'name' => $data['name'],
            'company_id' => $user->company_id,
            'role' => Role::Buyer,
            'company_role' => CompanyRole::Member,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $user->id,
            'expires_at' => now()->addDays(7),
        ]);
        Mailer::invitation($data['email'], $data['name'], $token, $user->name.' ('.$user->company->display_name.')');
        $this->toast('Invitation sent to '.$data['email'].'.');

        return back();
    }

    public function destroy(Request $request, User $member): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isCompanyOwner() && $member->company_id === $user->company_id && $member->id !== $user->id, 403);

        $member->update(['company_id' => null, 'company_role' => null]);
        $member->cart()->delete();
        $this->toast($member->name.' was removed from your team.');

        return back();
    }
}

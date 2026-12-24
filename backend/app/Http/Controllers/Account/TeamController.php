<?php

namespace App\Http\Controllers\Account;

use App\Enums\CompanyRole;
use App\Enums\Role;
use App\Exceptions\BusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Mailer;
use App\Rules\PersonName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        return $this->page([
            'members' => $company->users()->orderBy('id')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email,
                'owner' => $u->isCompanyOwner(), 'you' => $u->id === $user->id,
            ]),
            'invites' => TeamInvitation::where('company_id', $company->id)->whereNull('accepted_at')->where('expires_at', '>', now())
                ->get()->map(fn (TeamInvitation $i) => ['id' => $i->id, 'email' => $i->email, 'name' => $i->name, 'access' => $i->company_role->value ?? 'member', 'expires' => $i->expires_at->format('M j')]),
            'canManage' => $user->isCompanyOwner(),
            'canInvite' => $user->canInvite(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isCompanyOwner(), 403);
        if (! $user->canInvite()) {
            throw new BusinessRuleViolation('You can invite your team once your store is approved and your email is verified.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', new PersonName],
            'email' => ['required', 'string', 'email', 'max:190', TeamInvitation::freeEmail()],
            'access' => ['sometimes', Rule::enum(CompanyRole::class)],
        ]);
        // Sent again: only the newest link works.
        TeamInvitation::where('company_id', $user->company_id)->where('email', Str::lower($data['email']))->whereNull('accepted_at')->delete();

        $token = TeamInvitation::issue([
            'email' => Str::lower($data['email']),
            'name' => $data['name'],
            'company_id' => $user->company_id,
            'role' => Role::Buyer,
            'company_role' => $data['access'] ?? CompanyRole::Member,
            'invited_by' => $user->id,
        ]);
        Mailer::invitation($data['email'], $data['name'], $token, $user->name.' ('.$user->company->display_name.')');
        $this->toast('Invitation sent to '.$data['email'].'.');

        return $this->done();
    }

    /** The link in the email stops working at once. */
    public function cancelInvitation(Request $request, TeamInvitation $invitation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($invitation->company_id === $user->company_id && $invitation->accepted_at === null, 404);
        abort_unless($user->isCompanyOwner(), 403);

        $invitation->delete();
        $this->toast('The invitation to '.$invitation->email.' was cancelled.');

        return $this->done();
    }

    public function destroy(Request $request, User $member): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isCompanyOwner() && $member->company_id === $user->company_id && $member->id !== $user->id, 403);

        $member->update(['company_id' => null, 'company_role' => null]);
        $member->cart()->delete();
        $this->toast($member->name.' was removed from your team.');

        return $this->done();
    }
}

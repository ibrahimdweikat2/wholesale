<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Rules\PersonName;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class InvitationController extends Controller
{
    public function show(string $token): JsonResponse
    {
        $invite = TeamInvitation::findByToken($token) ?? abort(404);

        return $this->page([
            'token' => $token,
            'email' => $invite->email,
            'name' => $invite->name,
            // What the person may do in the store; null for our own team.
            'access' => $invite->company_id ? ($invite->company_role->value ?? 'member') : null,
            'joining' => $invite->company->display_name ?? Settings::get('store.site_name').' team',
        ]);
    }

    public function store(Request $request, string $token): JsonResponse
    {
        $invite = TeamInvitation::findByToken($token) ?? abort(404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', new PersonName],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($invite, $data) {
            // The link works once, also when it is sent twice at the same moment.
            $invite = TeamInvitation::open()->lockForUpdate()->find($invite->id) ?? abort(404);
            $user = User::query()->where('email', $invite->email)->lockForUpdate()->first();
            abort_if($user && ! $user->hasNoStore(), 422, 'An account with this email already exists.');

            // Someone who was removed from a store comes back with the same account. But anybody can type an address
            // in their profile: an account that never proved it is theirs gives the address up and is left behind.
            if ($user && ! $user->hasVerifiedEmail()) {
                $user->update(['email' => 'unconfirmed-'.$user->id.'@account.invalid']);
                $user = null;
            }
            $user ??= new User(['email' => $invite->email]);

            $user->fill([
                'name' => $data['name'],
                'password' => $data['password'],
                'role' => $invite->role,
                'admin_scope' => $invite->admin_scope,
                'company_id' => $invite->company_id,
                'company_role' => $invite->company_role,
                'email_verified_at' => now(),
            ])->save();
            $invite->update(['accepted_at' => now()]);

            return $user;
        });

        Auth::login($user);

        return $this->goTo($user->isStaff() ? '/admin' : '/');
    }
}

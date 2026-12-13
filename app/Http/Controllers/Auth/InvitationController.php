<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function show(string $token): Response
    {
        $invite = TeamInvitation::findByToken($token);
        abort_unless($invite, 404);

        return Inertia::render('auth/invitation', [
            'token' => $token,
            'email' => $invite->email,
            'name' => $invite->name,
            'joining' => $invite->company?->display_name ?? Settings::get('store.site_name').' team',
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $invite = TeamInvitation::findByToken($token);
        abort_unless($invite, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::defaults(), 'min:8'],
        ]);

        abort_if(User::where('email', $invite->email)->exists(), 422, 'An account with this email already exists.');

        $user = DB::transaction(function () use ($invite, $data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $invite->email,
                'password' => $data['password'],
                'role' => $invite->role,
                'admin_scope' => $invite->admin_scope,
                'company_id' => $invite->company_id,
                'company_role' => $invite->company_role,
                'email_verified_at' => now(),
            ]);
            $invite->update(['accepted_at' => now()]);

            return $user;
        });

        Auth::login($user);

        return redirect($user->isStaff() ? '/admin' : '/catalog');
    }
}

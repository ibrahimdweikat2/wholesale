<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Notifications\Mailer;
use App\Support\Audit;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): JsonResponse
    {
        return $this->page([
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->hasSession() ? $request->session()->get('status') : null,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): JsonResponse
    {
        $user = $request->user();
        $before = $user->email;
        $user->fill($request->safe()->only(['name', 'email']));
        $moved = $user->isDirty('email');
        if ($moved) {
            $user->email_verified_at = null;
        }
        $user->save();

        if ($moved) {
            Audit::log('user.email_changed', $user, ['from' => $before, 'to' => $user->email]);
            $user->sendEmailVerificationNotification();
            Mailer::emailChanged($before, $user->email);
        }

        $this->toast('Profile updated.'.($moved ? ' Open the link we sent to '.$user->email.' to confirm it.' : ''));

        return $this->done();
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): JsonResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->goTo('/');
    }
}

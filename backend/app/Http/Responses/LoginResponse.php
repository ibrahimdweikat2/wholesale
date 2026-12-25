<?php

namespace App\Http\Responses;

use App\Enums\CompanyStatus;
use App\Models\User;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * After sign-in the React app opens: the back office for staff, the home page for
 * approved buyers, the account status page for everyone else.
 */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        /** @var User $user */
        $user = $request->user();

        // They came from the link in "Verify your email" and had to sign in first: go on with it. It is an address of the
        // API, so the browser opens it, and it ends on the account page. Nothing else may be opened this way.
        $asked = (string) $request->session()->pull('url.intended');
        if (! $user->hasVerifiedEmail() && str_starts_with($asked, url('/api/auth/email/verify/'.$user->id).'/')) {
            return response()->json(['ok' => true, 'redirect' => $asked]);
        }

        if ($user->isStaff()) {
            $path = $user->isPackingOnly() ? '/admin/orders' : '/admin';
        } else {
            $approved = in_array($user->company?->status, [CompanyStatus::Approved, CompanyStatus::OnHold], true);
            $path = $approved ? '/' : '/account';
        }

        return response()->json(['ok' => true, 'redirect' => $path]);
    }
}

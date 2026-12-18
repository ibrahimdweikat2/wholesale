<?php

namespace App\Http\Responses;

use App\Enums\CompanyStatus;
use App\Models\User;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * After sign-in the React app opens: the back office for staff, the catalog for
 * approved buyers, the account status page for everyone else.
 */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isStaff()) {
            $path = $user->isPackingOnly() ? '/admin/orders' : '/admin';
        } else {
            $approved = in_array($user->company?->status, [CompanyStatus::Approved, CompanyStatus::OnHold], true);
            $path = $approved ? '/catalog' : '/account';
        }

        return response()->json(['ok' => true, 'redirect' => $path]);
    }
}

<?php

namespace App\Http\Responses;

use App\Enums\CompanyStatus;
use App\Models\User;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/** After sign-in: staff go to the back office, approved buyers to the catalog, others to their status page. */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isStaff()) {
            return redirect()->intended($user->isPackingOnly() ? '/admin/orders' : '/admin');
        }

        $approved = in_array($user->company?->status, [CompanyStatus::Approved, CompanyStatus::OnHold], true);

        return redirect()->intended($approved ? '/catalog' : '/account');
    }
}

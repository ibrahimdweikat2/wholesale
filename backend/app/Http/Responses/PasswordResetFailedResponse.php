<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;

/** A wrong link and an unknown address get the same answer (see PasswordResetLinkResponse). */
class PasswordResetFailedResponse implements FailedPasswordResetResponse
{
    public function toResponse($request): JsonResponse
    {
        throw ValidationException::withMessages(['email' => 'This link does not work any more. Ask for a new one.']);
    }
}

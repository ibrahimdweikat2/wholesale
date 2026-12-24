<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\SignInLock;
use App\Support\Suspicious;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/** Runs around Fortify's password check: the lock after wrong passwords, and no "keep me signed in" for our own team. */
class GuardSignIn
{
    public function __construct(private readonly SignInLock $lock) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $email = (string) $request->input(Fortify::username());
        $who = User::firstWhere('email', $email) ?? $email;

        try {
            $this->lock->begin($who);
        } catch (ValidationException $e) {
            Suspicious::record($request, 'sign_in');
            throw $e;
        }

        // The back office shows every customer: a computer that is left alone signs out by itself (SESSION_LIFETIME).
        if ($who instanceof User && $who->isStaff()) {
            $request->merge(['remember' => false]);
        }

        $response = $next($request);

        // A wrong password arrives here as an answer and not as an exception: the pipeline turned it into one. So ask
        // whether somebody is signed in, and never open the lock for anything else.
        if (Auth::guard(config('fortify.guard'))->check()) {
            $this->lock->open($who);
        } else {
            // The lock above counts per account; this counts per address, for somebody who tries many accounts.
            Suspicious::record($request, 'sign_in');
            $this->lock->failed($who);
        }

        return $response;
    }
}

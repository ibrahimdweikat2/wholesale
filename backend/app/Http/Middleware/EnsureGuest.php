<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Apply and invitation screens are for signed-out visitors only (replaces the redirecting "guest" middleware).
 * "guest-only:reapply" also lets in the owner of a declined store, who can send a new application.
 */
class EnsureGuest
{
    public function handle(Request $request, Closure $next, string $except = ''): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user && ! ($except === 'reapply' && $user->canReapply())) {
            return response()->json([
                'message' => 'You are already signed in.',
                'redirect' => $user->isStaff() ? '/admin' : '/account',
            ], 409);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Buyer pages (account, cart, checkout). Staff are sent to the back office. */
class EnsureBuyer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isStaff()) {
            return response()->json(['message' => 'This page is for store accounts.', 'redirect' => '/admin'], 403);
        }

        abort_unless($user?->isBuyer() && $user->company_id !== null, 403);

        return $next($request);
    }
}

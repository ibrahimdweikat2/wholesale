<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back office access. Scopes: fulfilment (any staff), admin (full admins), super (super admin).
 * Packing-only staff who open another admin screen are sent to the orders screen.
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next, string $scope = 'admin'): Response
    {
        $user = $request->user();

        $allowed = match ($scope) {
            'fulfilment' => $user?->isStaff(),
            'super' => $user?->isSuperAdmin(),
            default => $user?->isFullAdmin(),
        };

        if (! $allowed) {
            if ($user?->isPackingOnly() && $request->isMethod('GET')) {
                return response()->json(['message' => 'Your role can only pack orders.', 'redirect' => '/admin/orders'], 403);
            }

            abort(403);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff access by scope:
 *  - fulfilment: any staff, including "Admin · packing only"
 *  - admin:      full admins and the super admin
 *  - super:      the super admin only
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
                return redirect('/admin/orders');
            }
            abort(403);
        }

        return $next($request);
    }
}

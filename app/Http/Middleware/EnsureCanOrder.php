<?php

namespace App\Http\Middleware;

use App\Enums\CompanyStatus;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Only verified buyers of an approved (not on hold) store can use the cart and checkout. */
class EnsureCanOrder
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->canOrder()) {
            return $next($request);
        }

        if ($user && ! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        $message = match ($user?->company?->status) {
            CompanyStatus::OnHold => 'Your account is on hold. Contact us to place orders again.',
            CompanyStatus::Approved => 'You cannot order right now.',
            default => 'Ordering opens once your account is approved.',
        };

        if ($request->header('X-Inertia') && ! $request->isMethod('GET')) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return redirect('/account');
    }
}

<?php

namespace App\Http\Middleware;

use App\Enums\CompanyStatus;
use Closure;
use Illuminate\Http\Request;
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
            return response()->json(['message' => 'Verify your email address first.', 'redirect' => '/verify-email'], 403);
        }

        $message = match ($user?->company?->status) {
            CompanyStatus::OnHold => 'Your account is on hold. Contact us to place orders again.',
            CompanyStatus::Approved => 'You cannot order right now.',
            default => 'Ordering opens once your account is approved.',
        };

        // A GET is a screen the buyer tried to open: send them to their account.
        // A change (add to cart, checkout) stays on the current screen with an error toast.
        return response()->json([
            'message' => $message,
            'redirect' => $request->isMethod('GET') ? '/account' : null,
            'toast' => ['type' => $request->isMethod('GET') ? 'info' : 'error', 'message' => $message],
        ], 403);
    }
}

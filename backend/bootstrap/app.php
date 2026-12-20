<?php

use App\Exceptions\BusinessRuleViolation;
use App\Http\Middleware\AttachToast;
use App\Http\Middleware\EnsureBuyer;
use App\Http\Middleware\EnsureCanOrder;
use App\Http\Middleware\EnsureGuest;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // POST /api/broadcasting/auth, for the live updates of the back office.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Requests from the React app (SANCTUM_STATEFUL_DOMAINS) get the session,
        // cookie encryption and CSRF checks, so they sign in with cookies.
        $middleware->statefulApi();

        // A changed password ends the other sessions on the web routes too (sign-in, private files). Sanctum does it for the API.
        $middleware->authenticateSessions();

        $middleware->append(SecurityHeaders::class);

        // Fortify's endpoints (api/auth/*) run in the web group: they need the toast too.
        $middleware->api(append: [AttachToast::class]);
        $middleware->web(append: [AttachToast::class]);

        $middleware->alias([
            'buyer' => EnsureBuyer::class,
            'can-order' => EnsureCanOrder::class,
            'staff' => EnsureStaff::class,
            'guest-only' => EnsureGuest::class,
        ]);

        // Stripe webhooks are verified by signature instead of CSRF.
        $middleware->validateCsrfTokens(except: ['stripe/*']);

        // JSON requests get a 401; this is for downloads opened in a browser tab.
        $middleware->redirectGuestsTo(fn () => frontend_url('/login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Business-rule failures that escape a controller become an error toast, never a 500.
        $exceptions->render(function (BusinessRuleViolation $e, Request $request) {
            return response()->json([
                'message' => $e->getMessage(),
                'toast' => ['type' => 'error', 'message' => $e->getMessage()],
            ], 422);
        });
    })->create();

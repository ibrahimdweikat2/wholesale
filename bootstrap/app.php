<?php

use App\Exceptions\BusinessRuleViolation;
use App\Http\Middleware\EnsureBuyer;
use App\Http\Middleware\EnsureCanOrder;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'buyer' => EnsureBuyer::class,
            'can-order' => EnsureCanOrder::class,
            'staff' => EnsureStaff::class,
        ]);

        // Stripe webhooks are verified by signature instead of CSRF.
        $middleware->validateCsrfTokens(except: ['stripe/*']);

        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Business-rule failures that escape a controller become a toast, never a 500.
        $exceptions->render(function (BusinessRuleViolation $e, Request $request) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        });
    })->create();

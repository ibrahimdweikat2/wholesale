<?php

use App\Exceptions\BusinessRuleViolation;
use App\Http\Middleware\AttachToast;
use App\Http\Middleware\EnsureBuyer;
use App\Http\Middleware\EnsureCanOrder;
use App\Http\Middleware\EnsureGuest;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Suspicious;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Only the webhook of Cashier, without its public payment page (AppServiceProvider). Stripe signs it, so it needs no session.
        then: fn () => Route::post('/stripe/webhook', [WebhookController::class, 'handleWebhook'])->name('cashier.webhook'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Requests from the React app (SANCTUM_STATEFUL_DOMAINS) get the session,
        // cookie encryption and CSRF checks, so they sign in with cookies.
        $middleware->statefulApi();
        $middleware->throttleApi();

        // A changed password ends the other sessions on the web routes too (sign-in, private files). Sanctum does it for the API.
        $middleware->authenticateSessions();

        $middleware->append(SecurityHeaders::class);

        // Fortify's endpoints (api/auth/*) run in the web group: they need the toast too.
        $middleware->api(append: [AttachToast::class]);
        $middleware->web(append: [AttachToast::class]);

        // Who may come in is asked before the order or store in the address is looked up: the answer must not tell
        // people without access which numbers exist.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureStaff::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureBuyer::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureCanOrder::class);

        $middleware->alias([
            'buyer' => EnsureBuyer::class,
            'can-order' => EnsureCanOrder::class,
            'staff' => EnsureStaff::class,
            'guest-only' => EnsureGuest::class,
        ]);

        // JSON requests get a 401; this is for downloads opened in a browser tab.
        $middleware->redirectGuestsTo(fn () => frontend_url('/login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The link in "Verify your email", opened by somebody who is not signed in: the sign-in page, which goes on with
        // the link afterwards (LoginResponse), and not the JSON that the rest of the API answers.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return $request->is('api/auth/email/verify/*') && ! $request->expectsJson() ? redirect()->guest(frontend_url('/login')) : null;
        });

        // The same link when it does not work: the page that sends a new one, and says why.
        $exceptions->render(function (HttpException $e, Request $request) {
            if (! $request->is('api/auth/email/verify/*') || $request->expectsJson()) {
                return null;
            }
            $why = match (true) {
                $e->getStatusCode() === 429 => 'wait',
                $e->getStatusCode() !== 403 => null,
                (string) $request->user()?->id !== (string) $request->route('id') => 'other',
                // Older than an hour, changed on the way, or sent to an address the person had before.
                default => 'old',
            };

            return $why ? redirect(frontend_url('/verify-email?link='.$why)) : null;
        });

        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            Suspicious::notice($e, $request);

            return $response;
        });

        // Business-rule failures that escape a controller become an error toast, never a 500.
        $exceptions->render(function (BusinessRuleViolation $e, Request $request) {
            return response()->json([
                'message' => $e->getMessage(),
                'toast' => ['type' => 'error', 'message' => $e->getMessage()],
            ], 422);
        });
    })->create();

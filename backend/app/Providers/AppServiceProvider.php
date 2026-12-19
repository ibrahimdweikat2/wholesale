<?php

namespace App\Providers;

use App\Domain\Pricing\OfferResolver;
use App\Listeners\HandleStripeEvent;
use App\Models\Company;
use App\Models\User;
use App\Services\Visits;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookReceived;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Live offers are loaded once per request (or job).
        $this->app->scoped(OfferResolver::class);
    }

    public function boot(): void
    {
        $this->configureDefaults();

        // Each store (company) is one Stripe customer.
        Cashier::useCustomerModel(Company::class);

        Event::listen(WebhookReceived::class, HandleStripeEvent::class);
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
            rescue(fn () => app(Visits::class)->signedIn(request()));
        });

        Gate::define('see-prices', fn (User $user) => $user->canSeePrices());
        Gate::define('order', fn (User $user) => $user->canOrder());

        RateLimiter::for('apply', fn (Request $request) => Limit::perHour(5)->by($request->ip()));
        RateLimiter::for('team-invitations', fn (Request $request) => Limit::perHour(20)->by((string) $request->user()?->company_id));
        RateLimiter::for('certificates', fn (Request $request) => Limit::perHour(10)->by((string) $request->user()?->company_id));

        // Names and notes that people typed are text in our emails, never links.
        Markdown::withSecuredEncoding();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)->mixedCase()->letters()->numbers()->symbols()->uncompromised()
            : null,
        );
    }
}

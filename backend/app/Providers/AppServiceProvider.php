<?php

namespace App\Providers;

use App\Domain\Pricing\OfferResolver;
use App\Listeners\HandleStripeEvent;
use App\Models\Company;
use App\Models\User;
use App\Services\Visits;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        $this->app->scoped(Settings::STORED, fn () => Settings::readStored());

        // Cashier adds a public payment page that we do not use. Its webhook is in bootstrap/app.php.
        Cashier::ignoreRoutes();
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

        // Every request to the API: far more than a person clicks, far less than a program can send.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(300)->by($this->visitor($request)));
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)->by($this->visitor($request)));
        RateLimiter::for('quick-order', fn (Request $request) => Limit::perMinute(30)->by($this->visitor($request)));
        RateLimiter::for('open-invitation', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('staff-invitations', fn (Request $request) => Limit::perHour(30)->by($this->visitor($request)));
        RateLimiter::for('apply', fn (Request $request) => Limit::perHour(5)->by($request->ip()));
        RateLimiter::for('team-invitations', fn (Request $request) => Limit::perHour(20)->by((string) $request->user()?->company_id));
        RateLimiter::for('certificates', fn (Request $request) => Limit::perHour(10)->by((string) $request->user()?->company_id));

        // Names and notes that people typed are text in our emails, never links.
        Markdown::withSecuredEncoding();
    }

    /** People who are signed in count by their account: many stores can share one address. */
    private function visitor(Request $request): string
    {
        $id = $request->user()?->id;

        return $id ? 'account:'.$id : 'address:'.$request->ip();
    }

    protected function configureDefaults(): void
    {
        // Links in emails and signed links, also when a proxy in front of us speaks http with this server.
        URL::forceHttps(app()->isProduction());

        // A list that asks the database again for every row fails the tests. Nowhere else: there it would only be slow.
        Model::preventLazyLoading(app()->runningUnitTests());

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(app()->isProduction());

        // The same everywhere, so the screens show the rules that count on the server. Only the list of leaked passwords
        // needs the internet. bcrypt does not look at anything after 72 characters.
        Password::defaults(function (): Password {
            $rule = Password::min(12)->max(72)->mixedCase()->letters()->numbers()->symbols();

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }
}

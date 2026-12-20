<?php

namespace App\Providers;

use App\Domain\Pricing\OfferResolver;
use App\Events\StaffDataChanged;
use App\Listeners\HandleStripeEvent;
use App\Models\AccountApplication;
use App\Models\BusinessDocument;
use App\Models\Company;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Visits;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookReceived;
use NotificationChannels\WebPush\Events\NotificationFailed;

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

        // The open screens of the back office follow along (docs/03 §12).
        foreach ([Order::class, Payment::class, AccountApplication::class, BusinessDocument::class, Company::class] as $model) {
            $model::saved(fn () => StaffDataChanged::announce());
        }
        // A device that is gone is removed by the package. Anything else is for us to look at, for example wrong keys.
        Event::listen(NotificationFailed::class, function (NotificationFailed $event): void {
            if (! $event->report->isSubscriptionExpired()) {
                Log::warning('A notification was refused: '.$event->report->getReason());
            }
        });

        // A device where somebody signs out gets no more notifications for them: the next person may be somebody else.
        Event::listen(Logout::class, function (Logout $event): void {
            $device = request()->input('push_endpoint');
            if ($event->user instanceof User && is_string($device)) {
                $event->user->deletePushSubscription($device);
            }
        });

        Gate::define('see-prices', fn (User $user) => $user->canSeePrices());
        Gate::define('order', fn (User $user) => $user->canOrder());

        RateLimiter::for('apply', fn (Request $request) => Limit::perHour(5)->by($request->ip()));
        RateLimiter::for('team-invitations', fn (Request $request) => Limit::perHour(20)->by((string) $request->user()?->company_id));
        RateLimiter::for('push', fn (Request $request) => Limit::perMinute(20)->by((string) $request->user()?->id));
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

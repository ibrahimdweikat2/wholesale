<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\PasswordResetFailedResponse;
use App\Http\Responses\PasswordResetLinkResponse;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

/**
 * Fortify runs headless (config/fortify.php: views => false, prefix => api/auth).
 * The React app renders the sign-in, reset and verification screens and calls
 * these endpoints with JSON.
 */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponse::class, \App\Http\Responses\LoginResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(FailedPasswordResetResponse::class, PasswordResetFailedResponse::class);
    }

    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // The reset link in the email opens the React screen, which posts to /api/auth/reset-password.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => frontend_url(
            '/reset-password/'.$token.'?email='.urlencode($user->getEmailForPasswordReset()),
        ));

        RateLimiter::for('login', function (Request $request) {
            // Anything but text is refused by the validation right after this.
            $email = $request->input(Fortify::username());
            $throttleKey = Str::transliterate(Str::lower(is_string($email) ? $email : '').'|'.$request->ip());

            return [
                Limit::perMinute(5)->by($throttleKey),
                // The same computer trying one password on many accounts.
                Limit::perMinute(20)->by('minute:'.$request->ip()),
                Limit::perHour(100)->by('hour:'.$request->ip()),
            ];
        });

        // Runs on all of Fortify's endpoints (config/fortify.php), which have no limit of their own for these two.
        RateLimiter::for('password-reset', fn (Request $request) => $request->is('api/auth/forgot-password', 'api/auth/reset-password')
            ? [Limit::perMinute(6)->by('minute:'.$request->ip()), Limit::perHour(30)->by('hour:'.$request->ip())]
            : Limit::none());
    }
}

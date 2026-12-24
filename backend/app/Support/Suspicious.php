<?php

namespace App\Support;

use App\Models\Concerns\OwnedByCompany;
use App\Models\Concerns\OwnedThrough;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * What honest visitors do not do, written to the audit log as "suspicious.*" (docs/03 §9). `artisan security:report`
 * shows it. The log never holds what somebody typed, and no secret of a link: only the page, the address and the account.
 */
final class Suspicious
{
    public const PREFIX = 'suspicious.';

    /** Kept this long: the addresses in it are personal data. */
    public const DAYS = 90;

    /** @var array<string, string> */
    public const KINDS = [
        'sign_in' => 'Many wrong passwords from one address',
        'admin_area' => 'A store tried to open the back office',
        'other_store' => 'Tried to open something of another store',
        'changed_link' => 'A signed link was changed by hand',
        'stripe_signature' => 'A payment message that Stripe did not sign',
        'too_many_requests' => 'Too many requests',
        'form_token' => 'Many forms without the token of our site',
    ];

    /** The times a kind is written, per address and account in a day: an attack cannot fill the table. */
    private const WRITE_AT = [1, 10, 100, 1000, 10000];

    /** These happen to honest people now and then: only many of them count. */
    private const MANY = [
        'sign_in' => [10, 100, 1000, 10000],
        'form_token' => [20, 100, 1000, 10000],
    ];

    /** Never stops the request: a problem with the log is only reported. */
    public static function record(Request $request, string $kind): void
    {
        rescue(function () use ($request, $kind): void {
            $times = RateLimiter::increment('suspicious:'.$kind.':'.(int) $request->user()?->id.':'.$request->ip(), 86400);
            if (in_array($times, self::MANY[$kind] ?? self::WRITE_AT, true)) {
                Audit::log(self::PREFIX.$kind, null, ['times' => $times, 'page' => $request->method().' /'.ltrim((string) $request->route()?->uri(), '/')]);
            }
        });
    }

    /** Looks at every error page on its way out (bootstrap/app.php). */
    public static function notice(Throwable $e, Request $request): void
    {
        $kind = rescue(fn () => self::kindOf($e, $request));
        if ($kind !== null) {
            self::record($request, $kind);
        }
    }

    private static function kindOf(Throwable $e, Request $request): ?string
    {
        if ($e instanceof ThrottleRequestsException) {
            return 'too_many_requests';
        }
        // A link that is only too old is normal.
        if ($e instanceof InvalidSignatureException) {
            return URL::hasCorrectSignature($request) ? null : 'changed_link';
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 0;
        $user = $request->user();
        $buyer = $user instanceof User && ! $user->isStaff();

        return match (true) {
            $status === 419 => 'form_token',
            $status === 403 && $request->is('stripe/*') => 'stripe_signature',
            $status === 403 && $buyer && $request->is('api/admin', 'api/admin/*', 'admin/*') => 'admin_area',
            $status === 403 && $buyer && $e->getPrevious() instanceof AuthorizationException => 'other_store',
            $status === 404 && $buyer && $e->getPrevious() instanceof ModelNotFoundException && self::belongsToAnother($e->getPrevious()) => 'other_store',
            default => null,
        };
    }

    /**
     * The row in the address exists, only not for this store: a number that somebody tried, and no typing mistake.
     *
     * @param  ModelNotFoundException<Model>  $e
     */
    private static function belongsToAnother(ModelNotFoundException $e): bool
    {
        $model = $e->getModel();
        $id = $e->getIds()[0] ?? null;
        if ($id === null || ! array_intersect([OwnedByCompany::class, OwnedThrough::class], class_uses_recursive($model))) {
            return false;
        }

        return $model::query()->withoutGlobalScopes()->where((new $model)->getRouteKeyName(), $id)->exists();
    }
}

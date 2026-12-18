<?php

namespace App\Http\Controllers;

use App\Http\Middleware\AttachToast;
use App\Models\User;
use App\Support\SessionPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Every controller answers the React app (frontend/) with JSON.
 *
 * - page():  the data of one screen (what used to be the Inertia page props).
 * - done():  a change succeeded; the screen reloads its data (what back() used to do).
 * - goTo():  a change succeeded and the app should open another screen.
 * - toast(): a message the app shows as a toast (added to the JSON by AttachToast).
 */
abstract class Controller
{
    protected function toast(string $message, string $type = 'success'): void
    {
        AttachToast::put($message, $type);
    }

    /** @param  array<string, mixed>  $props */
    protected function page(array $props = []): JsonResponse
    {
        return response()->json($props);
    }

    /** @param  array<string, mixed>  $data */
    protected function done(array $data = []): JsonResponse
    {
        return response()->json(['ok' => true, ...$data]);
    }

    /**
     * A cart change succeeded: also send the cart badge and the per-product
     * quantities so the header and product cards update without another request.
     *
     * @param  array<string, mixed>  $data
     */
    protected function cartDone(array $data = []): JsonResponse
    {
        /** @var User|null $user */
        $user = request()->user();

        return $this->done([...app(SessionPayload::class)->cart($user), ...$data]);
    }

    /** @param  array<string, mixed>  $data */
    protected function goTo(string $path, array $data = []): JsonResponse
    {
        return response()->json(['ok' => true, 'redirect' => $path, ...$data]);
    }

    /** A text value of the query string. Anything else (?q[]=a) counts as not given. */
    protected function queryText(Request $request, string $key, string $default = ''): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : $default;
    }

    /** @return list<string> The text values of a repeated filter (?color[]=Pink&color[]=Black). */
    protected function queryList(Request $request, string $key): array
    {
        return array_values(array_filter((array) $request->query($key, []), is_string(...)));
    }

    protected function priced(Request $request): bool
    {
        /** @var User|null $user */
        $user = $request->user();

        return (bool) $user?->canSeePrices();
    }
}

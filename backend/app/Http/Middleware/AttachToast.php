<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the toast a controller queued with Controller::toast() to the JSON
 * response as {"toast": {"type": "success", "message": "..."}}. The React app's
 * HTTP client shows it (frontend/src/lib/http.ts).
 */
class AttachToast
{
    private const KEY = '_toast';

    public static function put(string $message, string $type = 'success'): void
    {
        request()->attributes->set(self::KEY, ['type' => $type, 'message' => $message]);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $toast = $request->attributes->get(self::KEY);

        if ($toast && $response instanceof JsonResponse) {
            $data = $response->getData(true);
            if (is_array($data) && ! array_is_list($data) && ! isset($data['toast'])) {
                $response->setData([...$data, 'toast' => $toast]);
            }
        }

        return $response;
    }
}

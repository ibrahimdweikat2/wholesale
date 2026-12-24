<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers for every answer of the API host, most of all for the private files opened in a browser tab:
 * no guessing of file types, no framing by another site, no address passed on, and nothing of a signed-in
 * person is kept by the browser, where the next person at that computer could find it. The React app is served
 * by the web server, which sets its own headers (docs/03 §10.1).
 */
class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "frame-ancestors 'none'",
        'Referrer-Policy' => 'no-referrer',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        // The private files (certificates, photos of checks) cannot be put into a page of another site.
        'Cross-Origin-Resource-Policy' => 'same-site',
    ];

    /** Data is no page: if a browser ever shows it as one, nothing in it may run or load. PDFs and photos need the viewer of the browser. */
    private const DATA_POLICY = "default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }
        if ($response instanceof JsonResponse) {
            $response->headers->set('Content-Security-Policy', self::DATA_POLICY);
        }

        if (Auth::hasUser()) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}

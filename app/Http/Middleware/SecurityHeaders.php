<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Nilalagay ang security headers sa bawat response. */
class SecurityHeaders
{
    /** Dinadagdag ang headers pagkatapos gawin ang response. */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Hindi ginagalaw ang PDF sandbox/CSP ng ibang routes at ang same-origin printing.
        foreach ([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=()',
        ] as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        if (app()->environment('production') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}

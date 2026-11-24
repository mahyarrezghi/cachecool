<?php

namespace App\Http\Middleware;

use App\Models\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if (strtolower($request->getHost()) === strtolower(Site::appHost())) {
            $frameable = $request->routeIs('sites.preview', 'templates.preview', 'admin.emails.preview');

            $response->headers->set('X-Frame-Options', $frameable ? 'SAMEORIGIN' : 'DENY');
            $response->headers->set(
                'Content-Security-Policy',
                "frame-ancestors '".($frameable ? 'self' : 'none')."'; base-uri 'self'; object-src 'none'; form-action 'self'"
            );
        } else {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $response->headers->set(
                'Content-Security-Policy',
                "frame-ancestors 'self'; base-uri 'self'; object-src 'none'"
            );
        }

        return $response;
    }
}

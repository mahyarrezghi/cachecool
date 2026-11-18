<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTermsAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $version = trim((string) Settings::get('legal_terms_version'));

        if ($version === '' || ! $request->user()) {
            return $next($request);
        }

        if ($request->routeIs('terms.accept', 'terms.accept.store', 'logout', 'legal.*', 'verification.*')) {
            return $next($request);
        }

        $user = $request->user();

        if ($user->terms_accepted_at !== null && $user->terms_version === $version) {
            return $next($request);
        }

        return redirect()->guest(route('terms.accept'));
    }
}

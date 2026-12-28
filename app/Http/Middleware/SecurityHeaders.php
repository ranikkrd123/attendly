<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        // Pages and API replies are personal, so no browser or proxy may keep a copy.
        $headers->set('Cache-Control', 'no-store, private');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Only Attendly itself may ask for the location, for Punch In and Punch Out.
        $headers->set('Permissions-Policy', 'geolocation=(self), camera=(), microphone=()');

        return $response;
    }
}

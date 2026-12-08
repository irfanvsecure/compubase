<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One address per page: http:// and www. move to https://compubasetraining.ae for good,
 * and over HTTPS browsers are told to always use HTTPS (HSTS).
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $live = str_ends_with($host, 'compubasetraining.ae');
        $www = str_starts_with($host, 'www.');
        // On the live domain plain HTTP moves to HTTPS too (local XAMPP stays on HTTP).
        $toHttps = $live && ! $request->isSecure();
        if (($www || $toHttps) && in_array($request->method(), ['GET', 'HEAD'], true)) {
            $scheme = $live ? 'https' : $request->getScheme();
            $url = $scheme.'://'.($www ? substr($host, 4) : $host).$request->getRequestUri();
            $response = redirect()->away($url, 301);
        } else {
            $response = $next($request);
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}

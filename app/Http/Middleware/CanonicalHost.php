<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One address per page: www.compubasetraining.ae moves to compubasetraining.ae for good,
 * and over HTTPS browsers are told to always use HTTPS (HSTS).
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        if (str_starts_with($host, 'www.') && in_array($request->method(), ['GET', 'HEAD'], true)) {
            $url = $request->getScheme().'://'.substr($host, 4).$request->getRequestUri();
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

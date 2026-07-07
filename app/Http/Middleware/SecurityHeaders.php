<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (config('security.headers', []) as $header => $value) {
            if (is_string($value) && $value !== '') {
                $response->headers->set($header, $value);
            }
        }

        if ($request->isSecure() && config('security.hsts.enabled', true)) {
            $response->headers->set(
                'Strict-Transport-Security',
                sprintf(
                    'max-age=%d%s%s',
                    (int) config('security.hsts.max_age', 31536000),
                    config('security.hsts.include_subdomains', true) ? '; includeSubDomains' : '',
                    config('security.hsts.preload', false) ? '; preload' : ''
                )
            );
        }

        $response->headers->remove('X-Powered-By');

        return $response;
    }
}

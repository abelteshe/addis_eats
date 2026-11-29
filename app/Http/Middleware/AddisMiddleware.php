<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AddisMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);

        $request->headers->set(
            'X-Request-Id',
            (string) \Illuminate\Support\Str::uuid()
        );

        $response = $next($request);

        $ms = (microtime(true) - $start) * 1000;

        $response->headers->set(
            'X-Response-Time',
            round($ms) . 'ms'
        );

        return $response;
    }
}

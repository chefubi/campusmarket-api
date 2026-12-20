<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Refuses a request that announces a body bigger than 3 MB (a 2 MB picture + form fields fit).
// The web server / php.ini (post_max_size) is the second wall; this one gives a clear JSON answer.
class LimitRequestSize
{
    public const MAX_BYTES = 3 * 1024 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        if ((int) $request->headers->get('Content-Length', 0) > self::MAX_BYTES) {
            return response()->json(['message' => 'The request is too large.'], 413);
        }

        return $next($request);
    }
}

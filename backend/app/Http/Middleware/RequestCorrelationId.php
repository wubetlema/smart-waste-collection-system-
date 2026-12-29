<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RequestCorrelationId
{
    public function handle(Request $request, Closure $next): Response
    {
        $providedId = $request->header('X-Request-ID');
        $requestId = is_string($providedId) && Str::isUuid($providedId)
            ? $providedId
            : (string) Str::uuid();

        $request->attributes->set('request_id', $requestId);

        // Reset scoped log context so a long-lived worker cannot reuse another
        // request's identifiers.
        Context::flush();
        Context::add('request_id', $requestId);

        $response = $next($request);
        $response->headers->set('X-Request-ID', $requestId);

        return $response;
    }
}

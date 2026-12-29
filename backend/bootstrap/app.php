<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\RequestCorrelationId;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust only explicitly configured reverse proxies so forwarded IP headers
        // cannot be forged by direct clients and login throttling sees real IPs.
        // This callback runs while the console/HTTP kernel is being resolved,
        // before Laravel registers the config repository. Read the host-provided
        // value here instead of calling config() this early in bootstrap.
        $trustedProxyValue = (string) env('TRUSTED_PROXIES', '');
        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', $trustedProxyValue)
        )));
        if ($trustedProxies !== []) {
            $middleware->trustProxies(
                at: $trustedProxies,
                headers: Request::HEADER_X_FORWARDED_FOR
                    | Request::HEADER_X_FORWARDED_HOST
                    | Request::HEADER_X_FORWARDED_PORT
                    | Request::HEADER_X_FORWARDED_PROTO,
            );
        }

        // Security headers on every response
        $middleware->append(SecurityHeaders::class);
        $middleware->append(RequestCorrelationId::class);

        // Register 'role' as a named middleware alias
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'active' => EnsureActiveUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $exception): void {
            $request = request();
            if ($request->is('api/*')) {
                Context::add([
                    'request_id' => $request->attributes->get('request_id'),
                    'user_id' => $request->user()?->id,
                    'http_method' => $request->method(),
                    'request_path' => $request->path(),
                    'exception_class' => $exception::class,
                ]);
            }
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if ($requestId = $request->attributes->get('request_id')) {
                $response->headers->set('X-Request-ID', $requestId);
            }

            return $response;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

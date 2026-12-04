<?php

use App\Http\Middleware\AssignRequestId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Both surfaces write ActivityLog rows; both need the same correlation id.
        $middleware->web(append: [AssignRequestId::class]);
        $middleware->api(append: [AssignRequestId::class]);

        // Trust the immediate reverse proxy so $request->ip() (and therefore the
        // IP address recorded on every ActivityLog row) resolves the real client
        // IP from X-Forwarded-For instead of the proxy's own address. REMOTE_ADDR
        // means "trust whoever we are directly connected to" (nginx), so this
        // keeps working when the nginx container is recreated with a new IP.
        // Older production .env files predate this setting. With no trusted
        // proxy, Laravel falls back to REMOTE_ADDR - the nginx container's
        // address - and every ActivityLog row records that instead of the user.
        $middleware->trustProxies(env('TRUSTED_PROXIES') ?: 'REMOTE_ADDR');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

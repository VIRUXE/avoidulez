<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['not-banned' => \App\Http\Middleware\EnsureNotBanned::class]);
        $middleware->redirectGuestsTo(fn () => route('sign-in'));
        // The scanner authenticates with X-Feed-Token and sends no cookies,
        // so a session-bound CSRF token is meaningless for this route.
        $middleware->validateCsrfTokens(except: ['api/feeds']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

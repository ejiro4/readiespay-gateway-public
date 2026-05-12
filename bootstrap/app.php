<?php

use App\Exceptions\Api\ApiException;
use App\Exceptions\Handler;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'public-api-key' => \App\Http\Middleware\AuthenticatePublicApiKey::class,
        ]);

        // API-only app: never redirect guests. Returning null forces
        // Authenticate to throw AuthenticationException, which our handler
        // renders as a 401 JSON envelope. Without this, browser-tab requests
        // (Accept: text/html) crash on route('login') which doesn't exist.
        $middleware->redirectGuestsTo(fn (Request $request) => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (ApiException $e, Request $request) => Handler::renderApiException($e, $request));
        $exceptions->render(fn (ValidationException $e, Request $request) => Handler::renderValidationException($e, $request));
        $exceptions->render(fn (AuthenticationException $e, Request $request) => Handler::renderAuthenticationException($e, $request));
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => Handler::renderThrottleException($e, $request));
    })->create();

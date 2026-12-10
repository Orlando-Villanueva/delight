<?php

use App\Exceptions\LocalizedWebExceptionRenderer;
use App\Http\Middleware\ApplyWebLocale;
use App\Http\Middleware\HandleReaderInertiaRequests;
use App\Http\Middleware\QueryLogger;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'abilities' => CheckAbilities::class,
        ]);

        // Browser JavaScript writes this timezone report without Laravel's cookie encryption.
        $middleware->encryptCookies(except: ['reading_timezone_report']);

        $middleware->validateCsrfTokens(except: [
            'marketing/unsubscribe/*/one-click',
        ]);

        $middleware->web(append: [
            SecurityHeadersMiddleware::class,
            ApplyWebLocale::class,
            HandleReaderInertiaRequests::class,
            QueryLogger::class,
        ]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, HandleReaderInertiaRequests::class);
        $middleware->prependToPriorityList(HandleReaderInertiaRequests::class, ApplyWebLocale::class);
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['expo_push_token', 'cf-turnstile-response']);
        $exceptions->render(app(LocalizedWebExceptionRenderer::class));
        Integration::handles($exceptions);
    })->create();

<?php

use App\Http\Controllers\Card2CryptoWebhookController;
use App\Http\Controllers\NowPaymentsWebhookController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureTermsAccepted;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\SecurityHeaders;
use App\Models\Site;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::post('/webhooks/nowpayments', NowPaymentsWebhookController::class)
                ->name('webhooks.nowpayments');
            Route::get('/webhooks/card2crypto', Card2CryptoWebhookController::class)
                ->name('webhooks.card2crypto');
            Route::domain(Site::appHost())->group(base_path('routes/cron.php'));
            Route::group([], base_path('routes/tenant.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: [
            '172.16.0.0/12',
            '10.0.0.0/8',
            '192.168.0.0/16',
        ]);

        $middleware->alias([
            'admin' => EnsureAdmin::class,
        ]);

        $middleware->web(append: [
            ForceHttps::class,
            AuthenticateSession::class,
            EnsureAccountIsActive::class,
            EnsureTermsAccepted::class,
            SecurityHeaders::class,
        ]);

        // Public tenant pages are cacheable and never need the visitor's
        // session, so the tenant group leaves session and CSRF middleware out.
        // The contact form keeps the full web stack in routes/tenant.php.
        $middleware->group('tenant', [
            SubstituteBindings::class,
            ForceHttps::class,
            SecurityHeaders::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            '_cc/forms',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && $request->is('logout')) {
                return redirect()->route('login')->with('status', 'Your session expired. Please sign in again.');
            }
        });
    })->create();

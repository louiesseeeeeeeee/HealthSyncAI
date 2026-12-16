<?php

use App\Http\Middleware\EnforceAuthenticatedInactivity;
use App\Http\Middleware\EnsureUserRole;
use App\Http\Middleware\TrackUserActivity;
use App\Listeners\SendCriticalSystemErrorAlerts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', '')),
        )));

        if ($trustedProxies !== []) {
            $middleware->trustProxies(at: $trustedProxies);
        }

        $middleware->web(append: [
            EnforceAuthenticatedInactivity::class,
            TrackUserActivity::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($request->query("diag") === "1") {
                return response("DIAG: " . get_class($exception) . " | " . $exception->getMessage() . " in " . $exception->getFile() . ":" . $exception->getLine(), 500, ["Content-Type" => "text/plain"]);
            }
            if (! $request->routeIs('verification.verify')) {
                return null;
            }

            if (! $exception instanceof AuthorizationException
                && ! $exception instanceof InvalidSignatureException) {
                return null;
            }

            $message = 'This verification link is invalid, expired, or belongs to another account. Request a new verification email.';

            if ($request->user()?->isSuperAdmin()) {
                return redirect()
                    ->route('super-admin.dashboard')
                    ->with(
                        'status',
                        'This verification link is invalid or expired. Super Admin access does not require email verification; no account changes were made.',
                    );
            }

            if ($request->user() !== null) {
                return redirect()
                    ->route('verification.notice')
                    ->with('status', $message);
            }

            return redirect()
                ->guest(route('login'))
                ->with('status', 'Sign in to the account that requested verification, or request a new verification email.');
        });
        $exceptions->dontFlash([
            'symptom_main_complaint',
            'symptom_symptoms',
            'symptom_duration_days',
            'symptom_severity',
            'symptom_frequency',
            'symptom_other_concerns',
        ]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->report(fn (Throwable $exception) => app(SendCriticalSystemErrorAlerts::class)($exception));
    })->create();

<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\DetermineLanguageFromIp;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsEnabled;
use App\Http\Middleware\SetLanguage;
use App\Providers\RouteServiceProvider;
use App\View\Components\Notification;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\UnauthorizedException;
use Laravel\Passport\Http\Middleware\CheckForAnyScope;
use Laravel\Passport\Http\Middleware\CheckScopes;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: [
                '127.0.0.1',
                '172.18.0.0/16',
                '192.168.0.0/16',
            ],
            headers: Request::HEADER_X_FORWARDED_FOR |
                Request::HEADER_X_FORWARDED_HOST |
                Request::HEADER_X_FORWARDED_PORT |
                Request::HEADER_X_FORWARDED_PROTO |
                Request::HEADER_X_FORWARDED_AWS_ELB,
        );

        $middleware->redirectUsersTo(RouteServiceProvider::HOME);

        $middleware->web(append: [
            DetermineLanguageFromIp::class,
            SetLanguage::class,
        ]);

        $middleware->throttleApi();

        $middleware->api(append: [
            SetLanguage::class,
        ]);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'auth' => Authenticate::class,
            'enabled' => EnsureUserIsEnabled::class,
            'scope' => CheckForAnyScope::class,
            'scopes' => CheckScopes::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (UnauthorizedException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'error' => $e->getMessage() ?: Lang::get('notifications.in-app.unauthorized.description'),
                ], Response::HTTP_UNAUTHORIZED);
            }

            Notification::push(
                Lang::get('notifications.in-app.unauthorized.title'),
                $e->getMessage() ?: Lang::get('notifications.in-app.unauthorized.description'),
                Notification::DANGER,
            );

            return redirect()->back();
        });
    })->create();

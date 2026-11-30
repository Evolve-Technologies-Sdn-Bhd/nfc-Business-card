<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust all proxies (aaPanel/Nginx terminates TLS)
        $middleware->trustProxies(at: '*');

        $middleware->use([
            \App\Http\Middleware\HandleCors::class,
        ]);

        $middleware->api(prepend: [
            \App\Http\Middleware\RememberMe::class,
            // Blocks non-admins while maintenance mode is on (manual or scheduled).
            // Runs before route-model binding so blocked requests never hit the DB.
            \App\Http\Middleware\CheckMaintenanceMode::class,
        ]);

        $middleware->api(append: [
            \App\Http\Middleware\LogActivity::class,
        ]);

        // Register admin middleware alias
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'business.manager' => \App\Http\Middleware\EnsureBusinessManager::class,
        ]);

        // Handle unauthenticated API requests
        $middleware->redirectGuestsTo(function () {
            if (request()->expectsJson() || request()->is('api/*')) {
                abort(401, 'Unauthenticated');
            }
            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

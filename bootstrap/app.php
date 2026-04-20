<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\EnsureApplicationInstalled::class,
        ]);
        $middleware->alias([
            'install.guest' => \App\Http\Middleware\RedirectIfApplicationInstalled::class,
            'admin.ip' => \App\Http\Middleware\EnforceAdminIpAllowlist::class,
            'feed.ip' => \App\Http\Middleware\EnforceFeedIpAllowlist::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

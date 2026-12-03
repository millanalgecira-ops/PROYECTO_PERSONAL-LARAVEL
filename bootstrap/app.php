<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureRoleMatches;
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
        $middleware->alias([
            'role' => EnsureRoleMatches::class,
            'api.auth' => AuthenticateApiToken::class,
        ]);

        // Un unico formulario de login sirve tanto al guard "web" (staff:
        // administrador/cocina) como al guard "cliente" (publico), igual
        // que en el proyecto original: el controlador prueba ambas tablas.
        $middleware->redirectGuestsTo(fn (Request $request) => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

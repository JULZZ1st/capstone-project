<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(
            prepend: [\App\Http\Middleware\CanonicalizeLocalHost::class],
            append: [\App\Http\Middleware\EnsureAccountIsActive::class],
        );

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'password.change' => \App\Http\Middleware\EnsurePasswordChanged::class,
            'workspace' => \App\Http\Middleware\ResolveActiveWorkspace::class,
            'workspace.required' => \App\Http\Middleware\RequireActiveWorkspace::class,
            'workspace.models' => \App\Http\Middleware\EnsureWorkspaceRouteModels::class,
            'audit.mutations' => \App\Http\Middleware\AuditMutatingRequest::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (TokenMismatchException $exception, Request $request) {
            if ($request->isMethod('POST') && $request->is('login')) {
                return redirect()->route('login')->with(
                    'login_expired',
                    'Your sign-in page expired. Please enter your credentials again.'
                );
            }

            return null;
        });
    })->create();

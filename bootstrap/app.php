<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();     // cookie login for the React app

        // Chapter 6: security headers on every response
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Chapter 7: names used in routes/api.php
        $middleware->alias([
            'abilities'    => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability'      => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            'session.only' => \App\Http\Middleware\SessionOnly::class,
        ]);
        $middleware->append(\App\Http\Middleware\LimitRequestSize::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        // 1. API and fetch/axios calls always get JSON, never an HTML error page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        // 2. Our own safe log line (replaces the default one, which can contain SQL values).
        //    No request body, no cookies, no passwords, no phone numbers.
        $exceptions->report(function (Throwable $e) {
            $id = (string) Str::uuid();
            request()->attributes->set('error_id', $id);

            Log::error('Unhandled exception', [
                'error_id' => $id,
                'class'    => get_class($e),
                'message'  => $e instanceof QueryException ? 'database error' : Str::limit($e->getMessage(), 200),
                'file'     => basename($e->getFile()),
                'line'     => $e->getLine(),
                'method'   => request()->method(),
                'path'     => request()->path(),
                'user_id'  => request()->user()?->id,
            ]);
        })->stop();

        // 3. What the visitor sees for an UNEXPECTED error: a generic message and a reference number.
        //    Expected errors (422 validation, 401, 403, 404...) keep Laravel's normal answers.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }
            if ($e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || $e instanceof ModelNotFoundException
                || $e instanceof HttpExceptionInterface) {
                return null;
            }

            return response()->json([
                'message'  => 'Something went wrong on our side. Please try again later.',
                'error_id' => $request->attributes->get('error_id', (string) Str::uuid()),
            ], 500);
        });

    })->create();

<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\MemberAuthResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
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
        $middleware->prepend(MemberAuthResponse::class);
        $middleware->api(prepend: [AssignRequestId::class]);
        $middleware->validateCsrfTokens(except: ['admin/api/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'admin/api/*'),
        );
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*', 'admin/api/*') || config('app.debug')) {
                return null;
            }
            if ($exception instanceof AuthenticationException || $exception instanceof HttpExceptionInterface || $exception instanceof ValidationException) {
                return null;
            }
            report($exception);

            return response()->json(['message' => 'An unexpected error occurred.', 'requestId' => (string) $request->attributes->get('request_id')], 500);
        });
    })->create();

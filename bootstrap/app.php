<?php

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
        //
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->status;

            return response()->json([
                'code' => $status === 401
                    ? 'INVALID_CREDENTIALS'
                    : 'VALIDATION_ERROR',
                'error' => $status === 401
                    ? 'Las credenciales proporcionadas no son correctas.'
                    : 'Los datos proporcionados no son válidos.',
                'errors' => $e->errors(),
            ], $status);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'code' => 'UNAUTHENTICATED',
                'error' => 'Debes iniciar sesión.',
            ], 401);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();

            $code = match ($status) {
                401 => 'UNAUTHENTICATED',
                403 => 'FORBIDDEN',
                404 => 'NOT_FOUND',
                405 => 'METHOD_NOT_ALLOWED',
                409 => 'CONFLICT',
                422 => 'VALIDATION_ERROR',
                429 => 'TOO_MANY_REQUESTS',
                default => 'HTTP_ERROR',
            };

            $message = match ($status) {
                401 => 'Debes iniciar sesión.',
                403 => 'No tienes permiso para realizar esta operación.',
                404 => 'El recurso solicitado no existe.',
                405 => 'Método HTTP no permitido.',
                409 => 'La operación no puede realizarse.',
                422 => 'Los datos proporcionados no son válidos.',
                429 => 'Demasiadas solicitudes.',
                default => 'No se pudo realizar la solicitud.',
            };

            return response()->json([
                'code' => $code,
                'error' => $status === 409 && $e->getMessage()
                    ? $e->getMessage()
                    : $message,
            ], $status, $e->getHeaders());
        });
    })->create();

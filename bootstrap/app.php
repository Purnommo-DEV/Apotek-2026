<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureAccessibleBranchInput;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RequireApiAbility;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SessionTimeout;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Support\Api\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'api.json' => ForceJsonResponse::class,
            'api.token' => AuthenticateApiToken::class,
            'api.ability' => RequireApiAbility::class,
            'branch.access' => EnsureAccessibleBranchInput::class,
            'permission' => CheckPermission::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'session.timeout' => SessionTimeout::class,
            'user.active' => EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($exception instanceof DocumentPlatformException
                && $request->routeIs('document-platform.*')) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'reason_code' => $exception->reasonCode,
                    'details' => $exception->details,
                ], $exception->httpStatus());
            }

            if (! $request->is('api/*')) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                return ApiResponse::error('Validasi gagal.', Response::HTTP_UNPROCESSABLE_ENTITY, $exception->errors());
            }

            if ($exception instanceof AuthenticationException) {
                return ApiResponse::error('Autentikasi dibutuhkan.', Response::HTTP_UNAUTHORIZED);
            }

            if ($exception instanceof AuthorizationException) {
                return ApiResponse::error('Akses tidak diizinkan.', Response::HTTP_FORBIDDEN);
            }

            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : Response::HTTP_INTERNAL_SERVER_ERROR;

            $message = $status === Response::HTTP_INTERNAL_SERVER_ERROR
                ? 'Terjadi kesalahan pada server.'
                : ($exception->getMessage() ?: Response::$statusTexts[$status] ?? 'Terjadi kesalahan.');

            return ApiResponse::error($message, $status);
        });
    })->create();

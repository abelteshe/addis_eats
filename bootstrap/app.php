<?php

declare(strict_types=1);

use App\Exceptions\DomainConflictException;
use App\Http\Middleware\AddisMiddleware;
use App\Http\Middleware\EnsureGlobalTeamContext;
use App\Http\Middleware\ResolveRestaurantContext;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException as SpatieUnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'addis' => AddisMiddleware::class,
            'global.team' => EnsureGlobalTeamContext::class,
            'restaurant' => ResolveRestaurantContext::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->api(append: [
            EnsureGlobalTeamContext::class,
            AddisMiddleware::class,
        ]);

        // ResolveRestaurantContext must run after SubstituteBindings (so {restaurant} is a Model)
        // and before Authorize or Spatie permission/role middleware.
        $middleware->prependToPriorityList(
            Authorize::class,
            ResolveRestaurantContext::class,
        );
        $middleware->appendToPriorityList(
            ResolveRestaurantContext::class,
            PermissionMiddleware::class,
        );
        $middleware->appendToPriorityList(
            ResolveRestaurantContext::class,
            RoleMiddleware::class,
        );
        $middleware->appendToPriorityList(
            ResolveRestaurantContext::class,
            RoleOrPermissionMiddleware::class,
        );

        // ResolveRestaurantContext must run after SubstituteBindings (so {restaurant} is a Model)
        // and before Authorize or Spatie permission/role middleware.
        $middleware->prependToPriorityList(
            \Illuminate\Auth\Middleware\Authorize::class,
            ResolveRestaurantContext::class,
        );
        $middleware->appendToPriorityList(
            ResolveRestaurantContext::class,
            PermissionMiddleware::class,
        );
        $middleware->appendToPriorityList(
            ResolveRestaurantContext::class,
            RoleMiddleware::class,
        );
        $middleware->appendToPriorityList(
            ResolveRestaurantContext::class,
            RoleOrPermissionMiddleware::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error(
                'validation_failed',
                'The given data was invalid.',
                422,
                $e->errors(),
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error(
                'unauthenticated',
                'Authentication is required.',
                401,
            );
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException|SpatieUnauthorizedException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error(
                'forbidden',
                $e->getMessage() ?: 'This action is unauthorized.',
                403,
            );
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error(
                'not_found',
                'The requested resource does not exist.',
                404,
            );
        });

        $exceptions->render(function (DomainConflictException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error(
                $e->errorCode,
                $e->getMessage(),
                409,
                $e->meta,
            );
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            return ApiResponse::error(
                'rate_limited',
                'Too many requests. Please slow down.',
                429,
            );
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            $status = $e->getStatusCode();

            return ApiResponse::error(
                match ($status) {
                    401 => 'unauthenticated',
                    403 => 'forbidden',
                    404 => 'not_found',
                    409 => 'conflict',
                    default => 'http_error',
                },
                $e->getMessage() ?: 'HTTP request failed.',
                $status,
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            $ref = Str::random(8);
            Log::error($e->getMessage(), ['ref' => $ref, 'exception' => $e]);

            return ApiResponse::error(
                'server_error',
                'Something went wrong.',
                500,
                ['ref' => $ref],
            );
        });
    })
    ->create();

<?php

use App\Http\Middleware\AddisMiddleware;
use App\Http\Responses\ApiResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'addis' => AddisMiddleware::class,
        ]);

        // $middleware->api(append: [
        //     AddisMiddleware::class,
        // ]);
        // $middleware->append(AddisMiddleware::class);
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'addis'              => \App\Http\Middleware\AddisMiddleware::class,
            'restaurant' => \App\Http\Middleware\ResolveRestaurantContext::class,
            'role'               => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission'         => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (ValidationException $e, $request) {
            return ApiResponse::error(
                'validation_failed',
                'The given data was invalid.',
                422,
                $e->errors()
            );
        });

        $exceptions->render(function (ModelNotFoundException $e, $request) {
            return ApiResponse::error(
                'not_found',
                'The requested resource does not exist.',
                404
            );
        });

        // $exceptions->render(function (OutsideZoneException $e, $request) {
        //     return ApiResponse::error(
        //         'outside_delivery_zone',
        //         $e->getMessage(),
        //         422,
        //         ['area' => $e->area]
        //     );
        // });

        $exceptions->render(function (Throwable $e, $request) {
            $ref = \Str::random(8);
            \Log::error($e->getMessage(), ['ref' => $ref, 'exception' => $e]);

            return ApiResponse::error(
                'server_error',
                'Something went wrong.',
                500,
                ['ref' => $ref]
            );
        });
    })
    ->create();

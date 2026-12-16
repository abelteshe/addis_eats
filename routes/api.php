<?php

use App\Http\Controllers\Api\JwtAuthController;
use App\Http\Controllers\Api\V1\DishController;
use App\Http\Controllers\Api\V1\OrderStatusController;
use App\Http\Controllers\Api\V1\AreasController;
use App\Http\Middleware\AddisMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


Route::prefix('v1')->name('v1.')->group(function () {

    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum');


    Route::apiResource('dishes', DishController::class);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/dishes', [DishController::class, 'index'])->name('dishes.index');
        Route::post('/dishes', [DishController::class, 'store'])->middleware('can:restaurant.update');

        // A required parameter, constrained to digits
        Route::get('/dishes/{id}/detail/{num}', [DishController::class, 'show'])
            ->whereNumber('id')
            ->name('dishes.show');
    });
    // An optional parameter needs a default in the signature
    Route::get('/menu/{area?}', function (?string $area = 'Bole') {
        return ['area' => $area];
    });

    Route::get('orders/{order}/status', OrderStatusController::class);   // no method name



    // Route::post('/register', [JwtAuthController::class, 'register']);
    // Route::post('/login', [JwtAuthController::class, 'login']);
    // Route::get('/me', [JwtAuthController::class, 'me']);
    // Route::post('/logout', [JwtAuthController::class, 'logout']);
    // Route::post('/refresh', [JwtAuthController::class, 'refresh']);
});


Route::get('/home', function () {
    return view('page.home');
});

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'addis-eats-api',
        'time' => now()->toIso8601String(),
    ]);
});

Route::get('/areas', AreasController::class)
    ->middleware(['addis', 'throttle:30,1']);

Route::get('/text', [AreasController::class, 'text']);

<?php

use App\Http\Controllers\AreasController;
use App\Http\Controllers\DishController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


Route::prefix('v1')->group(function () {

    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum');


    Route::apiResource('dishes', DishController::class);

    // Route::middleware('auth:sanctum')->group(function () {
    //     Route::get('/dishes', [DishController::class, 'index'])->name('dishes.index');
    //     Route::post('/dishes', [DishController::class, 'store']);

    //     // A required parameter, constrained to digits
    //     Route::get('/dishes/{id}/detail/{num}', [DishController::class, 'show'])
    //         ->whereNumber('id')
    //         ->name('dishes.show');
    // });
    // An optional parameter needs a default in the signature
    Route::get('/menu/{area?}', function (?string $area = 'Bole') {
        return ['area' => $area];
    });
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

Route::get('/areas', [AreasController::class, 'index']);
Route::get('/text', [AreasController::class, 'text']);

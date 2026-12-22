<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AreasController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DishController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderStatusController;
use App\Http\Controllers\Api\V1\RestaurantController;
use App\Http\Controllers\Api\V1\RestaurantDishController;
use App\Http\Controllers\Api\V1\RestaurantMembershipController;
use App\Http\Controllers\Api\V1\RestaurantOrderController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function (): void {

    Route::get('send-email', [DishController::class, 'sendMail']);
    Route::get('send-notification', [DishController::class, 'sendNotification']);
    // Public auth endpoints
    Route::post('/auth/register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');

    // Public catalog read endpoints
    Route::get('/restaurants', [RestaurantController::class, 'index'])->name('restaurants.index');
    Route::get('/restaurants/{restaurant}', [RestaurantController::class, 'show'])
        ->whereNumber('restaurant')
        ->name('restaurants.show');
    Route::get('/restaurants/{restaurant}/dishes', [DishController::class, 'index'])
        ->whereNumber('restaurant')
        ->name('restaurants.dishes.index');

    Route::get('/dishes', [DishController::class, 'index'])->name('dishes.index');
    Route::get('/dishes/{dish}', [DishController::class, 'show'])
        ->whereNumber('dish')
        ->name('dishes.show');

    Route::post('/dish-images', [DishController::class, 'image']);
    Route::get('/dish-image-download', [DishController::class, 'check_image']);

    Route::middleware('auth:sanctum')->group(function (): void {
        // Session / token identity & effective RBAC inspection
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/me', [AuthController::class, 'me'])->name('auth.me');
        Route::get('/me/authorization', [AuthController::class, 'authorization'])->name('auth.authorization');
        Route::get('/me/notification-preferences', [NotificationPreferenceController::class, 'show'])->name('me.notification-preferences.show');
        Route::patch('/me/notification-preferences', [NotificationPreferenceController::class, 'update'])->name('me.notification-preferences.update');
        Route::get('/me/notification-preferences', [NotificationPreferenceController::class, 'show'])->name('me.notification-preferences.show');
        Route::patch('/me/notification-preferences', [NotificationPreferenceController::class, 'update'])->name('me.notification-preferences.update');
        Route::get('/user', fn(Request $request) => $request->user())->name('user');

        // User-scoped in-app notifications
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

        // User management CRUD + global role assignment
        Route::apiResource('users', UserController::class)->whereNumber('user');
        Route::put('/users/{user}/roles', [UserController::class, 'assignRole'])
            ->whereNumber('user')
            ->middleware('permission:users.assign_roles')
            ->name('users.roles.assign');

        // Restaurant creation (platform admins or restaurant onboarding)
        Route::post('/restaurants', [RestaurantController::class, 'store'])
            ->middleware('permission:restaurants.create')
            ->name('restaurants.store');

        // Top-level Dish mutations (authorized via DishPolicy against dish->restaurant_id)
        Route::post('/dishes', [DishController::class, 'store'])->name('dishes.store');
        Route::match(['put', 'patch'], '/dishes/{dish}', [DishController::class, 'update'])
            ->whereNumber('dish')
            ->name('dishes.update');
        Route::delete('/dishes/{dish}', [DishController::class, 'destroy'])
            ->whereNumber('dish')
            ->name('dishes.destroy');

        // Top-level Customer / Admin Order CRUD + status transitions
        Route::apiResource('orders', OrderController::class)->whereNumber('order');
        Route::patch('/orders/{order}/status', OrderStatusController::class)
            ->whereNumber('order')
            ->name('orders.status');

        // Platform audit logs
        Route::get('/platform/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('permission:audit_logs.view')
            ->name('platform.audit-logs.index');

        // Restaurant-scoped CRUD protected by ResolveRestaurantContext ('restaurant') + Spatie permission middleware
        Route::prefix('restaurants/{restaurant}')
            ->name('restaurants.')
            ->whereNumber('restaurant')
            ->middleware('restaurant')
            ->scopeBindings()
            ->group(function (): void {
                Route::match(['put', 'patch'], '/', [RestaurantController::class, 'update'])
                    ->middleware('permission:restaurants.update')
                    ->name('update');
                Route::delete('/', [RestaurantController::class, 'destroy'])
                    ->middleware('permission:restaurants.archive')
                    ->name('destroy');

                Route::get('/members', [RestaurantMembershipController::class, 'index'])
                    ->middleware('permission:access.memberships.view|access.memberships.manage')
                    ->name('members.index');
                Route::post('/members', [RestaurantMembershipController::class, 'store'])
                    ->middleware('permission:access.memberships.manage')
                    ->name('members.store');
                Route::match(['put', 'patch'], '/members/{membership}', [RestaurantMembershipController::class, 'update'])
                    ->whereNumber('membership')
                    ->middleware('permission:access.memberships.manage')
                    ->name('members.update');
                Route::delete('/members/{membership}', [RestaurantMembershipController::class, 'destroy'])
                    ->whereNumber('membership')
                    ->middleware('permission:access.memberships.manage')
                    ->name('members.destroy');

                Route::post('/dishes', [RestaurantDishController::class, 'store'])
                    ->middleware('permission:dishes.create')
                    ->name('dishes.store');
                Route::match(['put', 'patch'], '/dishes/{dish}', [RestaurantDishController::class, 'update'])
                    ->whereNumber('dish')
                    ->middleware('permission:dishes.update')
                    ->name('dishes.update');
                Route::delete('/dishes/{dish}', [RestaurantDishController::class, 'destroy'])
                    ->whereNumber('dish')
                    ->middleware('permission:dishes.delete')
                    ->name('dishes.destroy');

                Route::get('/orders', [RestaurantOrderController::class, 'index'])
                    ->middleware('permission:orders.view')
                    ->name('orders.index');
                Route::get('/orders/{order}', [RestaurantOrderController::class, 'show'])
                    ->whereNumber('order')
                    ->middleware('permission:orders.view')
                    ->name('orders.show');
                Route::patch('/orders/{order}/status', [RestaurantOrderController::class, 'updateStatus'])
                    ->whereNumber('order')
                    ->middleware('permission:orders.update_status')
                    ->name('orders.status');
            });
    });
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

Route::get('/text', [AreasController::class, 'text'])->middleware('role:super_admin');

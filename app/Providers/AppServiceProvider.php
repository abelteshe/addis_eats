<?php

namespace App\Providers;

use App\Enum\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Enums\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // A rule about the user alone
        Gate::define('manage-menu', function (User $user) {
            return $user->role === Role::Manager;
        });

        // A rule about the user and a record
        Gate::define('cancel-order', function (User $user, Order $order) {
            return $user->id === $order->user_id
                && $order->status === OrderStatus::Placed;
        });
    }
}

interface RestaurantContext
{
    public function id(): ?int;

    public function set(?int $restaurantId): void;

    public function clear(): void;
}

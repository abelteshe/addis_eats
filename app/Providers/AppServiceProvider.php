<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\RestaurantContext;
use App\Models\AuditLog;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\DishPolicy;
use App\Policies\OrderPolicy;
use App\Policies\RestaurantPolicy;
use App\Policies\UserPolicy;
use App\Services\ScopedRestaurantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(RestaurantContext::class, ScopedRestaurantContext::class);
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Restaurant::class, RestaurantPolicy::class);
        Gate::policy(Dish::class, DishPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        // Only a global team-0 super_admin receives break-glass bypass.
        Gate::before(function (User $user): ?bool {
            return $user->isSuperAdmin() ? true : null;
        });
    }
}

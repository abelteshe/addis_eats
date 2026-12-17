<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Dish;
use App\Models\User;
use App\Policies\Concerns\ChecksScopedPermissions;

final class DishPolicy
{
    use ChecksScopedPermissions;

    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Dish $dish): bool
    {
        return true;
    }

    public function create(User $user, int $restaurantId): bool
    {
        return $this->hasRestaurantPermission($user, $restaurantId, 'dishes.create');
    }

    public function update(User $user, Dish $dish): bool
    {
        if ($dish->restaurant_id === null) {
            return $user->isPlatformAdmin();
        }

        return $this->hasRestaurantPermission($user, (int) $dish->restaurant_id, 'dishes.update');
    }

    public function delete(User $user, Dish $dish): bool
    {
        if ($dish->restaurant_id === null) {
            return $user->isPlatformAdmin();
        }

        return $this->hasRestaurantPermission($user, (int) $dish->restaurant_id, 'dishes.delete');
    }
}

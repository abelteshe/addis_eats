<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Restaurant;
use App\Models\User;
use App\Policies\Concerns\ChecksScopedPermissions;

final class RestaurantPolicy
{
    use ChecksScopedPermissions;

    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Restaurant $restaurant): bool
    {
        if ($restaurant->is_active) {
            return true;
        }

        return $user !== null && (
            $user->isPlatformAdmin()
            || $this->hasRestaurantPermission($user, $restaurant->id, 'restaurants.view')
        );
    }

    public function create(User $user): bool
    {
        return $this->hasGlobalPermission($user, 'restaurants.create');
    }

    public function update(User $user, Restaurant $restaurant): bool
    {
        return $this->hasRestaurantPermission($user, $restaurant->id, 'restaurants.update');
    }

    public function delete(User $user, Restaurant $restaurant): bool
    {
        return $this->hasRestaurantPermission($user, $restaurant->id, 'restaurants.archive');
    }

    public function manageMemberships(User $user, Restaurant $restaurant): bool
    {
        return $this->hasRestaurantPermission($user, $restaurant->id, 'access.memberships.manage');
    }
}

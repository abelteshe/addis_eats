<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Models\User;

trait ChecksScopedPermissions
{
    protected function hasGlobalPermission(User $user, string $permission): bool
    {
        return $this->checkPermissionInTeam($user, 0, $permission);
    }

    protected function hasRestaurantPermission(User $user, int $restaurantId, string $permission): bool
    {
        if ($user->isPlatformAdmin()) {
            return $this->hasGlobalPermission($user, $permission);
        }

        $hasMembership = $user->restaurantMemberships()
            ->where('restaurant_id', $restaurantId)
            ->active()
            ->exists();

        if (! $hasMembership) {
            return false;
        }

        return $this->checkPermissionInTeam($user, $restaurantId, $permission);
    }

    private function checkPermissionInTeam(User $user, int $teamId, string $permission): bool
    {
        $previousTeamId = getPermissionsTeamId();

        try {
            setPermissionsTeamId($teamId);
            $user->unsetRelation('roles')->unsetRelation('permissions');

            return $user->can($permission);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}

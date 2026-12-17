<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksScopedPermissions;

final class UserPolicy
{
    use ChecksScopedPermissions;

    public function viewAny(User $actor): bool
    {
        return $this->hasGlobalPermission($actor, 'users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->id === $target->id || $this->hasGlobalPermission($actor, 'users.view');
    }

    public function create(User $actor): bool
    {
        return $this->hasGlobalPermission($actor, 'users.create');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->id === $target->id || $this->hasGlobalPermission($actor, 'users.update');
    }

    public function delete(User $actor, User $target): bool
    {
        if ($actor->id === $target->id || $target->isSuperAdmin()) {
            return false;
        }

        return $this->hasGlobalPermission($actor, 'users.deactivate');
    }

    public function assignRole(User $actor): bool
    {
        return $this->hasGlobalPermission($actor, 'users.assign_roles');
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksScopedPermissions;

final class AuditLogPolicy
{
    use ChecksScopedPermissions;

    public function viewAny(User $user): bool
    {
        return $this->hasGlobalPermission($user, 'audit_logs.view');
    }
}

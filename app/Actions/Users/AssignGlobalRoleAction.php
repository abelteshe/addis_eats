<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Exceptions\DomainConflictException;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class AssignGlobalRoleAction
{
    public function execute(User $actor, User $target, string $roleName): User
    {
        if ($roleName === 'super_admin' && ! $actor->isSuperAdmin()) {
            throw new DomainConflictException('forbidden_role_escalation', 'Only a super admin may assign the super_admin role.');
        }

        return DB::transaction(function () use ($actor, $target, $roleName): User {
            $previousTeamId = getPermissionsTeamId();

            try {
                setPermissionsTeamId(0);
                $target->unsetRelation('roles')->unsetRelation('permissions');
                $before = $target->getRoleNames()->values()->all();
                $target->syncRoles([$roleName]);
                $after = $target->getRoleNames()->values()->all();
            } finally {
                setPermissionsTeamId($previousTeamId);
                $target->unsetRelation('roles')->unsetRelation('permissions');
            }

            AuditLogger::record($actor, 'users.role_assigned', $target, changes: [
                'before' => $before,
                'after' => $after,
            ]);

            return $target->load('roles');
        });
    }
}

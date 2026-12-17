<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class CreateUserAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data): User
    {
        return DB::transaction(function () use ($actor, $data): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $roleName = (string) ($data['role'] ?? 'customer');
            $previousTeamId = getPermissionsTeamId();

            try {
                setPermissionsTeamId(0);
                $user->assignRole($roleName);
            } finally {
                setPermissionsTeamId($previousTeamId);
            }

            AuditLogger::record($actor, 'users.created', $user, changes: ['role' => $roleName]);

            return $user->load('roles');
        });
    }
}

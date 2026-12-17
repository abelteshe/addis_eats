<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

final class AuthenticateUserAction
{
    /**
     * @return array<string, mixed>|null
     */
    public function execute(string $email, string $password, string $deviceName = 'api-client'): ?array
    {
        $user = User::query()->where('email', strtolower(trim($email)))->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            return null;
        }

        $token = $user->createToken($deviceName, ['*'], now()->addDays(7));

        $previousTeamId = getPermissionsTeamId();

        try {
            setPermissionsTeamId(0);
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $roles = $user->getRoleNames()->values()->all();
        } finally {
            setPermissionsTeamId($previousTeamId);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }

        return [
            'token_type' => 'Bearer',
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $roles,
            ],
        ];
    }
}

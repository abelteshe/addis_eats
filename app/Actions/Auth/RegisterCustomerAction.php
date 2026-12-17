<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RegisterCustomerAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function execute(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $previousTeamId = getPermissionsTeamId();

            try {
                setPermissionsTeamId(0);
                $user->assignRole('customer');
            } finally {
                setPermissionsTeamId($previousTeamId);
            }

            $token = $user->createToken('api-client', ['*'], now()->addDays(7));

            return [
                'token_type' => 'Bearer',
                'token' => $token->plainTextToken,
                'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => ['customer'],
                ],
            ];
        });
    }
}

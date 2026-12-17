<?php

declare(strict_types=1);

namespace App\Actions\Restaurants;

use App\Exceptions\DomainConflictException;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class ManageRestaurantMembershipAction
{
    public function addOrActivate(User $actor, Restaurant $restaurant, User $memberUser, string $roleName): RestaurantMembership
    {
        return DB::transaction(function () use ($actor, $restaurant, $memberUser, $roleName): RestaurantMembership {
            $membership = RestaurantMembership::query()->updateOrCreate(
                [
                    'restaurant_id' => $restaurant->id,
                    'user_id' => $memberUser->id,
                ],
                [
                    'status' => 'active',
                    'invited_by' => $actor->id,
                    'joined_at' => now(),
                    'revoked_at' => null,
                ]
            );

            $previousTeamId = getPermissionsTeamId();

            try {
                setPermissionsTeamId($restaurant->id);
                $memberUser->unsetRelation('roles')->unsetRelation('permissions');
                $memberUser->syncRoles([$roleName]);
            } finally {
                setPermissionsTeamId($previousTeamId);
                $memberUser->unsetRelation('roles')->unsetRelation('permissions');
            }

            AuditLogger::record($actor, 'memberships.granted', $membership, $restaurant->id, changes: [
                'user_id' => $memberUser->id,
                'role' => $roleName,
            ]);

            return $membership->load('user');
        });
    }

    /**
     * @param  array{status?: string, role?: string}  $data
     */
    public function updateMembership(User $actor, Restaurant $restaurant, RestaurantMembership $membership, array $data): RestaurantMembership
    {
        if ($membership->restaurant_id !== $restaurant->id) {
            throw new DomainConflictException('membership_mismatch', 'Membership does not belong to this restaurant.');
        }

        return DB::transaction(function () use ($actor, $restaurant, $membership, $data): RestaurantMembership {
            if (isset($data['status'])) {
                $membership->update([
                    'status' => $data['status'],
                    'revoked_at' => $data['status'] === 'revoked' ? now() : null,
                ]);
            }

            if (isset($data['role'])) {
                $memberUser = $membership->user;
                $previousTeamId = getPermissionsTeamId();

                try {
                    setPermissionsTeamId($restaurant->id);
                    $memberUser->unsetRelation('roles')->unsetRelation('permissions');
                    $memberUser->syncRoles([$data['role']]);
                } finally {
                    setPermissionsTeamId($previousTeamId);
                    $memberUser->unsetRelation('roles')->unsetRelation('permissions');
                }
            }

            AuditLogger::record($actor, 'memberships.updated', $membership, $restaurant->id, changes: $data);

            return $membership->fresh('user');
        });
    }

    public function revoke(User $actor, Restaurant $restaurant, RestaurantMembership $membership): void
    {
        if ($membership->restaurant_id !== $restaurant->id) {
            throw new DomainConflictException('membership_mismatch', 'Membership does not belong to this restaurant.');
        }

        if ($membership->user_id === $actor->id) {
            throw new DomainConflictException('cannot_revoke_self', 'You cannot revoke your own membership.');
        }

        DB::transaction(function () use ($actor, $restaurant, $membership): void {
            $membership->update([
                'status' => 'revoked',
                'revoked_at' => now(),
            ]);

            $memberUser = $membership->user;
            $previousTeamId = getPermissionsTeamId();

            try {
                setPermissionsTeamId($restaurant->id);
                $memberUser->unsetRelation('roles')->unsetRelation('permissions');
                $memberUser->syncRoles([]);
            } finally {
                setPermissionsTeamId($previousTeamId);
                $memberUser->unsetRelation('roles')->unsetRelation('permissions');
            }

            AuditLogger::record($actor, 'memberships.revoked', $membership, $restaurant->id);
        });
    }
}

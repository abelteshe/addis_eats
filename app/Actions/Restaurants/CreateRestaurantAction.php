<?php

declare(strict_types=1);

namespace App\Actions\Restaurants;

use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class CreateRestaurantAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $creator, array $data): Restaurant
    {
        return DB::transaction(function () use ($creator, $data): Restaurant {
            $restaurant = Restaurant::create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'area' => $data['area'],
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            RestaurantMembership::create([
                'restaurant_id' => $restaurant->id,
                'user_id' => $creator->id,
                'status' => 'active',
                'invited_by' => $creator->id,
                'joined_at' => now(),
            ]);

            $previousTeamId = getPermissionsTeamId();

            try {
                setPermissionsTeamId($restaurant->id);
                $creator->unsetRelation('roles')->unsetRelation('permissions');
                $creator->assignRole('restaurant_owner');
            } finally {
                setPermissionsTeamId($previousTeamId);
                $creator->unsetRelation('roles')->unsetRelation('permissions');
            }

            AuditLogger::record($creator, 'restaurants.created', $restaurant, $restaurant->id);

            return $restaurant->loadCount('dishes');
        });
    }
}

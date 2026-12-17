<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Dish;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RbacSeeder::class);

        setPermissionsTeamId(0);

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@addiseats.et'],
            ['name' => 'Platform Admin', 'password' => 'password123']
        );
        $admin->assignRole('platform_admin');

        $customer = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => 'password123']
        );
        $customer->assignRole('customer');

        $restaurant = Restaurant::factory()->create([
            'name' => 'Yod Abyssinia',
            'phone' => '+251911223344',
            'area' => 'Bole',
            'is_active' => true,
        ]);

        $owner = User::query()->firstOrCreate(
            ['email' => 'owner@addiseats.et'],
            ['name' => 'Yod Owner', 'password' => 'password123']
        );

        RestaurantMembership::query()->firstOrCreate(
            ['restaurant_id' => $restaurant->id, 'user_id' => $owner->id],
            ['status' => 'active', 'joined_at' => now()]
        );

        setPermissionsTeamId($restaurant->id);
        $owner->assignRole('restaurant_owner');
        setPermissionsTeamId(0);

        Dish::factory()->count(15)->create([
            'restaurant_id' => $restaurant->id,
            'restaurant' => $restaurant->name,
        ]);
    }
}

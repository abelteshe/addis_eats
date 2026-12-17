<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantMembership>
 */
class RestaurantMembershipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'user_id' => User::factory(),
            'status' => 'active',
            'invited_by' => null,
            'joined_at' => now(),
            'revoked_at' => null,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => 'suspended']);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => [
            'status' => 'revoked',
            'revoked_at' => now(),
        ]);
    }
}

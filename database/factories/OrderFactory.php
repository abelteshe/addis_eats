<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enum\OrderStatus;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'restaurant_id' => Restaurant::factory(),
            'status' => OrderStatus::Placed,
            'delivery_area' => fake()->randomElement(['Bole', 'Kazanchis', 'Piassa', 'CMC']),
            'total_amount' => fake()->numberBetween(15000, 80000),
            'notes' => null,
        ];
    }
}

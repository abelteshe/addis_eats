<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Restaurant>
 */
class RestaurantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Yod Abyssinia', 'Kategna', 'Sishu', 'Habesha 2000', 'Tomoca Kitchen']).' '.fake()->unique()->numberBetween(1, 9999),
            'phone' => '+2519'.fake()->numerify('########'),
            'area' => fake()->randomElement(['Bole', 'Kazanchis', 'Piassa', 'CMC', 'Sarbet']),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}

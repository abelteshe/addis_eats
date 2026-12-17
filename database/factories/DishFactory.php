<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Dish;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dish>
 */
class DishFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->numberBetween(12000, 60000);

        return [
            'restaurant_id' => Restaurant::factory(),
            'name' => fake()->randomElement([
                'Doro Wat',
                'Shiro',
                'Kitfo',
                'Tibs',
                'Firfir',
            ]),
            'restaurant' => fake()->randomElement([
                'Yod Abyssinia',
                'Kategna',
                'Sishu',
            ]),
            'price' => $price,
            'cost_price' => (int) ($price * 0.6),
            'is_fasting' => fake()->boolean(),
            'area' => fake()->randomElement([
                'Bole',
                'Bole bulbula',
                'CMC',
                'Bole Michael',
                'Bole Medhanialem',
                'Bole Alem Cinema',
            ]),
        ];
    }
}

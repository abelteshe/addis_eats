<?php

declare(strict_types=1);

namespace App\Actions\Dishes;

use App\Models\Dish;
use App\Models\Restaurant;
use Illuminate\Support\Facades\DB;

final class CreateDishAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Dish
    {
        return DB::transaction(function () use ($data): Dish {
            $restaurant = Restaurant::query()->findOrFail($data['restaurant_id']);

            $dish = Dish::create([
                'restaurant_id' => $restaurant->id,
                'restaurant' => $restaurant->name,
                'name' => $data['name'],
                'price' => (int) $data['price'],
                'cost_price' => isset($data['cost_price']) ? (int) $data['cost_price'] : null,
                'is_fasting' => (bool) ($data['is_fasting'] ?? false),
                'area' => $data['area'],
            ]);

            return $dish->load('restaurant:id,name,phone,area,is_active');
        });
    }
}

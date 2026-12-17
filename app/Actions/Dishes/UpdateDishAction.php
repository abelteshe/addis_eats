<?php

declare(strict_types=1);

namespace App\Actions\Dishes;

use App\Models\Dish;
use Illuminate\Support\Facades\DB;

final class UpdateDishAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Dish $dish, array $data): Dish
    {
        return DB::transaction(function () use ($dish, $data): Dish {
            $dish->update($data);

            return $dish->fresh('restaurant:id,name,phone,area,is_active');
        });
    }
}

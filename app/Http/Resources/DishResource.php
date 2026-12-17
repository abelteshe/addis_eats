<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Dish;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Dish
 */
class DishResource extends JsonResource
{
    public static $wrap = 'dish';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $restaurantName = $this->resource->relationLoaded('restaurant')
            ? ($this->resource->getRelation('restaurant')?->name ?? $this->resource->getAttribute('restaurant'))
            : $this->resource->getAttribute('restaurant');

        return [
            'dish_id' => $this->id,
            'restaurant_id' => $this->restaurant_id,
            'name' => $this->name,
            'restaurant' => $restaurantName,
            'price_etb' => number_format($this->price / 100, 2),
            'cost_price' => $this->when(
                $request->user()?->isStaff(),
                $this->cost_price,
            ),
            'price_santim' => $this->price,
            'fasting' => $this->is_fasting,
            'area' => $this->area,
        ];
    }
}

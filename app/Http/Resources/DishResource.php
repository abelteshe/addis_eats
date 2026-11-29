<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DishResource extends JsonResource
{
    public static $wrap = 'dish';
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'dish_id'          => $this->id,
            'name'        => $this->name,
            'restaurant'  => $this->restaurant,
            'price_etb'   => number_format($this->price / 100, 2),
            'cost_price' => $this->when(
                $request->user()?->isStaff(),
                $this->cost_price
            ),
            'price_santim' => $this->price,
            'fasting'     => $this->is_fasting,
            'area'        => $this->area
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderItem
 */
class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'dish_id' => $this->dish_id,
            'dish_name' => $this->whenLoaded('dish', fn () => $this->dish?->name),
            'quantity' => $this->quantity,
            'unit_price_santim' => $this->unit_price,
            'line_total_santim' => $this->line_total,
        ];
    }
}

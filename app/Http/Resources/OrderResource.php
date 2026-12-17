<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'restaurant_id' => $this->restaurant_id,
            'status' => $this->status?->value ?? $this->status,
            'status_label' => $this->status?->label(),
            'delivery_area' => $this->delivery_area,
            'total_amount_santim' => $this->total_amount,
            'total_amount_etb' => number_format($this->total_amount / 100, 2),
            'notes' => $this->notes,
            'restaurant' => RestaurantResource::make($this->whenLoaded('restaurant')),
            'customer' => UserResource::make($this->whenLoaded('user')),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

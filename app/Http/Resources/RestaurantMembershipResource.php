<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\RestaurantMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RestaurantMembership
 */
class RestaurantMembershipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurant_id' => $this->restaurant_id,
            'user_id' => $this->user_id,
            'status' => $this->status,
            'user' => UserResource::make($this->whenLoaded('user')),
            'joined_at' => $this->joined_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
        ];
    }
}

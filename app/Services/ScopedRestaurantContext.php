<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\RestaurantContext;

final class ScopedRestaurantContext implements RestaurantContext
{
    private ?int $restaurantId = null;

    public function id(): ?int
    {
        return $this->restaurantId;
    }

    public function set(?int $restaurantId): void
    {
        $this->restaurantId = $restaurantId;
    }

    public function clear(): void
    {
        $this->restaurantId = null;
    }
}

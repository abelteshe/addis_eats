<?php

declare(strict_types=1);

namespace App\Contracts;

interface RestaurantContext
{
    public function id(): ?int;

    public function set(?int $restaurantId): void;

    public function clear(): void;
}

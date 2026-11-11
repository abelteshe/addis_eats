<?php

namespace App\Domain;

class Order
{
    public const FREE_DELIVERY_FROM = 50000; // santim

    private array $lines = [];

    public function __construct(
        public readonly int $id,
        public readonly string $area,
    ) {}
    public function addLine(Dish $dish, int $qty): static
    {
        $this->lines[] = [$dish, $qty];
        return $this; // fluent — chain the calls
    }
    public function subtotal(): int
    {
        return array_sum(array_map(
            fn($l) => $l[0]->price * $l[1],
            $this->lines
        ));
    }
}

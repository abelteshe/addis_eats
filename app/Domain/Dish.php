<?php

namespace App\Domain;

class Dish
{
    private string $name;
    private int $price;
    private bool $isFasting;

    public function __construct(
        string $name,
        int $price,
        bool $isFasting
    ) {
        $this->name = $name;
        $this->price = $price;
        $this->isFasting = $isFasting;
    }

    public function name(): string
    {
        return $this->name;
    }
}

<?php

declare(strict_types=1);

function deliveryFee(
    string $area,
    int $km = 5,              // default — must come last
    ?string $promoCode = null // nullable: string or null
): int {
    $base = match ($area) {
        'Bole', 'Kazanchis' => 4500,
        'Piassa'            => 5500,
        default             => 7000,
    };

    return $promoCode === 'ADDIS10'
        ? (int) round($base * 0.9)
        : $base;
}

echo deliveryFee('Bole');                    // 4500
echo deliveryFee('Piassa', 8, 'ADDIS10');    // 4950

// Named arguments — order stops mattering
deliveryFee(area: 'Piassa', promoCode: 'ADDIS10'); //4950
deliveryFee(promoCode: 'ADDIS10', area: 'Bole'); //4500*.9

// Skip a middle default without passing a placeholder
deliveryFee('Bole', promoCode: 'ADDIS10'); //4500*.9

// Variadic — zero or more of one type
function subtotal(int ...$amounts): int
{
    return array_sum($amounts);
}

subtotal(42000, 18000, 8500);   // 68500
// subtotal(...$prices);           // spread an array in

// // Union type — accept an id in either form
function findOrder(int|string $id): int|string //: ?Order
{
    return (int) $id * 2;
}

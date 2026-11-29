<?php

// declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enum\OrderStatus;
use App\Http\Controllers\Controller;
use App\Traits\FormatsEtb;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Laravel\Mcp\Request as McpRequest;

class AreasController extends Controller
{
    use FormatsEtb;
    public function index(Request $request)
    {
        $price = 0.1 + 0.2;
        var_dump($price);          // float(0.30000000000000004)
        var_dump($price === 0.3);  // false

        // Two orders of ETB 120.10 do not add up to 240.20
        $a = 120.10;
        $b = 120.10;
        var_dump(($a + $b) === 240.20);   // true

        // Store santim as an integer instead
        $subtotal = 24550;                 // ETB 245.50
        $fee = 4500;                 // ETB  45.00
        $total = $subtotal + $fee;      // 29050 — exact

        echo 'ETB ' . number_format($total / 100, 2);
        // ETB 290.50

    }

    function formatEtb(int $santim): string
    {
        return number_format($santim / 100, 2) . ' ETB';
    } //santim=10 == 10.00 ETB


    public function text()
    {
        $menu = [
            ['name' => 'Doro Wat', 'price' => 42000, "is_fasting" => false],
            ['name' => 'Beyaynet', 'price' => 22000, "is_fasting" => true],
            ['name' => 'Shiro',    'price' => 18000, "is_fasting" => true],
            ['name' => 'Kitfo',    'price' => 30000, "is_fasting" => false],

        ];


        // Arrow function: one expression, auto-captures scope
        $name = array_map(fn($d) => $d['name'], $menu);
        // $prices = array_map(fn($d) => $d['price'], $menu);


        $min = $budget = 20000;
        $max  = 30000;
        $cheap   = array_filter($menu, fn($d) => $d['price'] >= $min && $d['price'] <= $max);
        // return $this->toEtb($min);
        $s = OrderStatus::from('placed');
        $s->value;    // placed
        $s->label();

        // $this->formatEtb(10);
        // Old way — the name in a string
        // return $labels = array_map(formatEtb(...), $prices);

        $prices = collect($menu)
            ->filter(fn($d) => $d['is_fasting'])
            ->pluck('price')
            ->sort()
            ->values();

        $total    = $prices->sum();
        $cheapest = $prices->first();

        $report = collect($menu)
            ->groupBy('restaurant')
            ->map(fn(Collection $dishes) => [
                'count'    => $dishes->count(),
                'cheapest' => $dishes->min('price'),
                'average'  => (int) round($dishes->avg('price')),
                'fasting'  => $dishes
                    ->where('is_fasting', true)
                    ->count(),
            ])
            ->sortByDesc('count');
    }

    public function __invoke()
    {
        return response()
            ->json('test', 200);
    }
}

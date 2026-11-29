<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collection as MenuCollection;  // alias
use App\Domain\Order;
use App\Http\Controllers\Controller;
use Illuminate\Support\Collection;
// use function App\Support\formatEtb;           // a function
// use const App\Support\FREE_FROM;              // a constant

class OrderController extends Controller
{
    public function show(int $id)
    {
        $rows = new Collection();      // Illuminate's
        // $menu = new MenuCollection();  // ours, aliased
        $now  = new \DateTimeImmutable();  // global class
    }
}

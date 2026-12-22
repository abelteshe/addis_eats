<?php

declare(strict_types=1);

use App\Mail\OrderConfirmation;
use App\Models\Order;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

if (app()->isLocal()) {
    Route::get('/preview/order-confirmed', function () {
        $order = Order::with(['items.dish', 'restaurant', 'user'])->first();

        return new OrderConfirmation($order);
    });
}

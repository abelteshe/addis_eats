<?php

declare(strict_types=1);

use App\Events\MessageSent;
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


Route::get('/send-message', function () {
    MessageSent::dispatch('Hello! This is my first real-time message.');

    return response()->json([
        'success' => true,
        'message' => 'Broadcast event dispatched.',
    ]);
});

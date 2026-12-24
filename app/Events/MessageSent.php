<?php

namespace App\Events;

use App\Models\Order;
use App\Notifications\OrderStatusChangedNotification;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $message
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('messages'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return [
            'message' => $this->message,
        ];
    }

    // public function updateStatus(Order $order, string $newStatus): Order
    // {
    //     $order->update([
    //         'status' => $newStatus,
    //     ]);

    //     OrderStatusChangedNotification::dispatch($order);

    //     return $order->fresh();
    // }
}

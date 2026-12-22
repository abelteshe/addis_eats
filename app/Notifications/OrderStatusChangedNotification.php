<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enum\OrderStatus;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderStatusChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 120];

    public function __construct(
        public readonly Order $order,
        public readonly OrderStatus $previousStatus,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (! method_exists($notifiable, 'wants') || $notifiable->wants('order_updates', 'mail')) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Order #{$this->order->id} is {$this->order->status->label()}")
            ->greeting('Selam!')
            ->line("Your order #{$this->order->id} status changed to {$this->order->status->label()}.")
            ->action('Track your order', $this->order->trackingUrl());
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'previous_status' => $this->previousStatus->value,
            'status' => $this->order->status->value,
            'status_label' => $this->order->status->label(),
        ];
    }

    public function failed(Throwable $exception): void
    {
        Log::error('OrderStatusChanged notification failed', [
            'order_id' => $this->order->id,
            'error' => $exception->getMessage(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderPlacedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 120];

    public function __construct(
        public readonly Order $order,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return ['mail'];
        }

        $channels = ['database'];

        if (! method_exists($notifiable, 'wants') || $notifiable->wants('order_updates', 'mail')) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Order #{$this->order->id} confirmed")
            ->greeting('Selam!')
            ->line('Your Addis Eats order has been placed.')
            ->line('Delivery area: '.$this->order->delivery_area)
            ->line('Total: '.$this->order->totalEtb())
            ->action('Track your order', $this->order->trackingUrl())
            ->line('Thank you for using Addis Eats!');
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'total_etb' => $this->order->totalEtb(),
            'delivery_area' => $this->order->delivery_area,
            'status' => $this->order->status?->value ?? (string) $this->order->status,
        ];
    }

    public function failed(Throwable $exception): void
    {
        Log::error('OrderPlaced notification failed', [
            'order_id' => $this->order->id,
            'error' => $exception->getMessage(),
        ]);
    }
}

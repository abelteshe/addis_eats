<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class OrderConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 5;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 120];

    public function __construct(
        public readonly ?Order $order = null,
    ) {
        $this->order?->loadMissing(['user:id,name,email', 'restaurant:id,name', 'items.dish:id,name,price']);
    }

    public function envelope(): Envelope
    {
        $subject = $this->order !== null
            ? "Order #{$this->order->id} confirmed — ".($this->order->restaurant?->name ?? 'Addis Eats')
            : 'Addis Eats Order Confirmation';

        return new Envelope(
            subject: $subject,
            replyTo: (string) config('mail.from.address', 'orders@addiseats.et'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.orders.confirmed',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $path = $this->order?->receipt_path;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            return [];
        }

        return [
            Attachment::fromStorageDisk('local', $path)
                ->as("receipt-{$this->order->id}.pdf")
                ->withMime('application/pdf'),
        ];
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Order confirmation mail failed', [
            'order_id' => $this->order?->id,
            'error' => $exception->getMessage(),
        ]);
    }
}

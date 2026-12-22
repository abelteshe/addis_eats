<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enum\OrderStatus;
use App\Exceptions\DomainConflictException;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderStatusChangedNotification;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class CancelOrderAction
{
    public function execute(User $actor, Order $order): void
    {
        [$cancelled, $previousStatus] = DB::transaction(function () use ($actor, $order): array {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(OrderStatus::Cancelled)) {
                throw new DomainConflictException(
                    'order_cannot_be_cancelled',
                    "Orders in {$locked->status->value} status cannot be cancelled.",
                );
            }

            $previousStatus = $locked->status;
            $locked->update(['status' => OrderStatus::Cancelled]);

            AuditLogger::record($actor, 'orders.cancelled', $locked, (int) $locked->restaurant_id);

            return [
                $locked->fresh(['restaurant:id,name,phone', 'user:id,name,email']),
                $previousStatus,
            ];
        });

        $cancelled->user?->notify((new OrderStatusChangedNotification($cancelled, $previousStatus))->afterCommit());
    }
}

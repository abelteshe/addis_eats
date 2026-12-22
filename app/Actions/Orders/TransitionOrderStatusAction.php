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

final class TransitionOrderStatusAction
{
    public function execute(User $actor, Order $order, OrderStatus $nextStatus): Order
    {
        [$updated, $previousStatus] = DB::transaction(function () use ($actor, $order, $nextStatus): array {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo($nextStatus)) {
                throw new DomainConflictException(
                    'invalid_status_transition',
                    "Cannot transition order from {$locked->status->value} to {$nextStatus->value}.",
                );
            }

            $previousStatus = $locked->status;
            $locked->update(['status' => $nextStatus]);

            AuditLogger::record($actor, 'orders.status_updated', $locked, (int) $locked->restaurant_id, changes: [
                'from' => $previousStatus->value,
                'to' => $nextStatus->value,
            ]);

            return [
                $locked->fresh(['restaurant:id,name,phone', 'user:id,name,email', 'items.dish:id,name,price']),
                $previousStatus,
            ];
        });

        $updated->user?->notify((new OrderStatusChangedNotification($updated, $previousStatus))->afterCommit());

        return $updated;
    }
}

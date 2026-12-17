<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enum\OrderStatus;
use App\Exceptions\DomainConflictException;
use App\Models\Order;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class TransitionOrderStatusAction
{
    public function execute(User $actor, Order $order, OrderStatus $nextStatus): Order
    {
        return DB::transaction(function () use ($actor, $order, $nextStatus): Order {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo($nextStatus)) {
                throw new DomainConflictException(
                    'invalid_status_transition',
                    "Cannot transition order from {$locked->status->value} to {$nextStatus->value}.",
                );
            }

            $previousStatus = $locked->status->value;
            $locked->update(['status' => $nextStatus]);

            AuditLogger::record($actor, 'orders.status_updated', $locked, (int) $locked->restaurant_id, changes: [
                'from' => $previousStatus,
                'to' => $nextStatus->value,
            ]);

            return $locked->fresh(['restaurant:id,name,phone', 'user:id,name,email', 'items.dish:id,name,price']);
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enum\OrderStatus;
use App\Exceptions\DomainConflictException;
use App\Models\Order;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class CancelOrderAction
{
    public function execute(User $actor, Order $order): void
    {
        DB::transaction(function () use ($actor, $order): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(OrderStatus::Cancelled)) {
                throw new DomainConflictException(
                    'order_cannot_be_cancelled',
                    "Orders in {$locked->status->value} status cannot be cancelled.",
                );
            }

            $locked->update(['status' => OrderStatus::Cancelled]);

            AuditLogger::record($actor, 'orders.cancelled', $locked, (int) $locked->restaurant_id);
        });
    }
}

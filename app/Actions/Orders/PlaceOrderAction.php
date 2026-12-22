<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enum\OrderStatus;
use App\Exceptions\DomainConflictException;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Notifications\OrderPlacedNotification;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class PlaceOrderAction
{
    /**
     * @param  array{restaurant_id: int, delivery_area: string, notes?: string|null, items: array<int, array{dish_id: int, quantity: int}>}  $data
     */
    public function execute(User $customer, array $data): Order
    {
        $order = DB::transaction(function () use ($customer, $data): Order {
            $restaurant = Restaurant::query()
                ->whereKey($data['restaurant_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $restaurant->is_active) {
                throw new DomainConflictException('restaurant_inactive', 'Restaurant is not currently accepting orders.');
            }

            $dishIds = array_column($data['items'], 'dish_id');
            $dishes = Dish::query()
                ->whereKey($dishIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalAmount = 0;
            $lines = [];

            foreach ($data['items'] as $item) {
                $dish = $dishes->get($item['dish_id']);

                if ($dish === null || (int) $dish->restaurant_id !== $restaurant->id) {
                    throw new DomainConflictException(
                        'dish_restaurant_mismatch',
                        "Dish #{$item['dish_id']} does not belong to the selected restaurant.",
                    );
                }

                $qty = (int) $item['quantity'];
                $unitPrice = (int) $dish->price;
                $lineTotal = $unitPrice * $qty;
                $totalAmount += $lineTotal;

                $lines[] = [
                    'dish_id' => $dish->id,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
            }

            $order = Order::create([
                'user_id' => $customer->id,
                'restaurant_id' => $restaurant->id,
                'status' => OrderStatus::Placed,
                'delivery_area' => $data['delivery_area'],
                'total_amount' => $totalAmount,
                'notes' => $data['notes'] ?? null,
            ]);

            $order->items()->createMany($lines);

            AuditLogger::record($customer, 'orders.placed', $order, $restaurant->id, changes: [
                'total_amount' => $totalAmount,
                'item_count' => count($lines),
            ]);

            return $order->load(['restaurant:id,name,phone', 'user:id,name,email', 'items.dish:id,name,price']);
        }, attempts: 3);

        $customer->notify((new OrderPlacedNotification($order))->afterCommit());

        return $order;
    }
}

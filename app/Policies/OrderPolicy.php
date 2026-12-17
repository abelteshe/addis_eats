<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enum\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Policies\Concerns\ChecksScopedPermissions;

final class OrderPolicy
{
    use ChecksScopedPermissions;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Order $order): bool
    {
        if ($order->user_id === $user->id) {
            return true;
        }

        return $this->hasRestaurantPermission($user, (int) $order->restaurant_id, 'orders.view');
    }

    public function create(User $user): bool
    {
        return $this->hasGlobalPermission($user, 'orders.create') || $user->isPlatformAdmin();
    }

    public function update(User $user, Order $order): bool
    {
        if ($order->status !== OrderStatus::Placed) {
            return false;
        }

        if ($order->user_id === $user->id) {
            return true;
        }

        return $this->hasRestaurantPermission($user, (int) $order->restaurant_id, 'orders.update');
    }

    public function updateStatus(User $user, Order $order): bool
    {
        return $this->hasRestaurantPermission($user, (int) $order->restaurant_id, 'orders.update_status');
    }

    public function cancel(User $user, Order $order): bool
    {
        if ($order->user_id === $user->id) {
            return true;
        }

        return $this->hasRestaurantPermission($user, (int) $order->restaurant_id, 'orders.cancel');
    }
}

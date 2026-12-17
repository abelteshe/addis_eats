<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Enum\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Support\Facades\Gate;

final class OrderStatusController extends Controller
{
    public function __invoke(
        UpdateOrderStatusRequest $request,
        Order $order,
        TransitionOrderStatusAction $action,
    ): OrderResource {
        Gate::authorize('updateStatus', $order);

        $updated = $action->execute(
            actor: $request->user(),
            order: $order,
            nextStatus: OrderStatus::from($request->validated('status')),
        );

        return OrderResource::make($updated);
    }
}

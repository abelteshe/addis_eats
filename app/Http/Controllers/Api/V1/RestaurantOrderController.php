<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Enum\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\IndexOrderRequest;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Restaurant;
use App\Queries\ListOrdersQuery;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class RestaurantOrderController extends Controller
{
    public function index(IndexOrderRequest $request, Restaurant $restaurant, ListOrdersQuery $query): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);

        return OrderResource::collection($query->execute($request));
    }

    public function show(Restaurant $restaurant, Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return OrderResource::make(
            $order->load(['restaurant:id,name,phone', 'user:id,name,email', 'items.dish:id,name,price'])
        );
    }

    public function updateStatus(
        UpdateOrderStatusRequest $request,
        Restaurant $restaurant,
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

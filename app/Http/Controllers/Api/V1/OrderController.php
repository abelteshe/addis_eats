<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\CancelOrderAction;
use App\Actions\Orders\PlaceOrderAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\IndexOrderRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Queries\ListOrdersQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class OrderController extends Controller
{
    public function index(IndexOrderRequest $request, ListOrdersQuery $query): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);

        return OrderResource::collection($query->execute($request));
    }

    public function store(StoreOrderRequest $request, PlaceOrderAction $action): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $order = $action->execute($request->user(), $request->validated());

        return OrderResource::make($order)
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('v1.orders.show', $order, absolute: false));
    }

    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return OrderResource::make(
            $order->load(['restaurant:id,name,phone', 'user:id,name,email', 'items.dish:id,name,price'])
        );
    }

    public function update(UpdateOrderRequest $request, Order $order): OrderResource
    {
        Gate::authorize('update', $order);

        $order->update($request->validated());

        return OrderResource::make(
            $order->fresh(['restaurant:id,name,phone', 'user:id,name,email', 'items.dish:id,name,price'])
        );
    }

    public function destroy(Request $request, Order $order, CancelOrderAction $action): Response
    {
        Gate::authorize('cancel', $order);

        $action->execute($request->user(), $order);

        return response()->noContent();
    }
}

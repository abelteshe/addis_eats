<?php

declare(strict_types=1);

namespace App\Queries;

use App\Contracts\RestaurantContext;
use App\Http\Requests\IndexOrderRequest;
use App\Models\Order;
use App\Support\ApiQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListOrdersQuery
{
    public function __construct(
        private readonly RestaurantContext $restaurantContext,
    ) {}

    public function execute(IndexOrderRequest $request): LengthAwarePaginator
    {
        $scopedRestaurantId = $this->restaurantContext->id();

        $query = Order::query()
            ->with(['restaurant:id,name,phone', 'user:id,name,email', 'items.dish:id,name,price'])
            ->visibleTo($request->user(), $scopedRestaurantId)
            ->filter($request->filters());

        ApiQuery::applySort($query, $request, ['id', 'status', 'total_amount', 'created_at'], '-id');

        return $query->paginate(ApiQuery::perPage($request));
    }
}

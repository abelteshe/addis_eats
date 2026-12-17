<?php

declare(strict_types=1);

namespace App\Queries;

use App\Http\Requests\IndexDishRequest;
use App\Models\Dish;
use App\Support\ApiQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListDishesQuery
{
    public function execute(IndexDishRequest $request): LengthAwarePaginator
    {
        $query = Dish::query()
            ->with('restaurant:id,name,phone,area,is_active')
            ->filter($request->filters());

        ApiQuery::applySort($query, $request, ['id', 'name', 'price', 'created_at'], 'price');

        return $query->paginate(ApiQuery::perPage($request));
    }
}

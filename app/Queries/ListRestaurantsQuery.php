<?php

declare(strict_types=1);

namespace App\Queries;

use App\Http\Requests\IndexRestaurantRequest;
use App\Models\Restaurant;
use App\Support\ApiQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListRestaurantsQuery
{
    public function execute(IndexRestaurantRequest $request): LengthAwarePaginator
    {
        $filters = $request->filters();

        if (! $request->user()?->isPlatformAdmin() && $filters['is_active'] === null) {
            $filters['is_active'] = true;
        }

        $query = Restaurant::query()
            ->withCount('dishes')
            ->filter($filters);

        ApiQuery::applySort($query, $request, ['id', 'name', 'area', 'created_at'], 'name');

        return $query->paginate(ApiQuery::perPage($request));
    }
}

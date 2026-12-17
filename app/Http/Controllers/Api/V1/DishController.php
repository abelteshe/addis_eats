<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Dishes\CreateDishAction;
use App\Actions\Dishes\UpdateDishAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\IndexDishRequest;
use App\Http\Requests\StoreDishRequest;
use App\Http\Requests\UpdateDishRequest;
use App\Http\Resources\DishResource;
use App\Http\Responses\ApiResponse;
use App\Models\Dish;
use App\Queries\ListDishesQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class DishController extends Controller
{
    public function index(IndexDishRequest $request, ListDishesQuery $query): AnonymousResourceCollection
    {
        return DishResource::collection($query->execute($request));
    }

    public function store(StoreDishRequest $request, CreateDishAction $action): JsonResponse
    {
        Gate::authorize('create', [Dish::class, (int) $request->validated('restaurant_id')]);

        $dish = $action->execute($request->validated());

        return ApiResponse::created(
            new DishResource($dish),
            route('v1.dishes.show', $dish, absolute: false),
        );
    }

    public function show(Dish $dish): DishResource
    {
        return new DishResource($dish->load('restaurant:id,name,phone,area,is_active'));
    }

    public function update(UpdateDishRequest $request, Dish $dish, UpdateDishAction $action): DishResource
    {
        Gate::authorize('update', $dish);

        return new DishResource($action->execute($dish, $request->validated()));
    }

    public function destroy(Dish $dish): Response
    {
        Gate::authorize('delete', $dish);

        $dish->delete();

        return response()->noContent();
    }
}

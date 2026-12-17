<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Dishes\CreateDishAction;
use App\Actions\Dishes\UpdateDishAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDishRequest;
use App\Http\Requests\UpdateDishRequest;
use App\Http\Resources\DishResource;
use App\Http\Responses\ApiResponse;
use App\Models\Dish;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class RestaurantDishController extends Controller
{
    public function store(StoreDishRequest $request, Restaurant $restaurant, CreateDishAction $action): JsonResponse
    {
        Gate::authorize('create', [Dish::class, $restaurant->id]);

        $dish = $action->execute($request->validated());

        return ApiResponse::created(
            new DishResource($dish),
            route('v1.dishes.show', $dish, absolute: false),
        );
    }

    public function update(UpdateDishRequest $request, Restaurant $restaurant, Dish $dish, UpdateDishAction $action): DishResource
    {
        Gate::authorize('update', $dish);

        return new DishResource($action->execute($dish, $request->validated()));
    }

    public function destroy(Restaurant $restaurant, Dish $dish): Response
    {
        Gate::authorize('delete', $dish);

        $dish->delete();

        return response()->noContent();
    }
}

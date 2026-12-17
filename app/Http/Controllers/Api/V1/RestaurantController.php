<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Restaurants\CreateRestaurantAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\IndexRestaurantRequest;
use App\Http\Requests\StoreRestaurantRequest;
use App\Http\Requests\UpdateRestaurantRequest;
use App\Http\Resources\RestaurantResource;
use App\Models\Restaurant;
use App\Queries\ListRestaurantsQuery;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class RestaurantController extends Controller
{
    public function index(IndexRestaurantRequest $request, ListRestaurantsQuery $query): AnonymousResourceCollection
    {
        return RestaurantResource::collection($query->execute($request));
    }

    public function store(StoreRestaurantRequest $request, CreateRestaurantAction $action): JsonResponse
    {
        Gate::authorize('create', Restaurant::class);

        $restaurant = $action->execute($request->user(), $request->validated());

        return RestaurantResource::make($restaurant)
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('v1.restaurants.show', $restaurant, absolute: false));
    }

    public function show(Request $request, Restaurant $restaurant): RestaurantResource
    {
        Gate::authorize('view', $restaurant);

        return RestaurantResource::make($restaurant->loadCount('dishes')->load('dishes'));
    }

    public function update(UpdateRestaurantRequest $request, Restaurant $restaurant): RestaurantResource
    {
        Gate::authorize('update', $restaurant);

        $restaurant->update($request->validated());
        AuditLogger::record($request->user(), 'restaurants.updated', $restaurant, $restaurant->id);

        return RestaurantResource::make($restaurant->fresh()->loadCount('dishes'));
    }

    public function destroy(Request $request, Restaurant $restaurant): Response
    {
        Gate::authorize('delete', $restaurant);

        $restaurant->update(['is_active' => false]);
        AuditLogger::record($request->user(), 'restaurants.archived', $restaurant, $restaurant->id);

        return response()->noContent();
    }
}

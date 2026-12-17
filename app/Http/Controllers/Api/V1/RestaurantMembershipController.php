<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Restaurants\ManageRestaurantMembershipAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRestaurantMembershipRequest;
use App\Http\Requests\UpdateRestaurantMembershipRequest;
use App\Http\Resources\RestaurantMembershipResource;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\User;
use App\Support\ApiQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class RestaurantMembershipController extends Controller
{
    public function index(Request $request, Restaurant $restaurant): AnonymousResourceCollection
    {
        Gate::authorize('manageMemberships', $restaurant);

        $memberships = $restaurant->memberships()
            ->with('user:id,name,email')
            ->orderByDesc('id')
            ->paginate(ApiQuery::perPage($request));

        return RestaurantMembershipResource::collection($memberships);
    }

    public function store(
        StoreRestaurantMembershipRequest $request,
        Restaurant $restaurant,
        ManageRestaurantMembershipAction $action,
    ): JsonResponse {
        Gate::authorize('manageMemberships', $restaurant);

        $memberUser = User::query()->findOrFail($request->integer('user_id'));
        $membership = $action->addOrActivate($request->user(), $restaurant, $memberUser, $request->validated('role'));

        return RestaurantMembershipResource::make($membership)
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        UpdateRestaurantMembershipRequest $request,
        Restaurant $restaurant,
        RestaurantMembership $membership,
        ManageRestaurantMembershipAction $action,
    ): RestaurantMembershipResource {
        Gate::authorize('manageMemberships', $restaurant);

        $updated = $action->updateMembership($request->user(), $restaurant, $membership, $request->validated());

        return RestaurantMembershipResource::make($updated);
    }

    public function destroy(
        Request $request,
        Restaurant $restaurant,
        RestaurantMembership $membership,
        ManageRestaurantMembershipAction $action,
    ): Response {
        Gate::authorize('manageMemberships', $restaurant);

        $action->revoke($request->user(), $restaurant, $membership);

        return response()->noContent();
    }
}

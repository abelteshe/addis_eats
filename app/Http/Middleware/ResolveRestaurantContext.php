<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\RestaurantContext;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveRestaurantContext
{
    public function __construct(
        private readonly RestaurantContext $restaurantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $routeRestaurant = $request->route('restaurant');
        $restaurant = $routeRestaurant instanceof Restaurant
            ? $routeRestaurant
            : Restaurant::query()->find($routeRestaurant);

        abort_unless($restaurant instanceof Restaurant, 404);

        $isPlatformAdmin = $user->isPlatformAdmin();

        abort_unless($restaurant->is_active || $isPlatformAdmin, 403);

        $membership = $user->restaurantMemberships()
            ->where('restaurant_id', $restaurant->id)
            ->active()
            ->first();

        abort_unless($membership !== null || $isPlatformAdmin, 403);

        // Enforce tenant isolation if a nested child model was bound via route model binding.
        foreach (['dish' => Dish::class, 'order' => Order::class, 'membership' => RestaurantMembership::class] as $param => $modelClass) {
            $bound = $request->route($param);
            if ($bound instanceof $modelClass && (int) $bound->restaurant_id !== $restaurant->id) {
                abort(404);
            }
        }

        $previousTeamId = getPermissionsTeamId();
        $previousContextId = $this->restaurantContext->id();

        try {
            $this->restaurantContext->set($restaurant->id);

            // Switch Spatie team context for restaurant members; global platform admins keep team 0
            // unless they also hold an explicit active restaurant membership.
            $targetTeamId = $membership !== null ? $restaurant->id : 0;
            setPermissionsTeamId($targetTeamId);

            $user->unsetRelation('roles')->unsetRelation('permissions');

            return $next($request);
        } finally {
            $this->restaurantContext->set($previousContextId);
            setPermissionsTeamId($previousTeamId);

            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}

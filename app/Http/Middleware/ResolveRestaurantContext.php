<?php

namespace App\Http\Middleware;

use App\Models\Restaurant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveRestaurantContext
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle($request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user, 401);

        $restaurant = $request->route('restaurant');

        abort_unless($restaurant instanceof Restaurant, 404);

        $membership = $user->restaurantMemberships()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->first();

        abort_unless($membership, 403);

        $previousTeamId = getPermissionsTeamId();

        try {
            setPermissionsTeamId($restaurant->id);

            $user->unsetRelation('roles')
                ->unsetRelation('permissions');

            return $next($request);
        } finally {
            setPermissionsTeamId($previousTeamId);

            $user->unsetRelation('roles')
                ->unsetRelation('permissions');
        }
    }
}

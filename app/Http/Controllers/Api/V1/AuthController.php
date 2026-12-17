<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\AuthenticateUserAction;
use App\Actions\Auth\RegisterCustomerAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterCustomerAction $action): JsonResponse
    {
        return ApiResponse::created($action->execute($request->validated()), route('v1.auth.me'));
    }

    public function login(LoginRequest $request, AuthenticateUserAction $action): JsonResponse
    {
        $result = $action->execute(
            email: $request->validated('email'),
            password: $request->validated('password'),
            deviceName: $request->validated('device_name', 'api-client'),
        );

        return $result !== null
            ? ApiResponse::ok($result)
            : ApiResponse::error('invalid_credentials', 'Invalid email or password.', 401);
    }

    public function logout(Request $request): Response
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user()->load('roles'));
    }

    public function authorization(Request $request): JsonResponse
    {
        $user = $request->user();
        $restaurantId = $request->filled('restaurant_id') ? $request->integer('restaurant_id') : null;
        $scopeType = 'global';
        $teamId = 0;

        if ($restaurantId !== null) {
            $restaurant = Restaurant::query()->findOrFail($restaurantId);
            $hasMembership = $user->restaurantMemberships()
                ->where('restaurant_id', $restaurant->id)
                ->active()
                ->exists();

            abort_unless($hasMembership || $user->isPlatformAdmin(), 403);

            $scopeType = 'restaurant';
            $teamId = $hasMembership ? $restaurant->id : 0;
        }

        $previousTeamId = getPermissionsTeamId();

        try {
            setPermissionsTeamId($teamId);
            $user->unsetRelation('roles')->unsetRelation('permissions');

            return ApiResponse::ok([
                'user_id' => $user->id,
                'scope' => [
                    'type' => $scopeType,
                    'restaurant_id' => $restaurantId,
                ],
                'roles' => $user->getRoleNames()->values()->all(),
                'permissions' => $user->getAllPermissions()->pluck('name')->unique()->values()->all(),
            ]);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}

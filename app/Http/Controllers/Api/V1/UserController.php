<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\AssignGlobalRoleAction;
use App\Actions\Users\CreateUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignGlobalRoleRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Queries\ListUsersQuery;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class UserController extends Controller
{
    public function index(Request $request, ListUsersQuery $query): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        return UserResource::collection($query->execute($request));
    }

    public function store(StoreUserRequest $request, CreateUserAction $action): JsonResponse
    {
        Gate::authorize('create', User::class);

        $user = $action->execute($request->user(), $request->validated());

        return UserResource::make($user)
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('v1.users.show', $user, absolute: false));
    }

    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return UserResource::make($user->load('roles'));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        Gate::authorize('update', $user);

        $user->update($request->validated());
        AuditLogger::record($request->user(), 'users.updated', $user);

        return UserResource::make($user->fresh('roles'));
    }

    public function destroy(Request $request, User $user): Response
    {
        Gate::authorize('delete', $user);

        $user->tokens()->delete();
        AuditLogger::record($request->user(), 'users.deactivated', $user);
        $user->delete();

        return response()->noContent();
    }

    public function assignRole(AssignGlobalRoleRequest $request, User $user, AssignGlobalRoleAction $action): UserResource
    {
        Gate::authorize('assignRole', User::class);

        $updated = $action->execute($request->user(), $user, $request->validated('role'));

        return UserResource::make($updated);
    }
}

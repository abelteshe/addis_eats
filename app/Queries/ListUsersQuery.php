<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\User;
use App\Support\ApiQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

final class ListUsersQuery
{
    public function execute(Request $request): LengthAwarePaginator
    {
        $query = User::query()
            ->with('roles')
            ->filter([
                'search' => $request->filled('search') ? $request->string('search')->trim()->toString() : null,
            ]);

        ApiQuery::applySort($query, $request, ['id', 'name', 'email', 'created_at'], '-id');

        return $query->paginate(ApiQuery::perPage($request));
    }
}

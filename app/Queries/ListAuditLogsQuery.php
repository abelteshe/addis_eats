<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\AuditLog;
use App\Support\ApiQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

final class ListAuditLogsQuery
{
    public function execute(Request $request): LengthAwarePaginator
    {
        $query = AuditLog::query()
            ->with('actor:id,name,email')
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->string('action')->toString()))
            ->when($request->filled('restaurant_id'), fn ($q) => $q->where('restaurant_id', $request->integer('restaurant_id')))
            ->orderByDesc('id');

        return $query->paginate(ApiQuery::perPage($request));
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class ApiQuery
{
    /**
     * @param  array<int, string>  $allowed
     */
    public static function applySort(Builder $query, Request $request, array $allowed, string $default): void
    {
        $raw = $request->string('sort')->trim()->toString();
        $direction = str_starts_with($raw, '-') ? 'desc' : 'asc';
        $column = ltrim($raw, '-');

        if ($column === '' || ! in_array($column, $allowed, true)) {
            $column = ltrim($default, '-');
            $direction = str_starts_with($default, '-') ? 'desc' : 'asc';
        }

        $query->orderBy($column, $direction);
    }

    public static function perPage(Request $request, int $default = 15, int $max = 100): int
    {
        return min(max($request->integer('per_page', $default), 1), $max);
    }
}

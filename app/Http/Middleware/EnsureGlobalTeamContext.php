<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureGlobalTeamContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $previousTeamId = getPermissionsTeamId();

        try {
            if ($previousTeamId === null) {
                setPermissionsTeamId(0);
            }

            return $next($request);
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }
}

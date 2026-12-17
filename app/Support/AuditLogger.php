<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public static function record(
        ?User $actor,
        string $action,
        ?Model $subject = null,
        ?int $restaurantId = null,
        string $outcome = 'success',
        array $changes = [],
    ): void {
        AuditLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'restaurant_id' => $restaurantId,
            'outcome' => $outcome,
            'request_id' => request()?->header('X-Request-Id'),
            'changes' => $changes === [] ? null : $changes,
            'created_at' => now(),
        ]);
    }
}

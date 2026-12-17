<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\RestaurantMembershipFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantMembership extends Model
{
    /** @use HasFactory<RestaurantMembershipFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_id',
        'user_id',
        'status',
        'invited_by',
        'joined_at',
        'revoked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active')->whereNull('revoked_at');
    }
}

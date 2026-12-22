<?php

declare(strict_types=1);

namespace App\Models;

use App\Enum\OrderStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'restaurant_id',
        'status',
        'delivery_area',
        'total_amount',
        'notes',
        'receipt_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'total_amount' => 'integer',
        ];
    }

    public function totalEtb(): string
    {
        return number_format($this->total_amount / 100, 2).' ETB';
    }

    public function trackingUrl(): string
    {
        return rtrim((string) config('app.url'), '/')."/orders/{$this->id}/track";
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function scopeVisibleTo(Builder $query, User $user, ?int $restaurantId = null): void
    {
        if ($restaurantId !== null) {
            $query->where('restaurant_id', $restaurantId);

            return;
        }

        if ($user->isPlatformAdmin()) {
            return;
        }

        $query->where('user_id', $user->id);
    }

    /**
     * @param  array{status?: string|null, restaurant_id?: int|null}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', (string) $filters['status']))
            ->when(! empty($filters['restaurant_id']), fn (Builder $q) => $q->where('restaurant_id', (int) $filters['restaurant_id']));
    }
}

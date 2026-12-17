<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DishFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dish extends Model
{
    /** @use HasFactory<DishFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_id',
        'name',
        'restaurant',
        'price',
        'cost_price',
        'is_fasting',
        'area',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_fasting' => 'boolean',
            'price' => 'integer',
            'cost_price' => 'integer',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function scopeInArea(Builder $query, string $area): void
    {
        $query->where('area', $area);
    }

    public function scopeMaxPrice(Builder $query, int $maxSantim): void
    {
        $query->where('price', '<=', $maxSantim);
    }

    public function scopeFastingOnly(Builder $query): void
    {
        $query->where('is_fasting', true);
    }

    public function scopeForRestaurant(Builder $query, int $restaurantId): void
    {
        $query->where('restaurant_id', $restaurantId);
    }

    public function scopeSearch(Builder $query, string $term): void
    {
        $escaped = '%'.addcslashes(trim($term), '%_\\').'%';
        $query->where('name', 'like', $escaped);
    }

    /**
     * @param  array{area?: string|null, max_price?: int|null, fasting?: bool|null, restaurant_id?: int|null, search?: string|null}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query
            ->when(! empty($filters['area']), fn (Builder $q) => $q->inArea((string) $filters['area']))
            ->when(isset($filters['max_price']), fn (Builder $q) => $q->maxPrice((int) $filters['max_price']))
            ->when(! empty($filters['fasting']), fn (Builder $q) => $q->fastingOnly())
            ->when(! empty($filters['restaurant_id']), fn (Builder $q) => $q->forRestaurant((int) $filters['restaurant_id']))
            ->when(! empty($filters['search']), fn (Builder $q) => $q->search((string) $filters['search']));
    }
}

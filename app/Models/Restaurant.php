<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\RestaurantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Restaurant extends Model
{
    /** @use HasFactory<RestaurantFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'phone',
        'area',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(RestaurantMembership::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  array{area?: string|null, is_active?: bool|null, search?: string|null}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query
            ->when(! empty($filters['area']), fn (Builder $q) => $q->where('area', (string) $filters['area']))
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null, fn (Builder $q) => $q->where('is_active', (bool) $filters['is_active']))
            ->when(! empty($filters['search']), function (Builder $q) use ($filters): void {
                $term = '%'.addcslashes(trim((string) $filters['search']), '%_\\').'%';
                $q->where('name', 'like', $term);
            });
    }
}

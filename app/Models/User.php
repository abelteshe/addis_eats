<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected string $guard_name = 'web';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function restaurantMemberships(): HasMany
    {
        return $this->hasMany(RestaurantMembership::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasGlobalRole('super_admin');
    }

    public function isPlatformAdmin(): bool
    {
        return $this->hasGlobalRole(['super_admin', 'platform_admin']);
    }

    /**
     * Used by API resources to decide if internal cost fields should be exposed.
     */
    public function isStaff(): bool
    {
        if ($this->isPlatformAdmin()) {
            return true;
        }

        return $this->restaurantMemberships()
            ->active()
            ->exists();
    }

    /**
     * Check a global (platform-level, team 0) role without leaking the active team context.
     *
     * @param  string|array<int, string>  $roles
     */
    public function hasGlobalRole(string|array $roles): bool
    {
        $previousTeamId = getPermissionsTeamId();

        try {
            setPermissionsTeamId(0);
            $this->unsetRelation('roles')->unsetRelation('permissions');

            return $this->hasAnyRole($roles);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $this->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /**
     * @param  array{search?: string|null}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query->when(! empty($filters['search']), function (Builder $q) use ($filters): void {
            $term = '%'.addcslashes(trim((string) $filters['search']), '%_\\').'%';
            $q->where(fn (Builder $sub) => $sub->where('name', 'like', $term)->orWhere('email', 'like', $term));
        });
    }

    public function restaurantMemberships(): HasMany
    {
        return $this->hasMany(RestaurantMembership::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasGlobalRole('super_admin');
    }

    public function isPlatformAdmin(): bool
    {
        return $this->hasGlobalRole(['super_admin', 'platform_admin']);
    }

    /**
     * Used by API resources to decide if internal cost fields should be exposed.
     */
    public function isStaff(): bool
    {
        if ($this->isPlatformAdmin()) {
            return true;
        }

        return $this->restaurantMemberships()
            ->active()
            ->exists();
    }

    /**
     * Check a global (platform-level, team 0) role without leaking the active team context.
     *
     * @param  string|array<int, string>  $roles
     */
    public function hasGlobalRole(string|array $roles): bool
    {
        $previousTeamId = getPermissionsTeamId();

        try {
            setPermissionsTeamId(0);
            $this->unsetRelation('roles')->unsetRelation('permissions');

            return $this->hasAnyRole($roles);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $this->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /**
     * @param  array{search?: string|null}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query->when(! empty($filters['search']), function (Builder $q) use ($filters): void {
            $term = '%' . addcslashes(trim((string) $filters['search']), '%_\\') . '%';
            $q->where(fn (Builder $sub) => $sub->where('name', 'like', $term)->orWhere('email', 'like', $term));
        });
    }
}

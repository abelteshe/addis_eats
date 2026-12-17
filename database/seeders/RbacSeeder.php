<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RbacSeeder extends Seeder
{
    public const array PERMISSIONS = [
        'users.view',
        'users.create',
        'users.update',
        'users.deactivate',
        'users.assign_roles',
        'users.revoke_roles',
        'access.roles.view',
        'access.roles.create',
        'access.roles.update',
        'access.roles.delete',
        'access.roles.assign_permissions',
        'access.memberships.view',
        'access.memberships.manage',
        'restaurants.view',
        'restaurants.view_all',
        'restaurants.create',
        'restaurants.update',
        'restaurants.archive',
        'dishes.view',
        'dishes.create',
        'dishes.update',
        'dishes.delete',
        'orders.view',
        'orders.create',
        'orders.update',
        'orders.update_status',
        'orders.cancel',
        'audit_logs.view',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    public const array ROLE_PERMISSIONS = [
        'super_admin' => self::PERMISSIONS,
        'platform_admin' => [
            'users.view',
            'users.create',
            'users.update',
            'users.deactivate',
            'users.assign_roles',
            'users.revoke_roles',
            'access.roles.view',
            'access.memberships.view',
            'access.memberships.manage',
            'restaurants.view',
            'restaurants.view_all',
            'restaurants.create',
            'restaurants.update',
            'restaurants.archive',
            'dishes.view',
            'dishes.create',
            'dishes.update',
            'dishes.delete',
            'orders.view',
            'orders.cancel',
            'audit_logs.view',
        ],
        'restaurant_owner' => [
            'restaurants.view',
            'restaurants.update',
            'restaurants.archive',
            'access.memberships.view',
            'access.memberships.manage',
            'users.assign_roles',
            'users.revoke_roles',
            'dishes.view',
            'dishes.create',
            'dishes.update',
            'dishes.delete',
            'orders.view',
            'orders.update',
            'orders.update_status',
            'orders.cancel',
            'audit_logs.view',
        ],
        'restaurant_manager' => [
            'restaurants.view',
            'restaurants.update',
            'access.memberships.view',
            'access.memberships.manage',
            'dishes.view',
            'dishes.create',
            'dishes.update',
            'dishes.delete',
            'orders.view',
            'orders.update',
            'orders.update_status',
            'orders.cancel',
        ],
        'menu_manager' => [
            'restaurants.view',
            'dishes.view',
            'dishes.create',
            'dishes.update',
            'dishes.delete',
        ],
        'cashier' => [
            'restaurants.view',
            'dishes.view',
            'orders.view',
            'orders.update_status',
        ],
        'kitchen_staff' => [
            'restaurants.view',
            'dishes.view',
            'orders.view',
            'orders.update_status',
        ],
        'customer' => [
            'restaurants.view',
            'dishes.view',
            'orders.view',
            'orders.create',
            'orders.cancel',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $previousTeamId = getPermissionsTeamId();

        try {
            // System role templates belong to null restaurant_id so they are reusable across teams.
            setPermissionsTeamId(null);

            foreach (self::ROLE_PERMISSIONS as $roleName => $permissions) {
                $role = Role::findOrCreate($roleName, 'web');
                $role->syncPermissions($permissions);
            }
        } finally {
            setPermissionsTeamId($previousTeamId);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

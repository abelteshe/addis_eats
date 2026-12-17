<?php

declare(strict_types=1);

use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('supports full restaurant CRUD with platform permissions and owner membership scoping', function (): void {
    $admin = User::factory()->create();
    $customer = User::factory()->create();

    setPermissionsTeamId(0);
    $admin->assignRole('platform_admin');
    $customer->assignRole('customer');

    // Public catalog read
    $existing = Restaurant::factory()->create(['name' => 'Kategna Bole', 'area' => 'Bole']);
    $this->getJson('/api/v1/restaurants?area=Bole')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Kategna Bole');

    // Customer cannot create restaurant
    Sanctum::actingAs($customer);
    $this->postJson('/api/v1/restaurants', [
        'name' => 'Unauthorized Kitchen',
        'phone' => '+251911000111',
        'area' => 'Piassa',
    ])->assertForbidden();

    // Platform Admin creates restaurant -> automatically gets restaurant_owner membership
    Sanctum::actingAs($admin);
    $created = $this->postJson('/api/v1/restaurants', [
        'name' => 'Sishu Burger',
        'phone' => '+251922334455',
        'area' => 'Kazanchis',
    ])->assertCreated();

    $restaurantId = $created->json('data.id');
    expect($restaurantId)->not->toBeNull();

    $this->getJson("/api/v1/restaurants/{$restaurantId}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Sishu Burger');

    $this->patchJson("/api/v1/restaurants/{$restaurantId}", [
        'name' => 'Sishu Kitchen Updated',
    ])->assertOk()->assertJsonPath('data.name', 'Sishu Kitchen Updated');

    $this->deleteJson("/api/v1/restaurants/{$restaurantId}")->assertNoContent();
    expect(Restaurant::findOrFail($restaurantId)->is_active)->toBeFalse();
});

it('enforces ResolveRestaurantContext middleware isolation across restaurants and revoked memberships', function (): void {
    $restaurantA = Restaurant::factory()->create(['is_active' => true]);
    $restaurantB = Restaurant::factory()->create(['is_active' => true]);

    $ownerA = User::factory()->create();
    $staffUser = User::factory()->create();
    $outsider = User::factory()->create();

    RestaurantMembership::factory()->create([
        'restaurant_id' => $restaurantA->id,
        'user_id' => $ownerA->id,
        'status' => 'active',
    ]);
    RestaurantMembership::factory()->create([
        'restaurant_id' => $restaurantA->id,
        'user_id' => $staffUser->id,
        'status' => 'active',
    ]);
    RestaurantMembership::factory()->create([
        'restaurant_id' => $restaurantB->id,
        'user_id' => $staffUser->id,
        'status' => 'active',
    ]);

    // Same user holds different roles in two different restaurants:
    // restaurant_manager in Restaurant A, cashier in Restaurant B.
    setPermissionsTeamId($restaurantA->id);
    $ownerA->assignRole('restaurant_owner');
    $staffUser->assignRole('restaurant_manager');

    setPermissionsTeamId($restaurantB->id);
    $staffUser->assignRole('cashier');

    setPermissionsTeamId(0);

    // Owner A can list and manage memberships in Restaurant A
    Sanctum::actingAs($ownerA);
    $this->getJson("/api/v1/restaurants/{$restaurantA->id}/members")->assertOk();

    $added = $this->postJson("/api/v1/restaurants/{$restaurantA->id}/members", [
        'user_id' => $outsider->id,
        'role' => 'kitchen_staff',
    ])->assertCreated();

    $membershipId = $added->json('data.id');

    // Outsider cannot access Restaurant B orders or members
    Sanctum::actingAs($outsider);
    $this->getJson("/api/v1/restaurants/{$restaurantB->id}/orders")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');

    // Staff user can create a dish in Restaurant A (restaurant_manager),
    // but CANNOT create a dish in Restaurant B (cashier lacks dishes.create).
    Sanctum::actingAs($staffUser);
    $this->postJson("/api/v1/restaurants/{$restaurantA->id}/dishes", [
        'name' => 'Special Shiro',
        'price' => 25000,
        'is_fasting' => true,
        'area' => 'Bole',
    ])->assertCreated();

    $this->postJson("/api/v1/restaurants/{$restaurantB->id}/dishes", [
        'name' => 'Blocked Dish',
        'price' => 25000,
        'area' => 'Bole',
    ])->assertForbidden();

    // Revoking outsider's membership immediately removes access to Restaurant A
    Sanctum::actingAs($ownerA);
    $this->patchJson("/api/v1/restaurants/{$restaurantA->id}/members/{$membershipId}", [
        'role' => 'cashier',
        'status' => 'suspended',
    ])->assertOk()->assertJsonPath('data.status', 'suspended');

    // Suspended membership is denied by ResolveRestaurantContext
    Sanctum::actingAs($outsider);
    $this->getJson("/api/v1/restaurants/{$restaurantA->id}/orders")
        ->assertForbidden();

    Sanctum::actingAs($ownerA);
    $this->deleteJson("/api/v1/restaurants/{$restaurantA->id}/members/{$membershipId}")
        ->assertNoContent();

    Sanctum::actingAs($outsider);
    $this->getJson("/api/v1/restaurants/{$restaurantA->id}/orders")
        ->assertForbidden();
});

it('restricts platform audit log endpoint to users with audit_logs.view permission', function (): void {
    $admin = User::factory()->create();
    $customer = User::factory()->create();

    setPermissionsTeamId(0);
    $admin->assignRole('platform_admin');
    $customer->assignRole('customer');

    Sanctum::actingAs($customer);
    $this->getJson('/api/v1/platform/audit-logs')->assertForbidden();

    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/platform/audit-logs')->assertOk();
});

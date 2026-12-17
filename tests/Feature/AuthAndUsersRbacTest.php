<?php

declare(strict_types=1);

use App\Models\AuditLog;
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

it('registers a customer, rejects role mass-assignment, logs in, inspects authorization, and logs out', function (): void {
    $register = $this->postJson('/api/v1/auth/register', [
        'name' => 'Abebe Kebede',
        'email' => 'abebe@addiseats.et',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'role' => 'super_admin',
    ]);

    $register->assertCreated()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.roles', ['customer']);

    $user = User::query()->where('email', 'abebe@addiseats.et')->firstOrFail();
    expect($user->isSuperAdmin())->toBeFalse()
        ->and($user->hasGlobalRole('customer'))->toBeTrue();

    $token = $register->json('data.token');

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'abebe@addiseats.et');

    $this->withToken($token)
        ->getJson('/api/v1/me/authorization')
        ->assertOk()
        ->assertJsonPath('data.scope.type', 'global')
        ->assertJsonPath('data.roles', ['customer']);

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();

    // Login again using credentials
    $this->postJson('/api/v1/auth/login', [
        'email' => 'abebe@addiseats.et',
        'password' => 'secret1234',
    ])->assertOk()->assertJsonPath('data.token_type', 'Bearer');

    $this->postJson('/api/v1/auth/login', [
        'email' => 'abebe@addiseats.et',
        'password' => 'wrong-pass',
    ])->assertUnauthorized()->assertJsonPath('error.code', 'invalid_credentials');
});

it('requires authentication on protected routes and returns 401 envelope', function (): void {
    $this->getJson('/api/v1/users')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');

    $this->postJson('/api/v1/dishes', [])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('allows platform admin full user CRUD and role assignment while blocking super_admin escalation', function (): void {
    $admin = User::factory()->create();
    $superAdmin = User::factory()->create();
    $customer = User::factory()->create();

    setPermissionsTeamId(0);
    $admin->assignRole('platform_admin');
    $superAdmin->assignRole('super_admin');
    $customer->assignRole('customer');

    // Customer cannot list or create users
    Sanctum::actingAs($customer);
    $this->getJson('/api/v1/users')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    $this->postJson('/api/v1/users', [
        'name' => 'Nope',
        'email' => 'nope@addiseats.et',
        'password' => 'password123',
    ])->assertForbidden();

    // Customer can view/update own profile
    $this->getJson("/api/v1/users/{$customer->id}")->assertOk();
    $this->patchJson("/api/v1/users/{$customer->id}", ['name' => 'Updated Customer'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Updated Customer');

    // Platform Admin can CRUD users
    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/users?search=Updated')->assertOk()->assertJsonCount(1, 'data');

    $created = $this->postJson('/api/v1/users', [
        'name' => 'New Operator',
        'email' => 'operator@addiseats.et',
        'password' => 'password123',
        'role' => 'platform_admin',
    ])->assertCreated();

    $newUserId = $created->json('data.id');

    $this->patchJson("/api/v1/users/{$newUserId}", ['name' => 'Renamed Operator'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed Operator');

    // Platform Admin cannot escalate a user to super_admin
    $this->putJson("/api/v1/users/{$newUserId}/roles", ['role' => 'super_admin'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'forbidden_role_escalation');

    // Super Admin can assign super_admin role
    Sanctum::actingAs($superAdmin);
    $this->putJson("/api/v1/users/{$newUserId}/roles", ['role' => 'platform_admin'])
        ->assertOk();

    // Platform Admin can delete non-super-admin users
    Sanctum::actingAs($admin);
    $this->deleteJson("/api/v1/users/{$newUserId}")->assertNoContent();
    expect(User::find($newUserId))->toBeNull();
    expect(AuditLog::query()->where('action', 'users.created')->exists())->toBeTrue();
});

it('scopes /me/authorization per restaurant when user holds active membership', function (): void {
    $restaurant = Restaurant::factory()->create();
    $user = User::factory()->create();

    RestaurantMembership::factory()->create([
        'restaurant_id' => $restaurant->id,
        'user_id' => $user->id,
        'status' => 'active',
    ]);

    setPermissionsTeamId($restaurant->id);
    $user->assignRole('menu_manager');
    setPermissionsTeamId(0);

    Sanctum::actingAs($user);

    $this->getJson("/api/v1/me/authorization?restaurant_id={$restaurant->id}")
        ->assertOk()
        ->assertJsonPath('data.scope.type', 'restaurant')
        ->assertJsonPath('data.scope.restaurant_id', $restaurant->id)
        ->assertJsonPath('data.roles', ['menu_manager']);
});

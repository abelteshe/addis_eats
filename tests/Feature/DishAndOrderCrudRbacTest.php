<?php

declare(strict_types=1);

use App\Enum\OrderStatus;
use App\Models\Dish;
use App\Models\Order;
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

it('supports full Dish CRUD via Model Scopes and rejects unauthorized cross-restaurant mutations', function (): void {
    $restaurantA = Restaurant::factory()->create(['area' => 'Bole']);
    $restaurantB = Restaurant::factory()->create(['area' => 'Piassa']);

    $menuManagerA = User::factory()->create();
    $customer = User::factory()->create();

    RestaurantMembership::factory()->create([
        'restaurant_id' => $restaurantA->id,
        'user_id' => $menuManagerA->id,
        'status' => 'active',
    ]);

    setPermissionsTeamId($restaurantA->id);
    $menuManagerA->assignRole('menu_manager');
    setPermissionsTeamId(0);
    $customer->assignRole('customer');

    // Manager A creates a dish via restaurant-scoped route
    Sanctum::actingAs($menuManagerA);
    $created = $this->postJson("/api/v1/restaurants/{$restaurantA->id}/dishes", [
        'name' => 'Beyaynet Special',
        'price' => 24000,
        'cost_price' => 14000,
        'is_fasting' => true,
        'area' => 'Bole',
    ])->assertCreated();

    $dishId = $created->json('data.dish_id');

    // Public filtered index via Model Scopes
    $this->getJson('/api/v1/dishes?area=Bole&max_price=25000&fasting=1&per_page=10')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Beyaynet Special');

    // Validation error for bad query filter
    $this->getJson('/api/v1/dishes?max_price=-10')->assertUnprocessable();

    // Customer cannot update or delete dishes
    Sanctum::actingAs($customer);
    $this->patchJson("/api/v1/dishes/{$dishId}", ['price' => 100])->assertForbidden();
    $this->deleteJson("/api/v1/dishes/{$dishId}")->assertForbidden();

    // Manager A creates a dish via top-level /dishes for own restaurant, rejected for Restaurant B
    $dishB = Dish::factory()->create(['restaurant_id' => $restaurantB->id, 'name' => 'Kitfo B']);
    Sanctum::actingAs($menuManagerA);
    $this->postJson('/api/v1/dishes', [
        'restaurant_id' => $restaurantA->id,
        'name' => 'Teff Injera',
        'price' => 12000,
        'area' => 'Bole',
    ])->assertCreated();
    $this->postJson('/api/v1/dishes', [
        'restaurant_id' => $restaurantB->id,
        'name' => 'Foreign Injera',
        'price' => 12000,
        'area' => 'Piassa',
    ])->assertForbidden();
    $this->patchJson("/api/v1/dishes/{$dishB->id}", ['price' => 19000])->assertForbidden();

    // Cross-tenant scoped route returns 404 (conceals existence of Restaurant B dish)
    $this->patchJson("/api/v1/restaurants/{$restaurantA->id}/dishes/{$dishB->id}", ['price' => 19000])
        ->assertNotFound();

    // Manager A updates and deletes own dish cleanly
    $this->patchJson("/api/v1/dishes/{$dishId}", ['name' => 'Beyaynet Deluxe'])
        ->assertOk()
        ->assertJsonPath('dish.name', 'Beyaynet Deluxe');

    $this->deleteJson("/api/v1/dishes/{$dishId}")->assertNoContent();
    expect(Dish::find($dishId))->toBeNull();
});

it('supports full Order CRUD, server-side pricing, RBAC visibility, and OrderStatus state machine transitions', function (): void {
    $restaurantA = Restaurant::factory()->create(['is_active' => true]);
    $restaurantB = Restaurant::factory()->create(['is_active' => true]);

    $dish1 = Dish::factory()->create(['restaurant_id' => $restaurantA->id, 'price' => 20000]);
    $dish2 = Dish::factory()->create(['restaurant_id' => $restaurantA->id, 'price' => 15000]);
    $foreignDish = Dish::factory()->create(['restaurant_id' => $restaurantB->id, 'price' => 30000]);

    $customer1 = User::factory()->create();
    $customer2 = User::factory()->create();
    $kitchenStaffA = User::factory()->create();

    setPermissionsTeamId(0);
    $customer1->assignRole('customer');
    $customer2->assignRole('customer');

    RestaurantMembership::factory()->create([
        'restaurant_id' => $restaurantA->id,
        'user_id' => $kitchenStaffA->id,
        'status' => 'active',
    ]);
    setPermissionsTeamId($restaurantA->id);
    $kitchenStaffA->assignRole('kitchen_staff');
    setPermissionsTeamId(0);

    Sanctum::actingAs($customer1);

    // Reject mixing dishes from different restaurants (atomic rollback)
    $this->postJson('/api/v1/orders', [
        'restaurant_id' => $restaurantA->id,
        'delivery_area' => 'Bole',
        'items' => [
            ['dish_id' => $dish1->id, 'quantity' => 1],
            ['dish_id' => $foreignDish->id, 'quantity' => 1],
        ],
    ])->assertConflict()->assertJsonPath('error.code', 'dish_restaurant_mismatch');
    expect(Order::count())->toBe(0);

    // Place valid order -> total computed strictly server-side: 2*20000 + 1*15000 = 55000
    $orderResponse = $this->postJson('/api/v1/orders', [
        'restaurant_id' => $restaurantA->id,
        'delivery_area' => 'Kazanchis',
        'notes' => 'Ring doorbell',
        'total_amount' => 1, // Must be ignored
        'items' => [
            ['dish_id' => $dish1->id, 'quantity' => 2],
            ['dish_id' => $dish2->id, 'quantity' => 1],
        ],
    ])->assertCreated();

    $orderId = $orderResponse->json('data.id');
    expect($orderResponse->json('data.total_amount_santim'))->toBe(55000)
        ->and($orderResponse->json('data.status'))->toBe(OrderStatus::Placed->value);

    // Customer 1 can update own placed order delivery area
    $this->patchJson("/api/v1/orders/{$orderId}", ['delivery_area' => 'Bole Medhanialem'])
        ->assertOk()
        ->assertJsonPath('data.delivery_area', 'Bole Medhanialem');

    // Customer 1 cannot update order status
    $this->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'preparing'])
        ->assertForbidden();

    // Customer 2 cannot see Customer 1's order
    Sanctum::actingAs($customer2);
    $this->getJson("/api/v1/orders/{$orderId}")->assertForbidden();
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(0, 'data');

    // Kitchen staff at Restaurant A views restaurant orders and transitions status validly
    Sanctum::actingAs($kitchenStaffA);
    $this->getJson("/api/v1/restaurants/{$restaurantA->id}/orders")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Invalid jump: placed -> delivered (409)
    $this->patchJson("/api/v1/restaurants/{$restaurantA->id}/orders/{$orderId}/status", [
        'status' => 'delivered',
    ])->assertConflict()->assertJsonPath('error.code', 'invalid_status_transition');

    // Valid transition chain: placed -> preparing -> on_the_way -> delivered
    $this->patchJson("/api/v1/restaurants/{$restaurantA->id}/orders/{$orderId}/status", [
        'status' => 'preparing',
    ])->assertOk()->assertJsonPath('data.status', 'preparing');

    $this->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'on_the_way'])->assertOk();
    $this->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'delivered'])->assertOk();

    // Once preparing/delivered, customer can no longer cancel via DELETE
    Sanctum::actingAs($customer1);
    $this->deleteJson("/api/v1/orders/{$orderId}")
        ->assertConflict()
        ->assertJsonPath('error.code', 'order_cannot_be_cancelled');
});

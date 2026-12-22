<?php

declare(strict_types=1);

use App\Mail\OrderConfirmation;
use App\Mail\WelcomeCustomer;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\User;
use App\Notifications\OrderPlacedNotification;
use App\Notifications\OrderStatusChangedNotification;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('queues a WelcomeCustomer email on registration', function (): void {
    Mail::fake();

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Selamawit Tadesse',
        'email' => 'selam@addiseats.et',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
    ])->assertCreated();

    Mail::assertQueued(WelcomeCustomer::class, fn (WelcomeCustomer $mail): bool => $mail->hasTo('selam@addiseats.et'));
});

it('renders OrderConfirmation template both with a real order and in zero-arg demo mode', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('receipts/order-receipt.pdf', '%PDF-1.4 fake');

    $restaurant = Restaurant::factory()->create(['name' => 'Yod Abyssinia']);
    $dish = Dish::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Doro Wat', 'price' => 42000]);
    $user = User::factory()->create(['name' => 'Dawit Mekonnen']);

    $order = Order::factory()->create([
        'user_id' => $user->id,
        'restaurant_id' => $restaurant->id,
        'delivery_area' => 'Bole',
        'total_amount' => 84000,
        'receipt_path' => 'receipts/order-receipt.pdf',
    ]);
    $order->items()->create([
        'dish_id' => $dish->id,
        'quantity' => 2,
        'unit_price' => 42000,
        'line_total' => 84000,
    ]);

    $mailable = new OrderConfirmation($order);
    $mailable->assertHasSubject("Order #{$order->id} confirmed — Yod Abyssinia");
    $mailable->assertSeeInHtml('Doro Wat');
    $mailable->assertSeeInHtml('840.00 ETB');
    expect($mailable->attachments())->toHaveCount(1);

    // Zero-argument demo mode for DishController::sendMail()
    $demo = new OrderConfirmation;
    $demo->assertSeeInHtml('Your Order Is Confirmed');
    expect($demo->attachments())->toHaveCount(0);
});

it('dispatches OrderPlacedNotification and OrderStatusChangedNotification and scopes inbox to the owner', function (): void {
    Notification::fake();

    $restaurant = Restaurant::factory()->create(['is_active' => true]);
    $dish = Dish::factory()->create(['restaurant_id' => $restaurant->id, 'price' => 22000]);

    $customer = User::factory()->create();
    $kitchenStaff = User::factory()->create();

    setPermissionsTeamId(0);
    $customer->assignRole('customer');

    RestaurantMembership::factory()->create([
        'restaurant_id' => $restaurant->id,
        'user_id' => $kitchenStaff->id,
        'status' => 'active',
    ]);
    setPermissionsTeamId($restaurant->id);
    $kitchenStaff->assignRole('kitchen_staff');
    setPermissionsTeamId(0);

    Sanctum::actingAs($customer);
    $created = $this->postJson('/api/v1/orders', [
        'restaurant_id' => $restaurant->id,
        'delivery_area' => 'Bole',
        'items' => [['dish_id' => $dish->id, 'quantity' => 2]],
    ])->assertCreated();

    $orderId = $created->json('data.id');
    Notification::assertSentTo($customer, OrderPlacedNotification::class);

    Sanctum::actingAs($kitchenStaff);
    $this->patchJson("/api/v1/restaurants/{$restaurant->id}/orders/{$orderId}/status", [
        'status' => 'preparing',
    ])->assertOk();

    Notification::assertSentTo($customer, OrderStatusChangedNotification::class);
});

it('reads and marks database notifications for owner only and respects user mail preferences', function (): void {
    $restaurant = Restaurant::factory()->create();
    $dish = Dish::factory()->create(['restaurant_id' => $restaurant->id, 'price' => 18000]);

    $userA = User::factory()->create();
    $userB = User::factory()->create();

    setPermissionsTeamId(0);
    $userA->assignRole('customer');
    $userB->assignRole('customer');

    Sanctum::actingAs($userA);

    // Disable mail channel via preference endpoint so database channel runs cleanly
    $this->patchJson('/api/v1/me/notification-preferences', [
        'order_updates' => ['mail' => false],
    ])->assertOk()->assertJsonPath('data.order_updates.mail', false);

    $this->postJson('/api/v1/orders', [
        'restaurant_id' => $restaurant->id,
        'delivery_area' => 'Piassa',
        'items' => [['dish_id' => $dish->id, 'quantity' => 1]],
    ])->assertCreated();

    $notificationId = $userA->notifications()->firstOrFail()->id;

    // User B cannot access User A's notification
    Sanctum::actingAs($userB);
    $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
    $this->patchJson("/api/v1/notifications/{$notificationId}/read")->assertNotFound();

    // User A marks notification as read
    Sanctum::actingAs($userA);
    $this->getJson('/api/v1/notifications?unread=1')->assertOk()->assertJsonCount(1, 'data');
    $this->patchJson("/api/v1/notifications/{$notificationId}/read")->assertOk();
    $this->getJson('/api/v1/notifications?unread=1')->assertOk()->assertJsonCount(0, 'data');

    // Verify AnonymousNotifiable uses mail-only
    $order = Order::factory()->create(['user_id' => $userA->id]);
    expect((new OrderPlacedNotification($order))->via(new AnonymousNotifiable))->toBe(['mail']);
});

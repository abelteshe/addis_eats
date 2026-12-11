# Assignment 07 — Atomic Order Placement & State Machine Transitions

- **Level:** Advanced
- **Target Files:**
  - `app/Enum/OrderStatus.php`
  - `app/Http/Controllers/Api/V1/OrderController.php`
  - `app/Http/Controllers/Api/V1/OrderStatusController.php`
  - `app/Actions/Orders/PlaceOrderAction.php` (new)
  - `app/Actions/Orders/TransitionOrderStatusAction.php` (new)

## Objective

Implement transactional, server-priced order creation and strict status transitions for the `OrderStatus` lifecycle (`placed → preparing → on_the_way → delivered`).

## Current Gaps in the Repo

- `OrderController.php` is currently a namespace-alias placeholder (`App\Domain\Order`, `new \DateTimeImmutable()`).
- `OrderStatusController.php` is an invokable placeholder calling `Dish::phone()`.
- `orders` and `order_items` tables/models do not exist yet, even though `App\Enum\OrderStatus` already defines `Placed`, `Preparing`, `OnTheWay`, and `Delivered`.

## Step-by-Step Tasks

1. **Create `Order` and `OrderItem` models & migrations:**
   - `orders`: `id`, `user_id` (FK), `restaurant_id` (FK), `status` (string, cast to `OrderStatus::class`), `delivery_area`, `total_amount` (unsigned integer santim), `timestamps`.
   - `order_items`: `id`, `order_id` (FK cascade), `dish_id` (FK restrict), `quantity` (unsigned small int), `unit_price` (unsigned integer santim snapshot), `line_total` (unsigned integer santim).
2. **Build `PlaceOrderAction` (`app/Actions/Orders/PlaceOrderAction.php`):**
   - Execute inside `DB::transaction(..., attempts: 3)`.
   - Lock and load requested dishes (`Dish::query()->whereKey($dishIds)->lockForUpdate()->get()`), verifying every dish belongs to the target `restaurant_id`.
   - Calculate `unit_price` and `total_amount` exclusively from database `dishes.price` (never trust totals sent by the client).
   - Set initial status to `OrderStatus::Placed`.
3. **Create a clean domain conflict exception (`app/Exceptions/DomainConflictException.php`):**
   - Register rendering in `bootstrap/app.php` as HTTP `409 Conflict` (`['error' => ['code' => ..., 'message' => ...]]`).
4. **Enforce `OrderStatus` transitions in `TransitionOrderStatusAction`:**
   - Add a `canTransitionTo(self $next): bool` helper on `App\Enum\OrderStatus`:
     - `Placed -> Preparing`
     - `Preparing -> OnTheWay`
     - `OnTheWay -> Delivered`
     - Reject backward or skipped transitions (e.g., `Placed -> Delivered` or `Delivered -> Preparing`) by throwing `DomainConflictException`.
   - Wire `OrderController` (`index`, `store`, `show`) and `OrderStatusController` (`__invoke`) cleanly to these Actions and `OrderPolicy`.

## Acceptance Criteria & Verification

- `POST /api/v1/orders` with dishes belonging to different restaurants throws `409 Conflict` and creates zero partial `orders` or `order_items` rows.
- Spoofing `"total_amount": 1` in the request payload is ignored; the stored `total_amount` equals the sum of DB `price * quantity`.
- Attempting to transition an order from `placed` directly to `delivered` returns `409 Conflict`.

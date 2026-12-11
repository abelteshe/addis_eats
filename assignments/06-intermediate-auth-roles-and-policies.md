# Assignment 06 — Role-Based Auth & Record Ownership Policies

- **Level:** Intermediate
- **Target Files:**
  - `routes/api.php`
  - `app/Models/User.php`
  - `app/Enum/UserRole.php` (new)
  - `app/Policies/DishPolicy.php` (new)
  - `app/Policies/OrderPolicy.php` (new)

## Objective

Secure write and user-owned endpoints using consistent token authentication, explicit role enums, and Laravel Authorization Policies.

## Current Gaps in the Repo

- `routes/api.php` mixes Sanctum (`/v1/user` via `auth:sanctum`) and JWT routes (`/v1/me` via `auth:api`), while `Route::apiResource('dishes', ...)` is completely unauthenticated (`auth:sanctum` wrapper is commented out).
- `User` has no role enum or ownership relationship to `Restaurant`.
- Any caller can currently create, modify, or delete any `Dish` or inspect `/v1/orders/{order}/status`.

## Step-by-Step Tasks

1. **Create `App\Enum\UserRole` and add role/restaurant ownership to `users`:**
   - Define `Customer = 'customer'`, `RestaurantOwner = 'restaurant_owner'`, and `Admin = 'admin'`.
   - Create a migration adding `'role'` (default `'customer'`) and nullable `foreignId('restaurant_id')` to `users`; cast `'role' => UserRole::class` on `User`.
   - Never include `'role'` in self-registration mass assignment (`register` always forces `UserRole::Customer` server-side).
2. **Unify protected route groups in `routes/api.php`:**
   - Remove the commented-out blocks in `routes/api.php`.
   - Keep public read routes (`GET /dishes`, `GET /restaurants`, `GET /health`) accessible, and protect all `POST`/`PATCH`/`DELETE` routes plus `GET /orders*` behind authentication middleware (`auth:sanctum` or your unified guard).
3. **Create and wire Policies:**
   ```bash
   php artisan make:policy DishPolicy --model=Dish --no-interaction
   php artisan make:policy OrderPolicy --no-interaction
   ```
   - `DishPolicy`: only `Admin` or a `RestaurantOwner` whose `user->restaurant_id === $dish->restaurant_id` can `create`, `update`, or `delete` that restaurant's dishes.
   - `OrderPolicy`: only `Admin`, the customer who placed the order (`$order->user_id === $user->id`), or the owning `RestaurantOwner` can `view` or update status.
   - Invoke `Gate::authorize(...)` inside thin controllers.
4. **Add `scopeVisibleTo(Builder $query, User $user)` for filtered index endpoints:**
   - Ensure `ListOrdersQuery` scopes index lists strictly by the authenticated user's role.

## Acceptance Criteria & Verification

- Unauthenticated `POST /api/v1/dishes` returns `401 Unauthorized`.
- A `Customer` attempting `PATCH /api/v1/dishes/{id}` or self-assigning `role=admin` during registration cannot gain privileges (`403 Forbidden` on dish mutation; new accounts remain `Customer`).
- Restaurant Owner A cannot modify Restaurant B's dishes (`403 Forbidden`).

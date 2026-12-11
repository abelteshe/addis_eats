# Assignment 02 — Complete `Restaurant` CRUD & Model Relationships

- **Level:** Beginner
- **Target Files:**
  - `database/migrations/2026_11_10_121356_create_restaurants_table.php`
  - `database/migrations/2026_11_12_124808_create_dishes_table.php`
  - `app/Models/Restaurant.php`
  - `app/Models/Dish.php`
  - `routes/api.php`

## Objective

Connect `Dish` records to `Restaurant` records at the database and Eloquent levels, and expose complete CRUD endpoints for restaurants.

## Current Gaps in the Repo

- `restaurants` table (`id`, `name`, `phone`) has no controller, FormRequest, Resource, or routes.
- `dishes` currently stores a plain nullable `string('restaurant')` instead of a foreign key `restaurant_id`.
- `Restaurant::dishes()` in `app/Models/Restaurant.php` is commented out, and `Dish.php` lacks `restaurant()` while containing a placeholder `phone()` method.

## Step-by-Step Tasks

1. **Add foreign key migration for `dishes.restaurant_id`:**
   - Generate a new migration:
     ```bash
     php artisan make:migration add_restaurant_id_to_dishes_table --no-interaction
     ```
   - Add a nullable `foreignId('restaurant_id')->nullable()->after('id')->constrained()->nullOnDelete()` (keeping backwards compatibility for existing seeded rows) plus an index.
   - Run `php artisan migrate`.
2. **Wire Eloquent models cleanly:**
   - Add `protected $fillable = ['name', 'phone'];` to `app/Models/Restaurant.php` and uncomment `public function dishes(): HasMany`.
   - Update `app/Models/Dish.php`:
     - Add `'restaurant_id'` to `$fillable`.
     - Add `public function restaurant(): BelongsTo`.
     - Remove the placeholder `phone()` method (and update `OrderStatusController` so nothing calls `Dish::phone()`).
3. **Create Restaurant API files via Artisan:**
   ```bash
   php artisan make:controller Api/V1/RestaurantController --api --no-interaction
   php artisan make:request StoreRestaurantRequest --no-interaction
   php artisan make:request UpdateRestaurantRequest --no-interaction
   php artisan make:resource RestaurantResource --no-interaction
   ```
4. **Implement CRUD & register routes:**
   - Implement `index`, `store`, `show`, `update`, and `destroy` in `RestaurantController` returning `RestaurantResource`.
   - Include `withCount('dishes')` in `RestaurantController::index()` and optional eager-loaded `dishes` in `show()`.
   - Register `Route::apiResource('restaurants', RestaurantController::class)->whereNumber('restaurant');` in `routes/api.php` under `v1`.

## Acceptance Criteria & Verification

- `php artisan migrate:fresh --seed` completes without foreign-key errors.
- `php artisan route:list --path=api/v1/restaurants` lists all 5 REST routes (`index`, `store`, `show`, `update`, `destroy`).
- `POST /api/v1/restaurants` returns `201 Created`, and `POST /api/v1/dishes` accepts a valid `restaurant_id` while rejecting an unknown `restaurant_id` with `422`.

# Assignment 01 — Clean Up & Paginate the Dishes Endpoint

- **Level:** Beginner
- **Target Files:**
  - `app/Http/Controllers/Api/V1/DishController.php`
  - `routes/api.php`
  - `app/Http/Resources/DishResource.php` (inspect & verify)

## Objective

Turn `DishController::index()` into a clean, safe, paginated API endpoint suitable for real API clients.

## Current Gaps in the Repo

In `app/Http/Controllers/Api/V1/DishController.php` (`index()`):
- Sensitive `Log::info(...)` and `Log::debug(...)` calls dump phone numbers (`0911234567`), all request headers (credentials), full request bodies, and `['password' => '']`.
- `echo Hash::make('test');` corrupts JSON output before returning `DishResource::collection(...)`.
- `$query->get()` returns the entire `dishes` table without pagination.
- Sorting is hardcoded to `orderBy('price')` and ignores `?sort=` and `?per_page=` documented in the method DocBlock.

## Step-by-Step Tasks

1. **Remove unsafe debug logs and `echo`:**
   - Delete all debug `Log::*` calls and `echo Hash::make('test');` from `DishController::index()`.
   - Remove unused `Illuminate\Support\Facades\Hash` and `Illuminate\Support\Facades\Log` imports if no longer needed.
2. **Add bounded pagination:**
   - Read `per_page` from the request and clamp it between `1` and `100` (default `15`):
     ```php
     $perPage = min(max($request->integer('per_page', 15), 1), 100);
     ```
   - Replace `$query->get()` with `$query->paginate($perPage)`.
3. **Add allowlisted sorting (`?sort=`):**
   - Allow sorting only on `['id', 'name', 'price', 'created_at']`.
   - Support leading `-` for descending (e.g., `?sort=-price`), defaulting to `price` ascending if invalid or omitted.
4. **Constrain route parameter cleanly:**
   - In `routes/api.php`, update `Route::apiResource('dishes', DishController::class)->whereNumber('dish');`.

## Acceptance Criteria & Verification

- `GET /api/v1/dishes?per_page=5&sort=-price` returns valid JSON (`200 OK`) with `data`, `links`, and `meta`.
- Searching the response body confirms no bcrypt hash text appears before `{`.
- Sending `?sort=password` falls back safely to default ordering without throwing an SQL column error.
- Requesting `/api/v1/dishes/abc` returns `404` instead of querying PostgreSQL/SQLite with a string ID.

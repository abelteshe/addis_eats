# Assignment 09 — Eliminate N+1 Queries, Targeted Caching & Observability

- **Level:** Expert
- **Target Files:**
  - `app/Providers/AppServiceProvider.php`
  - `app/Queries/ListDishesQuery.php`
  - `app/Queries/ListAreasQuery.php` (new)
  - `app/Observers/DishObserver.php` (new)
  - `app/Http/Middleware/RequestId.php` (new)
  - `app/Http/Controllers/Api/V1/AreasController.php`

## Objective

Protect the API against hidden N+1 queries, add Observer-invalidated caching to hot read endpoints, and attach structured correlation telemetry (`X-Request-Id`) and rate limits cleanly.

## Current Gaps in the Repo

- `AreasController` has scratch `var_dump()` / `echo` code (`index()`, `text()`) and is registered in `routes/api.php` as `AreasController::class` without an `__invoke()` method.
- No lazy-loading safeguard (`Model::preventLazyLoading()`) is configured to catch N+1 regressions during development and testing.
- Repeated read queries (`GET /api/v1/dishes`, `GET /api/areas`) hit the database on every request without targeted caching or invalidation hooks.
- No `X-Request-Id` correlation middleware or named `RateLimiter` for order creation exists.

## Step-by-Step Tasks

1. **Enable lazy-loading protection & enforce SQL query budgets:**
   - In `AppServiceProvider::boot()`, enable `Model::preventLazyLoading(! $this->app->isProduction());`.
   - Ensure `ListDishesQuery` uses selective eager loading (`->with(['restaurant:id,name,phone'])`) and `ListOrdersQuery` uses `->with(['user:id,name', 'restaurant:id,name', 'items.dish:id,name,price'])`.
   - Write a Pest test using `DB::enableQueryLog()` asserting `GET /api/v1/dishes?per_page=15` runs `<= 3` SQL queries.
2. **Add `Cache::flexible()` + Observer invalidation:**
   - Refactor `AreasController` into a clean invokable controller (`__invoke(ListAreasQuery $query)`) removing all `var_dump()`/`echo` demo code and duplicate `formatEtb` definitions (`FormatsEtb` trait already exists).
   - Cache default unfiltered page-1 dish/area listings via `Cache::flexible(...)` inside `ListDishesQuery` and `ListAreasQuery`.
   - Create `DishObserver` (`saved`, `deleted`) calling `Cache::forget(...)` and register `Dish::observe(DishObserver::class)` in `AppServiceProvider::boot()`.
3. **Add `X-Request-Id` middleware and named rate limiters:**
   - Create `app/Http/Middleware/RequestId.php` adding a ULID `X-Request-Id` header and `Context::add('request_id', $id)` to every API request/response.
   - Define `RateLimiter::for('orders', ...)` inside `AppServiceProvider::boot()` and apply `throttle:orders` to `POST /api/v1/orders`.

## Acceptance Criteria & Verification

- `GET /api/v1/dishes` and `GET /api/areas` run zero lazy loads (`preventLazyLoading()` enabled) and pass a `<= 3` SQL query count assertion.
- Creating or updating a `Dish` invalidates the cached area/dish list immediately (verified by a Pest test).
- Every `/api/v1/*` response includes an `X-Request-Id` header, and exceeding the `orders` rate limit returns `429 Too Many Requests`.

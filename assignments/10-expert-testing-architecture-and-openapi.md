# Assignment 10 — Full Pest Feature + Architecture Tests, Pint & OpenAPI Docs

- **Level:** Expert
- **Target Files:**
  - `tests/Feature/`
  - `tests/Architecture/ArchitectureTest.php` (new)
  - `openapi.yaml`
  - `composer.json` (`darkaonline/l5-swagger` / `dedoc/scramble`)

## Objective

Lock in long-term reliability with comprehensive Pest Feature & Architecture tests, consistent Laravel Pint code formatting, and living OpenAPI documentation.

## Current Gaps in the Repo

- Controllers like `DishController` and `AreasController` still lack end-to-end automated regression and architecture tests.
- Debug artifacts (`echo`, `var_dump`, raw `Log::debug($request->headers->all())`, `DB::` shortcuts) are not blocked automatically by test guardrails.
- `openapi.yaml` and `composer.json` doc packages (`darkaonline/l5-swagger`, `dedoc/scramble`) need verified alignment with actual V1 endpoints.

## Step-by-Step Tasks

1. **Build complete Pest Feature test coverage:**
   - `tests/Feature/Dishes/DishApiTest.php`: index filtering via `Dish::scopeFilter()`, bounded pagination, sorting allowlist, `422` validation, `201 Created`, `204 No Content`, and `404` JSON errors.
   - `tests/Feature/Restaurants/RestaurantApiTest.php`: CRUD + `dishes` relationship integrity.
   - `tests/Feature/Orders/OrderPlacementAndStatusTest.php`: authorization (`401`/`403`), server-computed totals, transaction rollback on conflict (`409`), state machine transitions, queued event assertions (`Queue::fake()`), and webhook idempotency.
2. **Add `tests/Architecture/ArchitectureTest.php`:**
   - Enforce `declare(strict_types=1);` in `App\Http\Controllers\Api\V1`, `App\Actions`, and `App\Queries`.
   - Forbid debugging helpers (`dd`, `dump`, `var_dump`, `ray`) across `App`.
   - Forbid direct `Illuminate\Support\Facades\DB`, `Storage`, `Cache`, and `Mail` usage inside `App\Http\Controllers\Api\V1` so every controller stays thin.
3. **Align formatting & OpenAPI documentation:**
   - Run Laravel Pint across modified PHP files (`vendor/bin/pint --dirty`).
   - Configure `dedoc/scramble` and/or `darkaonline/l5-swagger` annotations/routes and verify generated OpenAPI paths, query params, and error schemas match `openapi.yaml`.

## Acceptance Criteria & Verification

- `php artisan test --compact` passes all Feature, Unit, and Architecture tests cleanly against a fresh database.
- `vendor/bin/pint --test` reports zero style violations.
- Opening the configured API docs endpoint (e.g., `/docs/api` or `/api/documentation`) renders valid OpenAPI schemas for `Dishes`, `Restaurants`, and `Orders`.

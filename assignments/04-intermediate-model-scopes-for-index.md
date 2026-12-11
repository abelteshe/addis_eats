# Assignment 04 — Move `index()` Filters into Eloquent Model Scopes

- **Level:** Intermediate
- **Target Files:**
  - `app/Models/Dish.php`
  - `app/Models/Restaurant.php`
  - `app/Http/Requests/IndexDishRequest.php` (new)
  - `app/Http/Controllers/Api/V1/DishController.php`

## Objective

Refactor inline `->when(...)` filtering out of controllers and into reusable Eloquent Model Scopes paired with validated query-filter FormRequests.

## Current Gaps in the Repo

- `DishController::index()` currently contains three inline `$query->when(...)` closures checking `area`, `max_price`, and `fasting`.
- Unvalidated query parameters (like `?max_price=not-a-number` or `?fasting=maybe`) silently cast in PHP instead of returning clean `422` validation errors.
- Filter logic in the controller cannot be reused in exports, tests, or other endpoints.

## Step-by-Step Tasks

1. **Add Eloquent local scopes to `app/Models/Dish.php`:**
   ```php
   public function scopeInArea(Builder $query, string $area): void
   {
       $query->where('area', $area);
   }

   public function scopeMaxPrice(Builder $query, int $maxSantim): void
   {
       $query->where('price', '<=', $maxSantim);
   }

   public function scopeFastingOnly(Builder $query): void
   {
       $query->where('is_fasting', true);
   }

   public function scopeSearch(Builder $query, string $term): void
   {
       $escaped = '%' . addcslashes(trim($term), '%_\\') . '%';
       $query->where('name', 'like', $escaped);
   }

   /**
    * @param  array{area?: string|null, max_price?: int|null, fasting?: bool|null, search?: string|null}  $filters
    */
   public function scopeFilter(Builder $query, array $filters): void
   {
       $query
           ->when(! empty($filters['area']), fn (Builder $q) => $q->inArea((string) $filters['area']))
           ->when(isset($filters['max_price']), fn (Builder $q) => $q->maxPrice((int) $filters['max_price']))
           ->when(! empty($filters['fasting']), fn (Builder $q) => $q->fastingOnly())
           ->when(! empty($filters['search']), fn (Builder $q) => $q->search((string) $filters['search']));
   }
   ```
2. **Create `IndexDishRequest`:**
   ```bash
   php artisan make:request IndexDishRequest --no-interaction
   ```
   - Validate `area` (`nullable|string|max:120`), `max_price` (`nullable|integer|min:1`), `fasting` (`nullable|boolean`), `search` (`nullable|string|max:100`), `sort` (`nullable|string`), and `per_page` (`nullable|integer|min:1|max:100`).
   - Expose a clean `filters(): array` helper returning normalized values.
3. **Modify `DishController::index()`:**
   - Replace the `->when(...)` chain with `Dish::query()->filter($request->filters())`.
4. **Apply the same pattern to `Restaurant`:**
   - Add `Restaurant::scopeSearch(Builder $query, string $term)` so `GET /api/v1/restaurants?search=Habesha` works without controller query conditionals.

## Acceptance Criteria & Verification

- `DishController::index()` contains zero direct `->where(...)` or `->when(...)` calls for filtering.
- `GET /api/v1/dishes?area=Kazanchis&max_price=20000&fasting=1` filters accurately using `Dish::scopeFilter()`.
- `GET /api/v1/dishes?max_price=-5` returns `422 Unprocessable Entity`.
- Direct unit/feature calls like `Dish::query()->filter(['fasting' => true])->get()` work independently of HTTP requests.

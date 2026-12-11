# Assignment 05 — Refactor Fat Controllers to Thin Level (`Queries/` & `Actions/`)

- **Level:** Intermediate
- **Target Files:**
  - `app/Http/Controllers/Api/V1/DishController.php`
  - `app/Http/Controllers/Api/V1/RestaurantController.php`
  - `app/Queries/ListDishesQuery.php` (new)
  - `app/Actions/Dishes/CreateDishAction.php` (new)
  - `app/Actions/Dishes/UpdateDishAction.php` (new)

## Objective

Adopt the Thin Controller architecture cleanly: HTTP controllers handle authorization and response formatting only, while `Queries/` own read pipelines and `Actions/` own write operations.

## Current Gaps in the Repo

- `DishController` still orchestrates sorting, pagination, eager loading, and Eloquent writes directly.
- As requirements grow (soft deletes, audit logging, multi-table updates), keeping business logic in controllers leads to duplicated code across `Api/V1` endpoints.

## Step-by-Step Tasks

1. **Create a shared sorting/pagination helper (`app/Support/ApiQuery.php`):**
   - Implement `ApiQuery::applySort(Builder $query, Request $request, array $allowed, string $default)` and `ApiQuery::perPage(Request $request, int $default = 15, int $max = 100)`.
2. **Extract the read query into `app/Queries/ListDishesQuery.php`:**
   - Accept `IndexDishRequest $request`.
   - Build `Dish::query()->with('restaurant:id,name,phone')->filter($request->filters())`.
   - Apply `ApiQuery::applySort(...)` and `paginate(ApiQuery::perPage($request))`.
3. **Extract mutations into Action classes:**
   ```bash
   php artisan make:class Actions/Dishes/CreateDishAction --no-interaction
   php artisan make:class Actions/Dishes/UpdateDishAction --no-interaction
   ```
   - Wrap multi-step persistence inside `DB::transaction(...)` inside each Action, returning `$dish->load('restaurant')`.
4. **Slim `DishController` (and `RestaurantController`) to 2–4 lines per method:**
   ```php
   public function index(IndexDishRequest $request, ListDishesQuery $query): AnonymousResourceCollection
   {
       return DishResource::collection($query->execute($request));
   }

   public function store(StoreDishRequest $request, CreateDishAction $action): JsonResponse
   {
       $dish = $action->execute($request->validated());

       return ApiResponse::created(new DishResource($dish), route('v1.dishes.show', $dish));
   }
   ```

## Acceptance Criteria & Verification

- Every controller method in `DishController` and `RestaurantController` delegates reads to `App\Queries\*` and writes to `App\Actions\*`.
- Zero `->where(...)`, `->paginate(...)`, or `DB::transaction(...)` calls remain inside `DishController` or `RestaurantController`.
- `GET`, `POST`, `PATCH`, and `DELETE` on `/api/v1/dishes` behave identically to Assignment 03–04.

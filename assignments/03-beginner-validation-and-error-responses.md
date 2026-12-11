# Assignment 03 — Strict Validation, Input Normalization & Unified JSON Errors

- **Level:** Beginner
- **Target Files:**
  - `app/Http/Requests/StoreDishRequest.php`
  - `app/Http/Requests/UpdateDishRequest.php` (new)
  - `app/Http/Controllers/Api/V1/DishController.php`
  - `app/Http/Responses/ApiResponse.php`
  - `bootstrap/app.php`

## Objective

Eliminate inconsistent controller responses and ensure every invalid input or missing resource returns uniform JSON payloads.

## Current Gaps in the Repo

In `app/Http/Controllers/Api/V1/DishController.php`:
- `update()` takes raw `Request $request` with `$request->only([...])` (no validation rules!), returns raw `$dish` instead of `DishResource`, and leaves dead unreachable code (`return response()->json(..., 201)`).
- `destroy()` returns a JSON body alongside HTTP `204` (`204 No Content` must have an empty body per HTTP spec).
- Missing `UpdateDishRequest` means `PUT/PATCH /api/v1/dishes/{dish}` accepts negative prices or empty names.

## Step-by-Step Tasks

1. **Normalize input before validation in `StoreDishRequest`:**
   - Implement `prepareForValidation()` to `trim()` `name` and `area` and cast numeric `price` values safely.
   - Validate `'restaurant_id' => ['nullable', 'integer', 'exists:restaurants,id']`, `'price' => ['required', 'integer', 'min:100']` (santim), and `'is_fasting' => ['sometimes', 'boolean']`.
2. **Create and apply `UpdateDishRequest`:**
   ```bash
   php artisan make:request UpdateDishRequest --no-interaction
   ```
   - Use `'sometimes', 'required'` rules matching `StoreDishRequest`, plus the same `prepareForValidation()` normalization.
   - Inject `UpdateDishRequest` into `DishController::update()`, remove the dead `return` block, and return `new DishResource($dish->fresh())`.
3. **Fix `DishController::destroy()`:**
   - Replace `return response()->json([...], 204)` with `return response()->noContent();`.
4. **Standardize JSON error formatting in `bootstrap/app.php`:**
   - Configure `$exceptions->shouldRenderJsonWhen(...)` for `api/*` paths.
   - Map `ModelNotFoundException` / `NotFoundHttpException` (`404`) and `ValidationException` (`422`) to `ApiResponse`-compatible JSON envelopes (`message`, `code`, `errors`).

## Acceptance Criteria & Verification

- `PATCH /api/v1/dishes/{id}` with `{"price": -50}` returns `422 Unprocessable Entity` with field errors.
- `PATCH /api/v1/dishes/{id}` with `{"name": "  Beyaynetu  "}` saves trimmed `"Beyaynetu"` and returns `DishResource`.
- `DELETE /api/v1/dishes/{id}` returns status `204` with an empty response body.
- `GET /api/v1/dishes/99999` returns JSON `404` (`Accept: application/json` optional for `/api/*`).

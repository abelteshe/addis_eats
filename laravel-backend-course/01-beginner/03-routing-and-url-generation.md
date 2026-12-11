# Chapter 1.3 — Routing & URL Generation

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/02-request-lifecycle-and-service-providers.md](./02-request-lifecycle-and-service-providers.md)  
> **Laravel Topics Covered:** Routing, URL Generation  
> **Campus Stage:** Feeds [Stage 2 — Department Management](../05-campus-project/stage-02-department-management.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain how Laravel's `Router` compiles, matches, and dispatches routes—and why route order and `route:cache` matter.
2. Design clean REST routes using `Route::prefix`, `Route::name`, `Route::apiResource`, shallow nested resources, and regular-expression parameter constraints (`whereNumber`, `whereAlphaNumeric`, `whereIn`).
3. Configure **Implicit**, **Custom-Key**, and **Scoped** Route Model Binding (including `missing()` handlers).
4. Generate deterministic URIs, `Location` headers, and HMAC-signed temporary URLs (`URL::temporarySignedRoute`) without hardcoding strings.

---

## 1. What It Is & Why It Exists

### 1.1 Routing & URL Generation

**Routing** is the dispatcher that maps an incoming `(HTTP Method, URI Path)` pair to an executable handler (controller method, invokable class, or closure) while extracting path parameters and attaching route-specific middleware.

**URL Generation** is the inverse operation: converting a **route name** and model/parameters back into a canonical, properly encoded URL (`route('v1.departments.show', $department)`).

### 1.2 Why They Exist & Problem They Solve

Without centralized routing and named URL generation:
- Changing a URI path (`/api/v1/departments/{id}` -> `/api/v1/departments/{code}`) breaks every hardcoded `Location` header, email link, and pagination link across the codebase.
- Controllers become polluted with manual `preg_match` URI parsing and boilerplate `Department::findOrFail($id)` queries.
- Overlapping paths (e.g., `/courses/available` declared *after* `/courses/{course}`) silently fail to match.

### 1.3 How Routing Works Internally

1. **Registration (`bootstrap/app.php`):** `->withRouting(web: ..., api: ...)` loads `routes/web.php` (with `web` middleware: sessions, cookies, CSRF) and `routes/api.php` (automatically prefixed with `/api` and assigned the stateless `api` middleware group).
2. **RouteCollection Compilation:** Laravel compiles registered routes into regex patterns grouped by HTTP method inside `Illuminate\Routing\RouteCollection`. Routes are evaluated **top-to-bottom**—the first matching route wins!
3. **Route Caching (`php artisan route:cache`):** In production, Laravel serializes the compiled `RouteCollection` to `bootstrap/cache/routes-v7.php`, cutting route boot time on large APIs dramatically. **Crucial constraint:** PHP closures cannot be serialized—any closure route in `routes/api.php` or `routes/web.php` causes `route:cache` to crash with `Unable to prepare route for serialization`. Always point routes to Controller classes!
4. **SubstituteBindings Middleware & Route Model Binding:** During route middleware execution, `Illuminate\Routing\Middleware\SubstituteBindings` inspects the controller method's type hints via Reflection (`Department $department`). It queries Eloquent automatically—or throws `ModelNotFoundException` (`404`) if missing—before your controller method even runs.

```mermaid
flowchart LR
    Req["Incoming: GET /api/v1/departments/cs"] --> Match["RouteCollection Regex Match"]
    Match -->|No Match| NotFound["404 Not Found"]
    Match -->|Matches {department:code}| Bind["SubstituteBindings Middleware"]
    Bind -->|Department::where('code', 'cs')->firstOrFail| Found{"Record Exists?"}
    Found -->|No| Model404["ModelNotFoundException -> 404 JSON"]
    Found -->|Yes| Ctrl["DepartmentController::show(Department $department)"]
```

### 1.4 Real-World Analogy

Think of the **Campus Switchboard & Directory**:
- **Routing** is the switchboard operator looking up an incoming request (`POST /api/v1/departments`) and connecting it to the right office (`DepartmentController@store`)—only if the extension number passes format rules (`whereNumber('id')`).
- **Route Model Binding** is an assistant who fetches the physical department folder from the archive before handing the call to the clerk—or immediately replies *"404: No such department"* without wasting the clerk's time.
- **Named URL Generation (`route()`)** is calling someone by their **role title** (`v1.departments.show`) rather than memorizing their room number—if the office moves from Room 101 to Room 204, everyone calling the role title still reaches the right door.

---

## 2. Routing Features & URL Generation Patterns

### 2.1 Verbs, Parameters, Constraints, and Ordering

```php
<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\CourseController;
use Illuminate\Support\Facades\Route;

// 1. Static routes MUST appear BEFORE dynamic {course} wildcards
Route::get('/courses/available', [CourseController::class, 'available'])
    ->name('courses.available');

// 2. Parameter constraints reject invalid formats at the router
Route::get('/courses/{course}', [CourseController::class, 'show'])
    ->whereNumber('course')
    ->name('courses.show');

// 3. Optional parameter (always provide a default in the handler)
Route::get('/terms/{term?}/summary', [CourseController::class, 'termSummary'])
    ->whereAlphaNumeric('term')
    ->name('terms.summary');
```

Common constraints: `whereNumber('id')`, `whereAlpha('code')`, `whereAlphaNumeric('slug')`, `whereUuid('uuid')`, `whereIn('role', ['student', 'lecturer'])`.

### 2.2 Resource Routes & Shallow Nesting

`Route::apiResource()` registers the 5 RESTful API actions (omitting HTML `create` and `edit` form routes):

| Verb | URI | Action | Route Name |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/departments` | `index` | `v1.departments.index` |
| `POST` | `/api/v1/departments` | `store` | `v1.departments.store` |
| `GET` | `/api/v1/departments/{department}` | `show` | `v1.departments.show` |
| `PUT/PATCH` | `/api/v1/departments/{department}` | `update` | `v1.departments.update` |
| `DELETE` | `/api/v1/departments/{department}` | `destroy` | `v1.departments.destroy` |

For nested resources, use **`->shallow()`** so creation/listing happen under the parent while single-item operations use the child's unique ID directly:

```php
Route::apiResource('departments.courses', DepartmentCourseController::class)->shallow();
// Produces:
// GET/POST   /departments/{department}/courses
// GET/PATCH/DELETE /courses/{course}  (instead of /departments/{department}/courses/{course})
```

### 2.3 Route Model Binding (Implicit, Custom Keys, Scoped)

```php
// 1. Implicit binding by primary key (id)
Route::get('/departments/{department}', [DepartmentController::class, 'show']);

// 2. Custom key binding (e.g., lookup by department code: /departments/CS)
Route::get('/departments/{department:code}', [DepartmentController::class, 'show']);

// 3. Scoped binding: Laravel automatically verifies $course->department_id === $department->id!
//    If course 99 belongs to MATH, /departments/CS/courses/99 returns 404 automatically.
Route::get('/departments/{department:code}/courses/{course:code}', [DepartmentCourseController::class, 'show'])
    ->scopeBindings();
```

### 2.4 URL Generation & Signed URLs

```php
use Illuminate\Support\Facades\URL;

// 1. Named route URL (automatically picks up APP_URL scheme/host and /api/v1 prefix)
$url = route('v1.departments.show', ['department' => $department]);
// -> "https://api.campus.edu/api/v1/departments/4"

// 2. Relative path only (useful for Location headers)
$path = route('v1.departments.show', ['department' => $department], absolute: false);
// -> "/api/v1/departments/4"

// 3. Temporary HMAC-signed URL (e.g., private syllabus download valid for 15 minutes)
$downloadUrl = URL::temporarySignedRoute(
    name: 'v1.courses.syllabus.download',
    expiration: now()->addMinutes(15),
    parameters: ['course' => $course->id],
);
// Verifiable via ->middleware('signed') or $request->hasValidSignature()
```

Signed URLs append `?expires=...&signature=<HMAC-SHA256>` computed using `APP_KEY`. Modifying any query parameter or waiting past expiration invalidates the signature (`403 Forbidden`).

---

## 3. Standalone Example (Routing & Signed URL Verification)

Test route resolution and signed URL generation directly in `routes/api.php` using a small invokable controller (so `php artisan route:cache` succeeds!):

### 3.1 Commands & Files

```bash
php artisan make:controller Api/PingController --invokable
php artisan make:controller Api/VerifyBadgeController --invokable
```

**`app/Http/Controllers/Api/PingController.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\URL;

final class PingController
{
    public function __invoke(string $code): JsonResponse
    {
        $signed = URL::temporarySignedRoute(
            name: 'api.badge.verify',
            expiration: now()->addMinutes(5),
            parameters: ['code' => $code],
        );

        return response()->json([
            'code' => strtoupper($code),
            'verify_url' => $signed,
        ]);
    }
}
```

**`app/Http/Controllers/Api/VerifyBadgeController.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class VerifyBadgeController
{
    public function __invoke(Request $request, string $code): JsonResponse
    {
        return response()->json([
            'verified' => true,
            'code' => strtoupper($code),
            'valid_signature' => $request->hasValidSignature(),
        ]);
    }
}
```

**`routes/api.php`:**
```php
use App\Http\Controllers\Api\PingController;
use App\Http\Controllers\Api\VerifyBadgeController;
use Illuminate\Support\Facades\Route;

Route::get('/ping/{code}', PingController::class)
    ->whereAlphaNumeric('code')
    ->name('api.ping');

Route::get('/badge/{code}/verify', VerifyBadgeController::class)
    ->middleware('signed')
    ->name('api.badge.verify');
```

### 3.2 Terminal Verification

```bash
php artisan route:list --path=api
php artisan route:cache
php artisan route:clear
curl -i -H "Accept: application/json" http://127.0.0.1:8000/api/ping/cs301
# Call the returned verify_url (200 OK); tamper with ?code or signature -> 403 Forbidden
```

---

## 4. Applying It to the Campus Course Management System

In `routes/api.php`, organize Campus endpoints under an explicit `/api/v1` prefix and `v1.` route name prefix (prepared for Stage 2 and beyond):

```php
<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function (): void {
    Route::get('/health', HealthController::class)->name('health');

    Route::apiResource('departments', DepartmentController::class)
        ->whereNumber('department');
});
```

### Step-by-Step Execution Trace (`GET /api/v1/departments/4`)

1. Client calls `GET /api/v1/departments/4` with `Accept: application/json`.
2. `bootstrap/app.php` routes `/api/*` through `routes/api.php`, prepending `/api` automatically.
3. Router matches `/api/v1/departments/{department}` (`v1.departments.show`), verifies `4` satisfies `whereNumber('department')` (`abc` immediately returns `404` without hitting PostgreSQL!).
4. `SubstituteBindings` queries `Department::findOrFail(4)`.
5. `DepartmentController::show(Department $department)` executes and returns `200 OK` JSON (and can generate self-links via `route('v1.departments.show', $department)`).

---

## 5. Connections to Other Laravel Features

- **Middleware (Chapter 1.4):** Middleware attaches cleanly to route groups (`Route::middleware(['auth:sanctum', 'throttle:api'])->group(...)`) and `SubstituteBindings` itself is a route middleware!
- **Controllers & Responses (Chapter 1.6):** `Location` headers on `201 Created` responses should always use `route(...)`.
- **File Storage (Chapter 3.8):** Private course syllabi stored on local/S3 disks can be exposed safely via `URL::temporarySignedRoute`.
- **Deployment (Chapter 4.9):** Production deploys run `php artisan route:cache`—only controller-based routes (zero closures!) survive caching.

---

## 6. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Declaring `/courses/available` *after* `/courses/{course}` | `{course}` greedily matches `"available"`, failing with `404` or `TypeError`. | Always place static segments *above* wildcard parameters (or constrain `{course}` with `->whereNumber('course')`). |
| Leaving closures in `routes/api.php` | `php artisan route:cache` crashes during production build/deploy. | Refactor closures (even `/health`) into invokable controllers (`HealthController::class`). |
| Hardcoding URLs like `"/api/v1/courses/{$id}"` | Breaks silently if version changes to `/v2/` or domain changes. | Always use `route('v1.courses.show', $course)`. |
| Forgetting `->scopeBindings()` on nested routes | `/departments/1/courses/99` returns `200` even if course `99` belongs to department `2`! | Use `->scopeBindings()` (or custom model key bindings `{department}/{course:id}`) on parent–child routes. |

---

## 7. Best Practices & Security

- **Always constrain route parameters** (`whereNumber`, `whereUuid`, `whereAlphaNumeric`) so malformed IDs fail fast at the router without opening database queries.
- **Keep `signed` URL expirations short** (5–15 minutes) and never use signed URLs as a replacement for authentication when user-specific authorization is required (`signed` proves integrity + expiry, not user identity!).
- **Inspect `php artisan route:list --path=api`** after every route edit to verify names, prefixes, and attached middleware.

---

## 8. Exercises

1. **Ordering & Constraints:** Define `/courses/archived` and `/courses/{course}` in `routes/api.php` using `whereNumber('course')`. Prove with `curl` that `/api/courses/archived` hits the archived handler while `/api/courses/abc` returns `404`.
2. **Route Cache Proof:** Add a closure route temporarily, run `php artisan route:cache` to observe the serialization error, convert it to an invokable controller, and verify `php artisan route:cache` succeeds (then `route:clear`).
3. **Signed URL Tamper Test:** Request `/api/ping/cs301`, copy `verify_url`, modify one character in `code` or `signature`, and verify Laravel rejects it with `403 Forbidden`.

---

## 9. Assessment Questions & Answers

**Q1. Why does `php artisan route:cache` fail if `routes/api.php` contains a Closure route?**  
> **Answer:** `route:cache` serializes compiled `RouteCollection` definitions to `bootstrap/cache/routes-v7.php`. PHP cannot serialize anonymous closures (`Closure`), so every route in production applications must point to a controller class/method or invokable controller.

**Q2. What happens when a client calls `GET /api/v1/departments/abc` if the route uses `->whereNumber('department')`?**  
> **Answer:** The router rejects `'abc'` at regex matching time and returns `404 Not Found` immediately without executing `SubstituteBindings` or querying PostgreSQL.

**Q3. What security/integrity bug does `->scopeBindings()` prevent on nested routes like `/departments/{department}/courses/{course}`?**  
> **Answer:** Without `scopeBindings()`, Laravel fetches `$course` independently by primary key, allowing `/departments/1/courses/99` to succeed even if course `99` belongs to department `2`. `scopeBindings()` enforces the parent–child Eloquent relationship and returns `404` on mismatch.

**Q4. Does `->middleware('signed')` authenticate who is calling the endpoint?**  
> **Answer:** No. Signed URLs prove that the URL parameters and `expires` timestamp were generated using the app's `APP_KEY` and have not been tampered with or expired. Any user holding the URL can call it unless paired with authentication/authorization.

**Q5. Why prefer `->shallow()` on nested `Route::apiResource('departments.courses', ...)`?**  
> **Answer:** Listing and creating (`index`, `store`) need the parent department ID in the path (`/departments/{department}/courses`), whereas reading, updating, or deleting an existing course (`show`, `update`, `destroy`) already uniquely identifies the course by `{course}` (`/courses/{course}`).

---

## Official References

- [Laravel 13.x Documentation — Routing](https://laravel.com/docs/13.x/routing)
- [Laravel 13.x Documentation — URL Generation](https://laravel.com/docs/13.x/urls)

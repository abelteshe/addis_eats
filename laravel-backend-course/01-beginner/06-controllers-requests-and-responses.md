# Chapter 1.6 — Controllers, Requests, and Responses

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/05-protection-and-sessions.md](./05-protection-and-sessions.md)  
> **Laravel Topics Covered:** Controllers, Requests, Responses  
> **Campus Stage:** [Stage 2 — Department Management](../05-campus-project/stage-02-department-management.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Organize API controllers cleanly into versioned namespaces (`App\Http\Controllers\Api\V1\`) using resource (`--api`) and single-action (`--invokable`) patterns.
2. Keep controllers thin by separating HTTP parsing/response formatting from domain rules.
3. Read query parameters and JSON payloads safely using typed `Request` accessors (`integer()`, `string()`, `boolean()`, `enum()`) and strict **sort/filter whitelists**.
4. Return standardized JSON envelopes (`ApiResponse`), accurate status codes (`200`, `201` + `Location`, `204`), and streamed/file responses.

---

## 1. Controllers, Requests & Responses

### 1.1 What They Are & Why They Exist

- **Controller:** The HTTP adapter layer sitting between routing/middleware and your domain logic. It accepts a `Request`, invokes validation/authorization/services, and returns a `Response`.
- **Request (`Illuminate\Http\Request`):** Wraps Symfony's `Request`, exposing route parameters, query strings, JSON bodies, headers, cookies, files, and the authenticated `User`.
- **Response (`Illuminate\Http\Response` / `JsonResponse`):** Encapsulates the HTTP status code, headers, and serialized body returned to the client.

Without clean controller boundaries, routing files become unreadable monoliths and controllers bloat into 500-line "god classes" mixing SQL queries, validation, email sending, and JSON formatting.

### 1.2 How It Works Internally

1. **Controller Resolution:** When `Router` dispatches a route (`[DepartmentController::class, 'store']`), Laravel's `ControllerDispatcher` asks the **Service Container** to instantiate `DepartmentController` (resolving constructor dependencies automatically) and calls `resolveMethodDependencies()` via Reflection to inject `Request` / `FormRequest` and route-bound Eloquent models (`Department $department`).
2. **Input Merging & Precedence:** `$request->input('key')` checks the parsed JSON body (`json_decode($request->getContent(), true)` when `Content-Type: application/json`), then `POST` form data, then query-string parameters. Use `$request->query('key')` when reading strictly from the URL query string!
3. **Response Conversion:** Returning an array, `JsonResource`, or `Collection` from a controller automatically triggers Laravel's `Router::toResponse()`, wrapping it into a `Symfony\Component\HttpFoundation\JsonResponse` with `Content-Type: application/json`. Explicit `ApiResponse` / `response()->json(..., 201)` gives you exact control over status codes and headers.

### 1.3 Real-World Analogy

Think of a **Campus Department Secretary**:
- The **Request** is the standardized application form handed across the desk. The secretary reads typed fields carefully (`credits` as an integer, `code` as uppercase string) and rejects unapproved sort columns before touching the filing cabinet.
- **Thin Controller** means the secretary does *not* personally audit university budgets or print diplomas—they hand the verified form to the right specialist (**Service/Action**) and format a consistent stamped receipt (**Response**).

---

## 2. Controller Organization & Patterns

```text
app/Http/Controllers/
└── Api/
    └── V1/
        ├── HealthController.php            # --invokable (single action)
        ├── DepartmentController.php        # --api (5 REST methods)
        ├── CourseController.php            # --api
        └── StudentRegistrationController.php
```

### Three Controller Types in Practice

1. **API Resource Controller (`php artisan make:controller Api/V1/DepartmentController --api`):** Provides `index`, `store`, `show`, `update`, `destroy` (omitting HTML `create`/`edit`).
2. **Single-Action Invokable Controller (`php artisan make:controller Api/V1/AssignLecturerController --invokable`):** Implements `__invoke()`. Ideal for non-CRUD domain actions (`POST /courses/{course}/lecturers`, `POST /auth/login`).
3. **Nested Resource Controller:** Handles child collections cleanly (`DepartmentCourseController` with `--shallow`).

---

## 3. Reading Requests Safely

### 3.1 Typed Request Accessors

Never assume raw `$request->all()` has safe types (`?per_page=abc` or `?active=false` arrives as strings in query strings!):

```php
$search  = $request->string('search')->trim()->toString(); // '' if missing
$perPage = min(max($request->integer('per_page', 15), 1), 100); // clamped [1..100]
$active  = $request->boolean('active');                    // converts 'true','1','on' -> true
$role    = $request->enum('role', UserRole::class);        // ?UserRole (null if absent/invalid)
```

### 3.2 Whitelisting Sort & Filter Inputs (Preventing SQL Injection)

Passing `$request->query('sort')` straight into `->orderBy($sort)` allows attackers to sort by sensitive columns (`password`) or inject SQL expressions if combined with `orderByRaw()`. Always map against an explicit **whitelist**:

```php
private const SORTABLE_COLUMNS = ['code', 'name', 'created_at'];

$rawSort = $request->string('sort', 'code')->toString();
$direction = str_starts_with($rawSort, '-') ? 'desc' : 'asc';
$column = ltrim($rawSort, '-');

if (! in_array($column, self::SORTABLE_COLUMNS, true)) {
    $column = 'code';
}

$query->orderBy($column, $direction);
```

---

## 4. Standardized Responses (`ApiResponse`) & File Downloads

### 4.1 One Consistent JSON Envelope

Create a lightweight response helper (`app/Http/Responses/ApiResponse.php`) so every controller returns predictable JSON shapes:

```php
<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class ApiResponse
{
    public static function success(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        return response()->json(['data' => $data], $status, $headers);
    }

    public static function created(mixed $data, ?string $location = null): JsonResponse
    {
        $headers = $location !== null ? ['Location' => $location] : [];

        return self::success($data, 201, $headers);
    }

    public static function noContent(): Response
    {
        return response()->noContent(); // 204 with empty body
    }

    public static function error(string $code, string $message, int $status, array $errors = []): JsonResponse
    {
        $payload = [
            'error' => [
                'code'    => $code,
                'message' => $message,
            ],
        ];

        if ($errors !== []) {
            $payload['error']['details'] = $errors;
        }

        return response()->json($payload, $status);
    }
}
```

### 4.2 Streaming & File Responses (No-Memory-Spike Downloads)

When returning generated CSV rosters or stored PDFs:

```php
// Stream large exports without loading 100,000 rows into RAM
return response()->streamDownload(function () use ($rows): void {
    $handle = fopen('php://output', 'w');
    fputcsv($handle, ['Student Number', 'Name']);
    foreach ($rows as $row) {
        fputcsv($handle, [$row->student_number, $row->user->name]);
    }
    fclose($handle);
}, 'course-roster.csv', ['Content-Type' => 'text/csv']);
```

---

## 5. Standalone Example: Invokable Query Inspector

Create a small controller demonstrating typed query parsing, sort whitelisting, and `ApiResponse`:

```bash
php artisan make:controller Api/V1/EchoQueryController --invokable
```

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EchoQueryController
{
    private const ALLOWED_SORTS = ['code', 'credits'];

    public function __invoke(Request $request): JsonResponse
    {
        $sort = $request->string('sort', 'code')->toString();
        $dir = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $col = ltrim($sort, '-');

        return ApiResponse::success([
            'per_page' => min(max($request->integer('per_page', 15), 1), 100),
            'active'   => $request->boolean('active', true),
            'sort_by'  => in_array($col, self::ALLOWED_SORTS, true) ? $col : 'code',
            'sort_dir' => $dir,
        ]);
    }
}
```

Test with `curl`:
```bash
curl -s "http://127.0.0.1:8000/api/v1/echo-query?per_page=999&active=false&sort=-credits"
# {"data":{"per_page":100,"active":false,"sort_by":"credits","sort_dir":"desc"}}
```

---

## 6. Applying It to the Campus Course Management System

In **Stage 2**, `DepartmentController` handles department listing, creation (`201` + `Location`), lookup (`200`), update (`200`), and deletion (`204`):

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Responses\ApiResponse;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class DepartmentController
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $departments = Department::query()->orderBy('code')->paginate($perPage);

        return response()->json($departments);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code'        => ['required', 'string', 'max:16', 'unique:departments,code'],
            'name'        => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
        ]);

        $department = Department::create([
            'code'        => strtoupper(trim($validated['code'])),
            'name'        => trim($validated['name']),
            'description' => $validated['description'] ?? null,
        ]);

        return ApiResponse::created(
            data: $department,
            location: route('v1.departments.show', $department, absolute: false),
        );
    }

    public function show(Department $department): JsonResponse
    {
        return ApiResponse::success($department);
    }

    public function update(Request $request, Department $department): JsonResponse
    {
        $validated = $request->validate([
            'name'        => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
        ]);

        $department->update($validated);

        return ApiResponse::success($department->fresh());
    }

    public function destroy(Department $department): Response
    {
        $department->delete();

        return ApiResponse::noContent();
    }
}
```

*(Note: In Chapter 1.8 & 1.13 we extract `$request->validate()` into dedicated `FormRequest` classes and replace raw `$department` serialization with `DepartmentResource`!)*

---

## 7. Connections to Other Laravel Features

- **Validation (Chapter 1.8):** Dedicated `FormRequest` classes replace inline `$request->validate()` so controllers stay under ~15 lines per method.
- **Pagination & Query Builder (Chapter 1.10):** `index()` methods pair clamped `$perPage` with `paginate()` / `cursorPaginate()` and local query scopes.
- **API Resources (Chapter 1.13):** Never expose raw Eloquent models directly in production APIs—wrap `$department` inside `DepartmentResource`.
- **Service Container & Actions (Chapters 4.1–4.2):** Multi-step operations (like enrolling a student inside a DB transaction) move out of controllers into Action/Service classes.

---

## 8. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Using `$request->all()` inside `Model::create($request->all())` | Allows **Mass Assignment** if `$fillable` is misconfigured or extra columns (`is_admin`) exist. | Always use `$request->validated()` or explicit field arrays. |
| Passing `$request->query('sort')` straight to `orderBy()` | Allows sorting by private columns or SQL injection in `orderByRaw`. | Enforce an explicit `SORTABLE_COLUMNS` array whitelist. |
| Returning `200 OK` on `POST` creation or `DELETE` | Violates REST semantics and breaks client expectations. | Return `201 Created` (+ `Location`) on `store` and `204 No Content` on `destroy`. |
| Unbounded `per_page` (`?per_page=1000000`) | Clients can trigger Out-Of-Memory crashes by requesting a million rows in one JSON response. | Clamp `per_page` between `1` and `100` (`min(max(..., 1), 100)`). |

---

## 9. Best Practices & Security

- Keep controller methods thin: validate/authorize -> call service/model -> return resource/envelope.
- Use `route(..., absolute: false)` for `Location` headers on `201` responses so responses remain clean behind reverse proxies.
- Separate `Query` parameters (`$request->query()`) from `Body` payloads (`$request->validated()`) so query params never accidentally override JSON body fields.

---

## 10. Exercises

1. **Whitelist & Clamping Drill:** Build `EchoQueryController` and test `?per_page=-5`, `?per_page=5000`, and `?sort=password`—confirm it clamps safely and falls back to `'code'`.
2. **Streaming Response:** Add a `/api/v1/departments/export` route returning `response()->streamDownload(...)` with `Content-Type: text/csv` and verify `curl -i` outputs CSV headers and rows.
3. **Campus Build:** Complete **Stage 2** in [05-campus-project/stage-02-department-management.md](../05-campus-project/stage-02-department-management.md).

---

## 11. Assessment Questions & Answers

**Q1. What is the difference between `$request->input('page')` and `$request->query('page')`?**  
> **Answer:** `$request->input()` searches JSON/form body data first and falls back to the query string. `$request->query()` reads exclusively from the URL query string (`?...`), preventing body fields from masquerading as query parameters.

**Q2. Why must `per_page` always be clamped on list endpoints?**  
> **Answer:** Without an upper bound (e.g., `100`), a single request like `?per_page=9999999` forces PostgreSQL and PHP to load and serialize huge datasets, exhausting PHP memory (`Allowed memory size exhausted`) and causing a denial of service.

**Q3. Why is `in_array($column, self::ALLOWED_SORTS, true)` critical before calling `->orderBy($column)`?**  
> **Answer:** Unvalidated sort columns let callers probe internal database column names (`500` error oracle) or trigger SQL injection if passed to raw ordering clauses.

**Q4. Why do `store()` endpoints return `201 Created` with a `Location` header instead of `200 OK`?**  
> **Answer:** HTTP `201` explicitly signals that a new resource was created, and `Location` tells the client the canonical URI of the newly created record without forcing the client to construct URLs manually.

**Q5. What is the advantage of `response()->streamDownload()` over building a massive CSV string in memory?**  
> **Answer:** `streamDownload()` flushes chunks directly to `php://output` row by row, keeping PHP memory usage flat ($O(1)$) instead of buffering tens of megabytes in memory before sending.

---

## Official References

- [Laravel 13.x Documentation — Controllers](https://laravel.com/docs/13.x/controllers)
- [Laravel 13.x Documentation — HTTP Requests](https://laravel.com/docs/13.x/requests)
- [Laravel 13.x Documentation — HTTP Responses](https://laravel.com/docs/13.x/responses)

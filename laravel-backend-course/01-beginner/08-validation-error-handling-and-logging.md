# Chapter 1.8 — Validation, Error Handling, and Structured Logging

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/06-controllers-requests-and-responses.md](./06-controllers-requests-and-responses.md)  
> **Laravel Topics Covered:** Validation, Error Handling, Logging  
> **Campus Stage:** Feeds [Stage 3 — Student Registration](../05-campus-project/stage-03-student-registration.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Architect the **four layers of input validation** and implement reusable `FormRequest` classes (`prepareForValidation`, `rules`, `after`, `authorize`) and custom `ValidationRule` objects.
2. Explain how Laravel 13 resolves `FormRequest` before controller execution and configure unified JSON exception rendering inside `bootstrap/app.php` (`->withExceptions()`).
3. Distinguish `422` validation failures from `409` domain conflicts and prevent stack-trace leaks (`APP_DEBUG=false`).
4. Configure **Monolog** JSON channels, choose the right **PSR-3 log level**, propagate `request_id` correlation context, and strictly redact secrets and PII.

---

## 1. Validation: Four Layers of Defense

### 1.1 What It Is & Problem It Solves

**Validation** verifies incoming untrusted client data against structural, semantic, and database rules *before* domain logic or persistence executes. Relying on a single layer leaves gaps:

| Layer | Mechanism | What It Catches | Failure Response |
| :---: | :--- | :--- | :--- |
| **1** | **Route Constraints** (`whereNumber`) | Non-integer IDs in URL path | `404 Not Found` |
| **2** | **Form Requests & Rules** (`StoreStudentRequest`) | Missing fields, types, lengths, formats, `Rule::exists` | `422 Unprocessable Content` |
| **3** | **Domain Services / Exceptions** (`CourseFullException`) | Multi-record business invariants (capacity, deadlines) | `409 Conflict` / `422` |
| **4** | **PostgreSQL Constraints** (`UNIQUE`, `FK`, `CHECK`) | Concurrent race duplicates & direct SQL invariants | Caught & mapped to `409` |

### 1.2 How `FormRequest` Works Internally

When a controller method type-hints `StoreStudentRequest $request`, `ControllerDispatcher` resolves it from the Service Container *before* entering the controller method. `FormRequest` implements `ValidatesWhenResolved`:
1. Runs `prepareForValidation()` (ideal for trimming/uppercasing codes before checking `unique`).
2. Calls `authorize()`—if `false`, throws `AuthorizationException` (`403 Forbidden`).
3. Builds `Validator` from `rules()`, `messages()`, `attributes()`, and `after()` hooks.
4. On failure, throws `ValidationException` (`422` JSON when `Accept: application/json`).
5. Inside the controller, `$request->validated()` returns **only** the validated keys—never unvalidated extra fields!

---

## 2. Error Handling (`bootstrap/app.php`)

### 2.1 Why Default Exception Shapes Drift

Without centralized exception handling, Laravel returns one JSON shape for `ValidationException` (`{"message": ..., "errors": ...}`), another for `ModelNotFoundException`, and HTML/stack traces if `Accept` is missing or `APP_DEBUG=true`.

### 2.2 Unified Exception Renderer in Laravel 13

In Laravel 13, exception rendering and reporting are configured inside `bootstrap/app.php` (`->withExceptions()`):

```php
<?php

use App\Exceptions\DomainConflictException;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    // ->withRouting(...) ->withMiddleware(...)
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $e): mixed {
            return ApiResponse::error('validation_failed', 'The given data was invalid.', 422, $e->errors());
        });

        $exceptions->render(function (AuthenticationException $e): mixed {
            return ApiResponse::error('unauthenticated', 'Authentication is required.', 401);
        });

        $exceptions->render(function (AuthorizationException $e): mixed {
            return ApiResponse::error('forbidden', $e->getMessage() ?: 'Action is forbidden.', 403);
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e): mixed {
            return ApiResponse::error('not_found', 'The requested resource was not found.', 404);
        });

        $exceptions->render(function (DomainConflictException $e): mixed {
            return ApiResponse::error($e->errorCode(), $e->getMessage(), 409);
        });

        $exceptions->render(function (Throwable $e): mixed {
            if ($e instanceof HttpExceptionInterface) {
                return ApiResponse::error('http_error', $e->getMessage() ?: 'HTTP error.', $e->getStatusCode());
            }

            $ref = Str::upper(Str::random(8));
            Log::error('unhandled.exception', ['ref' => $ref, 'exception' => $e]);

            return ApiResponse::error(
                'server_error',
                config('app.debug') ? $e->getMessage() : "Internal server error. Reference: {$ref}",
                500,
            );
        });
    })
    ->create();
```

---

## 3. Structured Logging (Monolog & PSR-3)

### 3.1 What It Is & Why Prose Logs Fail

A production log is **not human prose** (`"Failed to enroll student John"`). When 3,000 requests hit per minute, engineers query logs by structured JSON fields (`event`, `request_id`, `user_id`, `status`). Laravel wraps **Monolog**, implementing the **8 PSR-3 severity levels**:

| Level | When to Use | Campus Example |
| :--- | :--- | :--- |
| `debug` | Granular local troubleshooting (disabled in prod) | SQL query timing trace |
| `info` | Normal business/request milestones | `student.registered`, `course.archived` |
| `notice` | Unusual but non-error operational events | Course reached 90% capacity |
| `warning` | Recoverable issue or deprecated path | External API retry #1 succeeded |
| `error` | Runtime error affecting one request (`500` / job fail) | Unhandled exception with `ref` ID |
| `critical` / `alert` / `emergency` | System-wide outage requiring immediate paging | PostgreSQL or Redis unreachable |

### 3.2 Dedicated JSON `api` Channel (`config/logging.php`)

```php
use Monolog\Formatter\JsonFormatter;

'channels' => [
    'api' => [
        'driver' => 'daily',
        'path' => storage_path('logs/api.log'),
        'level' => env('LOG_LEVEL', 'info'),
        'days' => 14,
        'formatter' => JsonFormatter::class,
        'replace_placeholders' => true,
    ],
],
```

> **What Must NEVER Enter a Log File:** Passwords, `password_confirmation`, Bearer tokens, `APP_KEY`, credit card/national IDs, or unmasked personal emails/phones in plain text. Set `dontFlash` / custom log processors if logging request bodies.

---

## 4. Standalone Example: Custom `ValidationRule` + `FormRequest`

Generate a custom rule validating Campus course codes (e.g., `CS301`, `MATH102`):

```bash
php artisan make:rule CourseCodeFormat
php artisan make:request Api/V1/StoreCourseRequest
```

**`app/Rules/CourseCodeFormat.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class CourseCodeFormat implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[A-Z]{2,6}[0-9]{3}$/', $value)) {
            $fail('The :attribute must be 2–6 uppercase letters followed by 3 digits (e.g., CS301).');
        }
    }
}
```

---

## 5. Applying It to the Campus Course Management System

**`app/Http/Requests/Api/V1/StoreStudentRequest.php`** (used by Registration Office in Stage 3):

```php
<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Role & Policy authorization enforced in Stage 8
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('student_number')) {
            $this->merge([
                'student_number' => strtoupper(trim((string) $this->input('student_number'))),
            ]);
        }

        if ($this->has('email')) {
            $this->merge([
                'email' => strtolower(trim((string) $this->input('email'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name'           => ['required', 'string', 'min:2', 'max:150'],
            'email'          => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password'       => ['required', 'string', 'min:8', 'confirmed'],
            'student_number' => ['required', 'string', 'max:32', Rule::unique('students', 'student_number')],
            'department_id'  => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'admission_year' => ['required', 'integer', 'between:1990,2100'],
        ];
    }
}
```

### Step-by-Step Execution Trace (Invalid Registration Request)

1. Client posts `{"email": "bad-email", "student_number": " stu-01 "}` to `POST /api/v1/students`.
2. `RequestId` stamps `request_id` into `Log::withContext()`.
3. Before `StudentController::store` starts, Laravel resolves `StoreStudentRequest`, runs `prepareForValidation()` (`"stu-01"` -> `"STU-01"`), and validates `rules()`.
4. `ValidationException` is thrown, caught by `bootstrap/app.php`'s `->withExceptions()` handler, and returned as `422` JSON using `ApiResponse::error('validation_failed', ...)`—zero database writes occur.

---

## 6. Connections to Other Laravel Features

- **Database Migrations (Chapter 1.9):** `Rule::unique` / `Rule::exists` mirror PostgreSQL `UNIQUE` and `FOREIGN KEY` constraints (`bail` stops at the first failing rule so DB checks don't run on malformed types).
- **Middleware (Chapter 1.4):** `RequestId` middleware injects `request_id` into `Log::withContext()` so every log line ties back to the exact HTTP request.
- **Automated Testing (Chapter 4.6):** Pest tests verify every `422` rule and `409` exception envelope cleanly.

---

## 7. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Checking `Rule::unique('courses', 'code')` on update without `->ignore($course)` | Rejects saving the course when `code` didn't change! | Use `Rule::unique('courses', 'code')->ignore($this->route('course'))`. |
| Omitting `integer` before `Rule::exists('departments', 'id')` | Passing `"abc"` to PostgreSQL `BIGINT` column throws `SQLSTATE 22P02` (`500`)! | Always put `'bail', 'integer', Rule::exists(...)` so non-integers fail as `422`. |
| Logging `$request->all()` indiscriminately | Logs plaintext `password`, `token`, or secrets to disk. | Log only explicit non-sensitive IDs (`['student_id' => $student->id]`). |
| Returning `422` without `->whereNull('archived_at')` on unique active code checks | Blocks reusing an archived course code even though PostgreSQL allows it. | Match partial unique index predicate: `Rule::unique('courses', 'code')->whereNull('archived_at')`. |

---

## 8. Best Practices & Security

- Always pair `'bail'` + type rules (`'integer'`, `'string'`) ahead of database rules (`Rule::exists`, `Rule::unique`)—especially on PostgreSQL, which strictly rejects `"abc"` in `BIGINT` `WHERE` clauses.
- In production, keep `APP_DEBUG=false` and return an opaque reference code (`ref`) on `500` errors while logging the full stack trace server-side.
- Structure log messages as stable dot-separated event names (`student.registered`, `course.lecturer_assigned`) with dynamic data in the context array.

---

## 9. Exercises

1. **PostgreSQL Type-Trap Proof:** Compare `['department_id' => [Rule::exists('departments', 'id')]]` vs. `['department_id' => ['bail', 'integer', Rule::exists('departments', 'id')]]` when sending `{"department_id": "abc"}`. Observe why `'bail', 'integer'` prevents a `500` SQL error.
2. **Unified Error Envelope:** Configure `bootstrap/app.php` `->withExceptions()` and trigger a `422`, `404` (`GET /api/v1/departments/99999`), and simulated `500` with `APP_DEBUG=false`. Verify all three share the same `{"error": {"code": ..., "message": ...}}` structure.
3. **Lab Assignment:** Complete [Lab 05 — Validation, Error Envelopes & Structured Logging](../06-laboratory-exercises/lab-05-validation-errors-logging.md).

---

## 10. Assessment Questions & Answers

**Q1. Why does sending `"department_id": "not-a-number"` cause a `500` error in PostgreSQL if `'integer'` and `'bail'` are omitted before `Rule::exists`?**  
> **Answer:** Without `'bail'` and `'integer'`, Laravel passes `'not-a-number'` directly into `SELECT count(*) FROM departments WHERE id = 'not-a-number'`. PostgreSQL strictly refuses to cast `'not-a-number'` to `BIGINT` (`SQLSTATE 22P02`), throwing a `QueryException` (`500`) instead of `422`.

**Q2. When updating a Department (`PATCH /api/v1/departments/{department}`), how do you allow keeping the same `code` while rejecting duplicates belonging to *other* departments?**  
> **Answer:** Use `Rule::unique('departments', 'code')->ignore($this->route('department'))` inside `UpdateDepartmentRequest::rules()`.

**Q3. What is the purpose of `prepareForValidation()` on a `FormRequest`?**  
> **Answer:** It normalizes raw input (such as trimming whitespace, uppercasing course codes, or lowercasing emails) *before* validation rules—including `unique` checks—execute.

**Q4. Why should `500` error responses return a short random `ref` ID when `APP_DEBUG=false`?**  
> **Answer:** It gives the API client or support team a traceable correlation token to locate the exact exception in `storage/logs/api.log` without leaking internal file paths, SQL queries, or stack traces to attackers.

**Q5. Name four categories of data that must never appear in application logs.**  
> **Answer:** (1) Plaintext passwords or password confirmations, (2) Bearer/API tokens and `APP_KEY`, (3) Financial card/payment secrets, and (4) Unredacted sensitive PII where privacy/compliance forbids retention.

---

## Official References

- [Laravel 13.x Documentation — Validation](https://laravel.com/docs/13.x/validation)
- [Laravel 13.x Documentation — Error Handling](https://laravel.com/docs/13.x/errors)
- [Laravel 13.x Documentation — Logging](https://laravel.com/docs/13.x/logging)

# Chapter 1.14 — Authentication & Authorization (Sanctum, Gates, Policies, and BOLA Prevention)

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/13-api-resources-and-serialization.md](./13-api-resources-and-serialization.md)  
> **Laravel Topics Covered:** Authentication, Authorization  
> **Campus Stage:** Feeds [Stage 8 — Authentication & Authorization](../05-campus-project/stage-08-authentication-and-authorization.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain how **Laravel Sanctum** issues, hashes (SHA-256), authenticates, and revokes Bearer tokens—and contrast Sanctum personal access tokens with stateless JWTs.
2. Enforce **Token Abilities** (`abilities`) alongside `auth:sanctum` middleware.
3. Implement **Gates** (for role/user-level abilities) and **Policies** (for model-level ownership & state rules) using `Gate::authorize()` / `$this->authorize()` / `can` middleware.
4. Detect and eliminate **Broken Object-Level Authorization (BOLA / IDOR)** in both single-record endpoints and list queries.

---

## 1. Authentication (Who Are You? -> `401`)

### 1.1 What It Is & Why It Exists

**Authentication** proves the identity of the caller. Because REST APIs are stateless, clients authenticate once (`POST /api/v1/auth/login`), receive a **Bearer token**, and send `Authorization: Bearer <token>` on subsequent requests.

### 1.2 Sanctum Token Mechanics Internally

When a user logs in via Sanctum (`HasApiTokens` on `User`):
1. `$user->createToken('mobile-cli', ['courses:read'], now()->addDays(7))` generates a 40-character random plaintext secret.
2. Sanctum stores **only the SHA-256 hash** of the secret inside PostgreSQL `personal_access_tokens.token` and returns `{id}|{plaintext}` **once** to the caller (`plainTextToken`).
3. On incoming requests, `auth:sanctum` (`Guard`) splits `{id}|{plaintext}`, queries `personal_access_tokens` by `id`, verifies `hash_equals($record->token, hash('sha256', $plaintext))`, checks `expires_at`, updates `last_used_at`, and sets `$request->user()` (with `$user->currentAccessToken()` attached).
4. **Sanctum vs. Stateless JWT:** A stateless JWT cannot be revoked individually without maintaining a denylist in Redis, because validation relies only on cryptographic signature + `exp`. Sanctum trades **1 indexed primary-key lookup per request** for **instant per-device token revocation** (`$user->currentAccessToken()->delete()`), simple expiry, and zero token-size bloat.

```mermaid
sequenceDiagram
    participant Client
    participant Auth as auth:sanctum Guard
    participant PG as PostgreSQL personal_access_tokens

    Client->>Auth: GET /api/v1/student/profile (Authorization: Bearer 12|xyz...)
    Auth->>PG: SELECT * FROM personal_access_tokens WHERE id = 12
    PG-->>Auth: token_hash, tokenable_id, abilities, expires_at
    Auth->>Auth: hash_equals(token_hash, sha256('xyz...')) & check expires_at
    Auth->>PG: Load User(tokenable_id)
    Auth-->>Client: Passes $request->user() to Policy/Controller (or 401 on fail)
```

---

## 2. Authorization (May You Do This? -> `403`)

### 2.1 The Four Questions & BOLA (OWASP API1)

Every protected endpoint must answer up to four questions:
1. **Who are you?** (`auth:sanctum` -> `401` if unauthenticated)
2. **What kind of user are you?** (Role check -> `403`)
3. **May you perform this action?** (`Gate` / `Policy` -> `403`)
4. **May you touch *this specific record*?** (Object ownership/department scope -> `403` or `404`)

> **Broken Object-Level Authorization (BOLA / IDOR)** occurs when a route has `auth:sanctum`, checks that the user is a `Lecturer`, yet skips verifying whether *that specific lecturer* is actually assigned to `{course}`! An authenticated lecturer from Biology could edit a Computer Science course just by changing the ID in `/api/v1/courses/15/teaching-info`.

### 2.2 Gates vs. Policies

| Mechanism | Scope | Where Defined | Best For |
| :--- | :--- | :--- | :--- |
| **Gate** | Action/role check without a target model | `AppServiceProvider::boot()` | `Gate::define('register-students', fn (User $u) => $u->role === UserRole::RegistrationOffice)` |
| **Policy** | Cohesive class per Eloquent Model (`CoursePolicy`) | `app/Policies/CoursePolicy.php` | `view`, `create`, `update`, `delete`, `assignLecturer`, `updateTeachingInfo` |

### 2.3 List Endpoints Must Scope Queries, Never Filter After Fetching

```php
// WRONG: fetches all courses, filters in PHP, breaks pagination counts, risks leaks!
$courses = Course::all()->filter(fn ($c) => $user->can('view', $c));

// RIGHT: push authorization scope into PostgreSQL BEFORE paginate()!
$query = Course::query()->when(
    $user->role === UserRole::Student,
    fn ($q) => $q->whereNull('archived_at')
);
```

---

## 3. Standalone Example: Sanctum Auth + Token Abilities + Policy

```bash
php artisan make:controller Api/V1/AuthController
php artisan make:policy CoursePolicy --model=Course
```

**`app/Http/Controllers/Api/V1/AuthController.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

final class AuthController
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email'       => ['required', 'email'],
            'password'    => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', strtolower($credentials['email']))->first();

        // Always run Hash::check even when email isn't found, or fail uniformly, to avoid timing/enumeration leaks
        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            return ApiResponse::error('invalid_credentials', 'Invalid email or password.', 401);
        }

        $abilities = match ($user->role->value) {
            'registration_office' => ['students:manage', 'departments:read'],
            'department'          => ['courses:manage', 'lecturers:assign', 'students:read'],
            'lecturer'            => ['courses:teach', 'announcements:publish'],
            'student'             => ['courses:read', 'registrations:manage'],
        };

        $token = $user->createToken(
            name: $credentials['device_name'] ?? 'api-client',
            abilities: $abilities,
            expiresAt: now()->addDays(7),
        );

        return ApiResponse::success([
            'token_type' => 'Bearer',
            'token'      => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'abilities'  => $abilities,
        ]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::noContent();
    }
}
```

---

## 4. Applying It to the Campus Course Management System (`CoursePolicy`)

**`app/Policies/CoursePolicy.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Course;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class CoursePolicy
{
    public function create(User $user): Response
    {
        return $user->role === UserRole::Department
            ? Response::allow()
            : Response::deny('Only Department staff may create courses.');
    }

    public function update(User $user, Course $course): Response
    {
        return $user->role === UserRole::Department
            ? Response::allow()
            : Response::deny('Only Department staff may modify courses.');
    }

    public function updateTeachingInfo(User $user, Course $course): Response
    {
        if ($user->role !== UserRole::Lecturer || $user->lecturer === null) {
            return Response::deny('Only assigned lecturers may update teaching information.');
        }

        $isAssigned = $course->lecturers()
            ->where('lecturers.id', $user->lecturer->id)
            ->exists();

        return $isAssigned
            ? Response::allow()
            : Response::deny('You are not assigned to teach this course.');
    }
}
```

Invoke cleanly in `CourseController`:
```php
Gate::authorize('updateTeachingInfo', $course);
```

---

## 5. Connections to Other Laravel Features

- **Middleware (Chapter 1.4):** `auth:sanctum` populates `$request->user()`; `->middleware('can:create,App\Models\Course')` invokes `CoursePolicy::create` right at the route layer.
- **Sessions (Chapter 1.5):** Sanctum tokens keep REST APIs stateless (`routes/api.php`), avoiding cookies/CSRF for mobile & CLI consumers.
- **Broadcasting (Chapter 3.10):** Private Reverb channels authenticate via Sanctum and authorize channel listeners using the exact same ownership logic.
- **API Security (Chapter 4.5):** Ties Sanctum, token abilities, `CoursePolicy`, and rate limiting into a complete OWASP API Top 10 defense matrix.

---

## 6. Common Mistakes & Corrections

| Mistake | Security Impact | Correction |
| :--- | :--- | :--- |
| Protecting route with `auth:sanctum` only, without Policy ownership check | **BOLA (OWASP API1):** Any logged-in lecturer can overwrite any other lecturer's course info! | Enforce `Gate::authorize('updateTeachingInfo', $course)` checking `course_lecturer`. |
| Returning `401` when an authenticated Student hits a Department route | Confuses clients into prompting re-login instead of showing access denied. | `401` = unauthenticated; `403` = authenticated but unauthorized. |
| Leaving Sanctum tokens without `expiresAt` (`expiration => null`) | Leaked tokens remain valid forever unless manually deleted. | Set finite expiration (`config/sanctum.php` `'expiration' => 60 * 24 * 7` or `expiresAt`). |
| Trusting `role` submitted inside `POST /auth/register` payload | **Privilege Escalation:** Anyone self-registers as `registration_office` or `department`! | Public student self-registration must hardcode `role => UserRole::Student` server-side. |

---

## 7. Best Practices & Security

- **Hardcode `UserRole::Student` on public registration endpoints**—never accept `role` from `$request->validated()` on open signup routes.
- **Check both role AND record ownership** (`course_lecturer`, `course_student`, `student.user_id === $user->id`) inside Policies.
- **Keep token `abilities` explicit** (`config/sanctum.php` + `CheckAbilities`/`CheckForAnyAbility` middleware) when issuing read-only or scoped tokens.
- **Always test negative authorization cases** (`actingAs($otherLecturer)->patchJson(...)->assertForbidden()`) in Pest feature tests!

---

## 8. Exercises

1. **Sanctum Lifecycle:** Log in via `POST /api/v1/auth/login`, inspect the hashed row in `personal_access_tokens` via `psql`, call a protected route with `Authorization: Bearer ...`, call `POST /api/v1/auth/logout`, and verify the exact same Bearer token now returns `401`.
2. **BOLA Prevention:** Create Lecturer A (assigned to `CS301`) and Lecturer B (assigned to `MATH101`). Prove Lecturer B calling `PATCH /api/v1/courses/{cs301}/teaching-info` returns `403 Forbidden`.

---

## 9. Assessment Questions & Answers

**Q1. Why does Sanctum store a SHA-256 hash of `personal_access_tokens.token` instead of the plaintext token?**  
> **Answer:** If a database backup or SQL read leaks `personal_access_tokens`, attackers cannot impersonate users because SHA-256 hashes cannot be reversed back into the `{id}|{plaintext}` Bearer token.

**Q2. What is Broken Object-Level Authorization (BOLA), and how does a Laravel Policy stop it?**  
> **Answer:** BOLA occurs when an authenticated user accesses or modifies another user's or department's record by guessing its ID. A Policy (`CoursePolicy::updateTeachingInfo`) verifies not only the user's role, but also that `$user->lecturer->id` is linked to `$course` in `course_lecturer` before allowing access.

**Q3. Why is filtering `Course::all()->filter(...)` with `$user->can()` after fetching from PostgreSQL wrong?**  
> **Answer:** It loads unauthorized rows into PHP memory, breaks `paginate()` totals (`per_page` shrinks unevenly), and wastes database bandwidth. Authorization scope filters belong inside the SQL query before `paginate()`.

**Q4. Why must public student self-registration (`POST /api/v1/auth/register`) never accept a `role` field from the JSON body?**  
> **Answer:** Accepting `role` from untrusted client payloads allows mass-assignment privilege escalation (any anonymous user could register as `registration_office` or `department`).

---

## Official References

- [Laravel 13.x Documentation — Authentication](https://laravel.com/docs/13.x/authentication)
- [Laravel 13.x Documentation — Laravel Sanctum](https://laravel.com/docs/13.x/sanctum)
- [Laravel 13.x Documentation — Authorization (Gates & Policies)](https://laravel.com/docs/13.x/authorization)

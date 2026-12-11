# Chapter 1.4 — Middleware & Rate Limiting

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/03-routing-and-url-generation.md](./03-routing-and-url-generation.md)  
> **Laravel Topics Covered:** Middleware, Rate Limiting  
> **Campus Stage:** Feeds [Stage 2 — Department Management](../05-campus-project/stage-02-department-management.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain Laravel's **onion-layer Pipeline** (`Illuminate\Pipeline\Pipeline`) and what executes before, after, or instead of `$next($request)`.
2. Register global, group (`api`/`web`), aliased, and priority-ordered middleware inside Laravel 13's `bootstrap/app.php`.
3. Write custom request-enriching, short-circuiting, and **terminable** middleware—and know which logic does *not* belong in middleware.
4. Configure Redis/cache-backed **Rate Limiting** (`RateLimiter::for()`, `throttle` middleware, keyed by user ID vs. IP) and verify `429 Too Many Requests` + `Retry-After` headers.

---

## 1. Middleware Architecture

### 1.1 What It Is & Why It Exists

**Middleware** is a composable chain of HTTP filters wrapping your route handlers. Every middleware inspects the incoming `Request`, decides whether to pass it inward to `$next($request)`, and can inspect or mutate the outgoing `Response` on the way back out.

It solves **cross-cutting HTTP concerns**—authentication (`401`), JSON negotiation, request correlation IDs, CORS headers, maintenance checks, and rate limiting (`429`)—without duplicating boilerplate checks inside every controller.

### 1.2 How It Works Internally: `Illuminate\Pipeline\Pipeline`

Middleware is **not** a flat array of `if` checks executed before the controller. Internally, Laravel uses `array_reduce()` inside `Illuminate\Pipeline\Pipeline` to wrap layers around the core route destination like nested Russian dolls (the **Onion Model**):

```mermaid
flowchart LR
    Req["Incoming Request"] --> M1_in["1. RequestId (Before)"]
    M1_in --> M2_in["2. ForceJsonResponse (Before)"]
    M2_in --> M3_in["3. ThrottleRequests (Before)"]
    M3_in --> Ctrl["Controller Action"]
    Ctrl --> M3_out["3. ThrottleRequests (Adds X-RateLimit-* Headers)"]
    M3_out --> M2_out["2. ForceJsonResponse (After)"]
    M2_out --> M1_out["1. RequestId (Adds X-Request-Id Header)"]
    M1_out --> Res["Client Response"]
    Res -.-> Term["Terminable: LogApiRequest::terminate()"]
```

Notice the three control outcomes inside `handle(Request $request, Closure $next): Response`:
- **Before logic:** Code *above* `$response = $next($request);` runs on the way in.
- **After logic:** Code *below* `$response = $next($request);` runs on the way out.
- **Short-circuiting:** Returning a `Response` *without* calling `$next($request)` stops the pipeline immediately (used by `auth:sanctum` for `401` and `throttle` for `429`).
- **Terminable middleware:** Adding `public function terminate(Request $request, Response $response): void` runs *after* PHP-FPM sends the HTTP response bytes to the client (`fastcgi_finish_request()`), avoiding added latency for audit logging.

### 1.3 Real-World Analogy

Think of middleware like **university campus security checkpoints**:
1. The **outer gate** stamps a visitor tracking badge (`X-Request-Id`) on entry and logs exit time when you leave.
2. The **language desk** ensures every visitor speaks JSON (`ForceJsonResponse`).
3. The **turnstile counter** stops anyone trying to enter 100 times in 60 seconds (`429 Too Many Requests`).
4. Only visitors passing all checkpoints reach the **Department office** (`Controller`).

---

## 2. Registering Middleware in Laravel 13 (`bootstrap/app.php`)

In Laravel 10 and earlier, middleware lived in `app/Http/Kernel.php`. In Laravel 13, everything is configured declaratively inside `bootstrap/app.php`:

```php
<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RequestId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // 1. Global middleware (runs on EVERY request, including /up and 404s)
        $middleware->append(RequestId::class);

        // 2. Prepend to the 'api' group so JSON is forced BEFORE auth/validation runs
        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);

        // 3. Aliases with parameters: ->middleware('role:department,registration_office')
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->create();
```

> **Middleware Priority:** Order matters! `ForceJsonResponse` must run **before** `Authenticate` (`auth:sanctum`), otherwise an unauthenticated request missing `Accept: application/json` would attempt a `302` redirect instead of returning `401` JSON. Use `$middleware->prependToPriorityList(...)` when relative order across route middleware is critical.

---

## 3. Rate Limiting (`throttle` & `RateLimiter`)

### 3.1 What It Is & Why It Exists

**Rate Limiting** restricts how many HTTP requests a client (by `user_id` or IP address) may make within a time window. It protects against brute-force login attacks, credential stuffing, accidental infinite loops in client apps, and database-exhausting scraping.

### 3.2 How It Works Internally

1. Laravel's `RateLimiter` (`Illuminate\Cache\RateLimiter`) tracks request counters inside your configured cache store (**Redis** in production for atomic `INCR` + `EXPIRE`, or `database`/`array` locally).
2. Each `Limit` key combines the limiter name + partition key (e.g., `login|192.168.1.10` or `api|user:42`).
3. On every request, `ThrottleRequests` attaches `X-RateLimit-Limit` and `X-RateLimit-Remaining`. Once exceeded, it short-circuits with **`429 Too Many Requests`** plus `Retry-After` and `X-RateLimit-Reset` headers.

### 3.3 Configuring Named Limiters (`AppServiceProvider::boot()`)

```php
<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // General API traffic: 60/min per authenticated user, else 20/min per IP
        RateLimiter::for('api', function (Request $request): Limit {
            return $request->user()
                ? Limit::perMinute(60)->by('user:' . $request->user()->id)
                : Limit::perMinute(20)->by('ip:' . $request->ip());
        });

        // Strict login protection: max 5 attempts/min per (email + IP)
        RateLimiter::for('login', function (Request $request): Limit {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute(5)
                ->by($email . '|' . $request->ip())
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'message' => 'Too many login attempts. Please wait before retrying.',
                    ], 429, $headers);
                });
        });
    }
}
```

Attach limiters to routes:

```php
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    // Protected Campus endpoints
});
```

---

## 4. Standalone Example: `RequestId` + `ForceJsonResponse` + `LogApiRequest`

### 4.1 Commands & Files

```bash
php artisan make:middleware RequestId
php artisan make:middleware ForceJsonResponse
php artisan make:middleware LogApiRequest
```

**`app/Http/Middleware/RequestId.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->header('X-Request-Id');
        $id = is_string($requestId) && preg_match('/^[A-Za-z0-9\-_]{8,64}$/', $requestId)
            ? $requestId
            : (string) Str::ulid();

        $request->headers->set('X-Request-Id', $id);
        Log::withContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
```

**`app/Http/Middleware/ForceJsonResponse.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
```

**`app/Http/Middleware/LogApiRequest.php` (Terminable):**
```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class LogApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('_started_at', hrtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $startedAt = (int) $request->attributes->get('_started_at', hrtime(true));
        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        Log::info('api.request', [
            'method'      => $request->method(),
            'path'        => $request->path(),
            'status'      => $response->getStatusCode(),
            'duration_ms' => $durationMs,
            'user_id'     => $request->user()?->id,
        ]);
    }
}
```

### 4.2 Verifying via `curl`

Call `/api/v1/health` *without* an `Accept` header and verify both `X-Request-Id` and rate-limit headers appear:

```bash
curl -i http://127.0.0.1:8000/api/v1/health
```

Expected headers:
```http
HTTP/1.1 200 OK
Content-Type: application/json
X-Request-Id: 01JDXA8M4P2...
X-RateLimit-Limit: 20
X-RateLimit-Remaining: 19
```

---

## 5. Applying It to the Campus Course Management System

In our Campus API:
- **`RequestId` + `ForceJsonResponse` + `LogApiRequest`** sit in front of every `/api/v1/*` call so every log line, error response, and client trace shares one correlation ID.
- **Role Middleware (`role:registration_office`, `role:department`)** uses variadic middleware parameters (`string ...$roles`) to guard actor route groups coarsely (while **Policies** handle fine-grained record ownership in Chapter 1.14!):

```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! in_array($user->role->value, $roles, true)) {
            return response()->json(['message' => 'Forbidden for your campus role.'], 403);
        }

        return $next($request);
    }
}
```

### Step-by-Step Execution Trace

1. Client hits `POST /api/v1/departments` without `Accept: application/json`.
2. `RequestId` generates a ULID, injects it into `Log::withContext()`, and passes `$request` onward.
3. `ForceJsonResponse` sets `Accept: application/json`.
4. `ThrottleRequests` checks Redis counter for `api|ip:...` (returns `429` if exceeded).
5. `auth:sanctum` authenticates Bearer token (`401` if missing); `role:department` verifies role (`403` if Student).
6. Controller executes, response unwinds, `RequestId` attaches `X-Request-Id` header, response streams to client, and `LogApiRequest::terminate()` logs duration and status.

---

## 6. Connections to Other Laravel Features

- **Logging & Context (Chapters 1.8 & 3.6):** `RequestId` populates `Log::withContext()` (or `Context::add()`) so every downstream service/queue log carries the same ID.
- **Authentication & Authorization (Chapter 1.14):** `auth:sanctum` and `can:` are middleware—yet object ownership checks (`$course->department_id === $user->department_id`) belong in **Policies**, not middleware.
- **API Security (Chapter 4.5):** CORS (`HandleCors`) and rate limiting (`throttle`) protect APIs against abuse and credential brute-forcing.

---

## 7. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Putting complex business rules (like course capacity checks) in middleware | Middleware runs before route/form validation context and hides domain rules away from services/policies. | Keep middleware strictly for HTTP transport/cross-cutting filters; put domain rules in Services/Actions/Policies. |
| Trusting an arbitrary client `X-Request-Id` header blindly | Attackers can inject newlines/control characters (log injection) or huge strings. | Validate `X-Request-Id` against a strict regex (`^[A-Za-z0-9\-_]{8,64}$`) or generate a fresh ULID. |
| Rate-limiting by IP alone behind a load balancer / Nginx proxy | Without `trustProxies`, `$request->ip()` is always the proxy's IP (`127.0.0.1`), so **all users share one limit**! | Configure `$middleware->trustProxies(at: ...)` in `bootstrap/app.php` and key authenticated limiters by `$request->user()->id`. |
| Forgetting `Accept: application/json` before auth middleware | Unauthenticated calls redirect (`302`) to `/login` instead of `401` JSON. | Prepend `ForceJsonResponse` to the `api` middleware group. |

---

## 8. Best Practices & Security

- **Configure `trustProxies` in production** when behind Nginx/Cloudflare/AWS ALB so `$request->ip()` and `$request->secure()` read real client IPs accurately.
- **Pair Redis with `RateLimiter`** in production; the `file` or `database` cache drivers suffer lock contention under bursty traffic.
- **Always validate `X-RateLimit-*` and `Retry-After` headers** in automated Pest tests (`$this->postJson('/api/v1/auth/login', ...)->assertStatus(429)->assertHeader('Retry-After')`).

---

## 9. Exercises

1. **Onion Execution Proof:** Add a temporary header `X-Order` appending `'A'` before `$next` and `'B'` after `$next` across two middlewares (`M1`, `M2`). Call `/api/v1/health` and verify the exact sequence (`M1-before -> M2-before -> Controller -> M2-after -> M1-after`).
2. **Rate Limiter Test:** Apply `Limit::perMinute(3)` on a test endpoint, run 4 rapid `curl -i` calls, and inspect `X-RateLimit-Remaining` dropping `2 -> 1 -> 0` and the 4th returning `429` with `Retry-After`.
3. **Lab Assignment:** Complete [Lab 04 — Routing, Signed URLs, Middleware & Rate Limiting](../06-laboratory-exercises/lab-04-routing-middleware-rate-limiting.md).

---

## 10. Assessment Questions & Answers

**Q1. Explain what happens when a middleware returns `response()->json(..., 403)` without calling `$next($request)`.**  
> **Answer:** The pipeline short-circuits immediately. Neither inner middlewares nor the controller execute, and the `403` response unwinds directly back through outer middlewares' "after" logic before being sent to the client.

**Q2. Why can placing `ForceJsonResponse` *after* `auth:sanctum` still cause a `302` HTML redirect on unauthenticated API calls?**  
> **Answer:** Because `auth:sanctum` runs first during the inward pass; if the client omitted `Accept: application/json`, Laravel's `AuthenticationException` handler sees `expectsJson() === false` and redirects to the `login` route before `ForceJsonResponse` ever executes.

**Q3. What is the purpose of `terminate(Request $request, Response $response)` in terminable middleware?**  
> **Answer:** Under FastCGI/PHP-FPM, `terminate()` runs *after* the HTTP response has already been flushed to the client, allowing non-blocking cleanup or request logging without adding latency to the user's response time.

**Q4. Why does rate-limiting by `$request->ip()` fail behind a reverse proxy unless `trustProxies` is configured?**  
> **Answer:** Every request arrives from the proxy's internal IP (`127.0.0.1` or VPC IP). Without `trustProxies`, Laravel ignores `X-Forwarded-For` for security reasons and assigns every single user on the internet to the same rate-limit bucket, causing accidental self-DoS.

**Q5. Why should login endpoints rate-limit by `email + IP` rather than `IP` alone or `email` alone?**  
> **Answer:** Limiting by IP alone locks out an entire university campus sharing one NAT IP if one student mistypes their password; limiting by email alone lets an attacker intentionally lock out a specific user's account from anywhere. Keying by `strtolower($email) . '|' . $request->ip()` isolates brute-force attempts accurately.

---

## Official References

- [Laravel 13.x Documentation — Middleware](https://laravel.com/docs/13.x/middleware)
- [Laravel 13.x Documentation — Rate Limiting](https://laravel.com/docs/13.x/rate-limiting)

# Chapter 4.5 — API Security Hardening (OWASP API Top 10)

> **Module:** `04-expert` | **Prerequisites:** [01-beginner/14-authentication-and-authorization.md](../01-beginner/14-authentication-and-authorization.md), [04-expert/04-database-transactions-and-concurrency-control.md](./04-database-transactions-and-concurrency-control.md)  
> **Laravel Topics Covered:** API Security

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Audit every endpoint of a Laravel REST API systematically against the **OWASP API Security Top 10**.
2. Configure strict **CORS** (`config/cors.php`), **Security Response Headers**, and **SSRF** IP-range validation.
3. Defend against **Mass Assignment**, **BOLA**, **BFLA**, **SQL Injection**, and supply-chain CVEs (`composer audit`).
4. Build an evidence-backed threat model and `SECURITY.md` checklist for the Campus API.

---

## 1. What API Security Hardening Is & Why It Exists

An authenticated API is not automatically a secure API. Even when `auth:sanctum` and TLS are enabled, attackers routinely exploit valid accounts via `curl`—changing resource IDs (`BOLA`), injecting extra JSON keys (`role: "department"`), exhausting worker pools (`?per_page=1000000`), or probing internal cloud metadata IPs (`SSRF`).

### 1.1 Real-World Analogy

Think of **Campus Security Hardening** as assuming every visitor carrying a valid student ID badge is curious—and potentially hostile:
- **Authentication** checks that the badge is genuine (`401`).
- **CORS** only tells browsers which campus portals may display your data; it does **not** stop someone walking up to the desk with `curl`!
- **OWASP Top 10 Audits** verify that a student badge cannot unlock the Registrar's vault (`BFLA`), read another student's record (`BOLA`), or slip extra fields onto an official form (`Mass Assignment`).

---

## 2. OWASP API Security Top 10 Mapped to Campus API

| # | OWASP Threat | Concrete Attack on Campus API | Laravel Defense |
| :---: | :--- | :--- | :--- |
| **API1** | **Broken Object-Level Auth (BOLA)** | Lecturer A edits Lecturer B's course teaching info | `CoursePolicy::updateTeachingInfo` verifying `course_lecturer` + SQL-scoped lists |
| **API2** | **Broken Authentication** | Brute-force login / leaked non-expiring tokens | `throttle:login`, `bcrypt`/`argon2id`, Sanctum SHA-256 hashed tokens + finite `expires_at` |
| **API3** | **Broken Object Property Level Auth** | Public signup sends `"role": "department"`, or endpoint returns `User` raw | `FormRequest::validated()`, hardcoded `UserRole::Student`, allow-list `JsonResource`, `preventSilentlyDiscardingAttributes()` |
| **API4** | **Unrestricted Resource Consumption** | `?per_page=1000000` or 50MB multipart upload | Clamp `per_page <= 100`, `throttle:api`, Nginx `client_max_body_size`, `max:5120` |
| **API5** | **Broken Function-Level Auth (BFLA)** | Student calls `POST /api/v1/courses` or `POST /api/v1/students` | `role:` middleware + `Policy` on every staff endpoint |
| **API7** | **Server-Side Request Forgery (SSRF)** | User supplies `http://169.254.169.254/latest/meta-data/` for a webhook URL | Validate scheme (`https` only), resolve DNS, reject private/loopback/link-local IP ranges before `Http::get()` |
| **API8** | **Security Misconfiguration** | `APP_DEBUG=true`, wildcard CORS with credentials, missing headers | `APP_DEBUG=false`, explicit `CORS_ALLOWED_ORIGINS`, `SecurityHeaders` middleware |
| **API9** | **Improper Inventory Management** | Forgotten `/api/v0/debug` or unauthenticated test route | `php artisan route:list --path=api` audit + automated Pest tests asserting `401` across all protected routes |

---

## 3. Standalone Example: SSRF Guard & Security Headers Middleware

### 3.1 SSRF URL Validator (`app/Rules/SafeExternalUrl.php`)

Whenever a backend accepts a user-supplied webhook or external URL, verify DNS resolution does **not** point at internal private subnets (`10.0.0.0/8`, `127.0.0.0/8`, `169.254.0.0/16`, `192.168.0.0/16`):

```php
<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class SafeExternalUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be a valid URL.');
            return;
        }

        $parts = parse_url($value);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if ($scheme !== 'https' || $host === '') {
            $fail('The :attribute must use HTTPS with a valid host.');
            return;
        }

        $ip = gethostbyname($host);
        $isPublic = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

        if (! $isPublic) {
            $fail('The :attribute cannot point to private or reserved network ranges.');
        }
    }
}
```

### 3.2 Security Response Headers & CORS (`Campus Application`)

**`app/Http/Middleware/SecurityHeaders.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        return $response;
    }
}
```

**`config/cors.php` (Strict Origin Whitelist):**
```php
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => array_filter(explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))),
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Request-Id'],
    'exposed_headers' => ['X-Request-Id', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'],
    'supports_credentials' => false,
];
```

### Step-by-Step Execution Trace

1. An unauthenticated request or browser preflight hits `/api/v1/courses`.
2. `HandleCors` checks `Origin` against `CORS_ALLOWED_ORIGINS` (denying browser reads from untrusted origins).
3. `auth:sanctum` + `CoursePolicy` verify identity (`401`) and object-level permission (`403`).
4. `FormRequest::validated()` + `CourseResource` block property-level escalation (`API3`).
5. `SecurityHeaders` stamps `nosniff`, `DENY`, and `HSTS` before response emission.

---

## 4. Connections, Mistakes & Best Practices

- **Connections:** Integrates `Middleware` (1.4), `Validation` (1.8), `API Resources` (1.13), `Sanctum & Policies` (1.14), and `CI/CD` (`composer audit --locked`, 4.9).
- **Common Mistakes:** Thinking CORS blocks `curl`/bots; enabling `supports_credentials => true` with wildcard `*` origins; forgetting to rotate `APP_KEY` / DB secrets after accidental `.env` commits (`git log --all --full-history -- .env`).
- **Best Practices:** Run `composer audit` in CI; assert `401` and `403` negative test cases for every endpoint in Pest.

---

## 5. Exercises

1. **Inventory Sweep:** Run `php artisan route:list --path=api --json` and verify every route except `/health`, `/auth/login`, and `/auth/register` carries `auth:sanctum`.
2. **SSRF Unit Test:** Write a Pest dataset test feeding `http://127.0.0.1`, `https://169.254.169.254/latest`, and `https://localhost` into `SafeExternalUrl` and assert all fail validation.

---

## 6. Assessment Questions & Answers

**Q1. Why is "CORS secures our API" false?**  
> **Answer:** CORS is purely a browser Same-Origin Policy instruction enforced by web browsers. Non-browser clients (`curl`, Postman, Python scripts, attackers' servers) ignore CORS headers completely—only authentication, authorization policies, and rate limiting secure APIs.

**Q2. How does `Model::preventSilentlyDiscardingAttributes()` help prevent Mass Assignment bugs?**  
> **Answer:** In development/testing, passing unfillable attributes (`['role' => 'department']`) to `Model::create()` throws `MassAssignmentException` loudly instead of silently dropping them, exposing unsafe `$request->all()` usage immediately.

**Q3. What is SSRF and how do you stop it when a backend fetches user-supplied URLs?**  
> **Answer:** SSRF tricks the server into making HTTP requests to internal/metadata endpoints (`169.254.169.254`, `127.0.0.1`, `10.x`). Prevent it by enforcing `https://`, resolving the hostname IP, and rejecting private/reserved IP ranges before making outbound `Http` calls.

---

## Official References

- [OWASP API Security Top 10](https://owasp.org/API-Security/)
- [Laravel 13.x Documentation — CORS & Security](https://laravel.com/docs/13.x/routing#cors)

# Chapter 1.5 — Protection Mechanisms & Sessions

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/04-middleware-and-rate-limiting.md](./04-middleware-and-rate-limiting.md)  
> **Laravel Topics Covered:** Protection (CSRF, Encryption, Hashing, XSS/SQLi Defense), Sessions  
> **Campus Stage:** Feeds [Stage 2 — Department Management](../05-campus-project/stage-02-department-management.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain how **HTTP Sessions** work internally (session ID cookies, server-side Redis/database stores, flash data, and session fixation defense).
2. Contrast **Stateful Cookie Sessions** (and Sanctum SPA mode) against **Stateless Bearer Tokens** for backend APIs.
3. Explain Laravel's built-in **Protection** layers: **CSRF** (`ValidateCsrfToken`), **Hashing** (`bcrypt`/`argon2id` via `Hash`), **Authenticated Encryption** (`AES-256-CBC` + HMAC-SHA256 via `Crypt`), and **XSS/SQLi** boundaries.
4. Choose the right protection mechanism for REST API endpoints versus browser-rendered routes without introducing subtle security holes.

---

## 1. HTTP Sessions

### 1.1 What It Is & Why It Exists

Because HTTP is stateless by design, an **HTTP Session** lets a server associate multiple consecutive requests from the same browser with server-side state (such as a logged-in user ID or temporary flash notice) via an opaque session ID stored in an HTTP cookie.

### 1.2 How It Works Internally

1. **Session Initialization (`StartSession` middleware):** On `web` routes, Laravel reads the encrypted `laravel_session` cookie. If missing or expired, it generates a cryptographically random 40-character session ID.
2. **Server-Side Storage:** Session payloads are serialized and stored in the configured `SESSION_DRIVER` (`database`, `redis`, `file`, or `cookie`), keyed by the session ID. **Only the random ID travels in the cookie**—the payload stays on the server.
3. **Cookie Security Flags:** Laravel enforces `HttpOnly` (prevents JavaScript `document.cookie` theft via XSS), `SameSite=Lax` (blocks most cross-site POST attacks), and `Secure` (`SESSION_SECURE_COOKIE=true` in HTTPS production).
4. **Why `routes/api.php` Omits Sessions:** Pure REST APIs (`routes/api.php`) omit `StartSession` so mobile apps, microservices, and `curl` clients remain stateless, avoid CSRF overhead, and scale horizontally without cookie affinity. *(Exception: Sanctum SPA mode intentionally opts `statefulApi()` into cookie sessions for first-party browser SPAs.)*

```mermaid
sequenceDiagram
    participant Browser
    participant WebMW as StartSession Middleware
    participant Store as Redis / PostgreSQL sessions

    Browser->>WebMW: GET /session-demo (no cookie)
    WebMW->>Store: Create session_id = "abc123..."
    WebMW-->>Browser: Set-Cookie: laravel_session=<encrypted_id>; HttpOnly; SameSite=Lax
    Browser->>WebMW: POST /session-demo (Cookie + _token)
    WebMW->>Store: Read session payload for "abc123..."
    WebMW-->>Browser: 200 OK + Updated Cookie
```

---

## 2. Laravel's Built-In Protection Stack

### 2.1 CSRF (Cross-Site Request Forgery)

- **The Attack:** If a user is logged into `campus.edu` via a session cookie, a malicious third-party site (`evil.com`) can submit a hidden `<form action="https://campus.edu/courses/5/drop" method="POST">`. Because browsers automatically attach cookies to requests targeting `campus.edu`, the server would execute the unintended action.
- **How Laravel Prevents It:** On `web` routes, `VerifyCsrfToken` / `ValidateCsrfToken` generates a per-session secret (`_token`) and rejects state-changing requests (`POST`, `PUT`, `PATCH`, `DELETE`) lacking a matching `_token` or `X-CSRF-TOKEN` header (`419 Page Expired`).
- **Why Bearer-Token APIs Don't Need CSRF:** An `Authorization: Bearer <token>` header is **never** sent automatically by browsers—only explicit client code can attach it, eliminating CSRF by construction.

### 2.2 Hashing vs. Encryption (`Hash` vs. `Crypt`)

| Concept | Purpose | Reversible? | Algorithm in Laravel 13 | Use Case |
| :--- | :--- | :---: | :--- | :--- |
| **Hashing (`Hash`)** | Verify secrets without storing plaintext | **No** (one-way + per-record salt) | `bcrypt` (cost 12+) or `argon2id` | User passwords (`password` cast `'hashed'`) |
| **Encryption (`Crypt`)** | Protect confidential data retrieved later | **Yes** (with `APP_KEY`) | `AES-256-CBC` + `HMAC-SHA256` MAC | Encrypting cookies, sensitive 3rd-party API keys stored in DB |

> **Never confuse the two:** Passwords must **always** be hashed (`Hash::make`), never encrypted (`Crypt::encryptString`). If `APP_KEY` leaks, encrypted passwords can be decrypted; properly hashed passwords remain protected.

### 2.3 SQL Injection & XSS Protection Boundaries

- **SQL Injection:** Eloquent and Query Builder bind parameters via PDO prepared statements (`WHERE code = ?`). Injection only occurs if developers interpolate raw user strings into `DB::raw()`, `whereRaw()`, or `orderByRaw()`.
- **XSS (Cross-Site Scripting):** Blade's `{{ $value }}` runs `htmlspecialchars()` automatically. However, **JSON APIs do not neutralize XSS for web clients**: returning `{"title": "<script>alert(1)</script>"}` is valid JSON, and escaping for HTML is the *browser frontend's* responsibility (`textContent` / React JSX). Still, reject control bytes and validate strict schemas server-side.

---

## 3. Standalone Example (Sessions, CSRF, Hashing & Encryption)

### 3.1 File Structure & Commands

```bash
php artisan make:controller SessionDemoController
```

Notice that sessions and CSRF belong on **`routes/web.php`** (or explicit session-enabled routes), while encryption and hashing work anywhere:

**`app/Http/Controllers/SessionDemoController.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

final class SessionDemoController
{
    public function status(Request $request): JsonResponse
    {
        $visits = (int) $request->session()->get('visits', 0) + 1;
        $request->session()->put('visits', $visits);

        // Encrypt a transient note using APP_KEY (AES-256-CBC + HMAC)
        $sealed = Crypt::encryptString('registrar-internal-note');

        return response()->json([
            'session_id_prefix' => substr($request->session()->getId(), 0, 8),
            'visits' => $visits,
            'csrf_token' => $request->session()->token(),
            'decrypted_note' => Crypt::decryptString($sealed),
        ]);
    }

    public function verifyPassword(Request $request): JsonResponse
    {
        $hash = Hash::make('CampusSecret#2026');

        return response()->json([
            'matches' => Hash::check((string) $request->input('password', ''), $hash),
        ]);
    }
}
```

**`routes/web.php`:**
```php
use App\Http\Controllers\SessionDemoController;
use Illuminate\Support\Facades\Route;

Route::get('/session-demo', [SessionDemoController::class, 'status']);
Route::post('/session-demo/verify', [SessionDemoController::class, 'verifyPassword']);
```

### 3.2 Testing CSRF Protection & Session Cookies with `curl`

```bash
# 1. GET sets session cookie in /tmp/cookies.txt and prints csrf_token
curl -s -c /tmp/cookies.txt http://127.0.0.1:8000/session-demo

# 2. POST WITHOUT X-CSRF-TOKEN header -> rejected with 419!
curl -i -b /tmp/cookies.txt -X POST http://127.0.0.1:8000/session-demo/verify \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"password":"CampusSecret#2026"}'

# 3. POST WITH X-CSRF-TOKEN header -> 200 OK {"matches":true}
curl -i -b /tmp/cookies.txt -X POST http://127.0.0.1:8000/session-demo/verify \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "X-CSRF-TOKEN: <token_from_step_1>" \
  -d '{"password":"CampusSecret#2026"}'
```

---

## 4. Applying It to the Campus Course Management System

For our **Campus Course Management System**:
1. **Stateless API Architecture:** All Campus endpoints live in `routes/api.php` using Bearer tokens (`auth:sanctum`)—zero cookies, zero session state, and zero CSRF friction for mobile/CLI/Postman clients.
2. **Session Fixation & Password Hygiene:** Even if an admin dashboard or future SPA uses cookie auth, Laravel's `User` model casts `'password' => 'hashed'` (automatically using `bcrypt`/`argon2id` via `Hash`) and any session-based login must call `$request->session()->regenerate()` to defeat session fixation attacks.
3. **Encrypted Sensitive Fields:** If a Campus integration ever stores an external academic registry API secret per department, Eloquent's `'encrypted'` cast uses `Crypt` automatically.

---

## 5. Connections to Other Laravel Features

- **Authentication & Sanctum (Chapter 1.14):** Sanctum supports both stateless Bearer tokens (`routes/api.php`) and stateful SPA cookies (`EnsureFrontendRequestsAreStateful` + CSRF).
- **Database Migrations (Chapter 1.9):** `SESSION_DRIVER=database` reads the `sessions` table created by Laravel's default migration.
- **API Security (Chapter 4.5):** Ties CSRF, CORS, password hashing, mass assignment, and SQLi defenses into a full OWASP API Top 10 audit.

---

## 6. Common Mistakes & Corrections

| Mistake | Security/Runtime Risk | Correction |
| :--- | :--- | :--- |
| Disabling CSRF globally (`$middleware->validateCsrfTokens(except: ['*'])`) on `web` routes | Exposes cookie-authenticated users to Cross-Site Request Forgery. | Put stateless APIs in `routes/api.php` (Bearer tokens) instead of disabling CSRF on `web` routes. |
| Using `Crypt::encrypt()` for user passwords | Reversible encryption leaks all passwords if `APP_KEY` is compromised. | Always use `Hash::make()` / `'password' => 'hashed'` cast. |
| Calling `$request->session()` inside `routes/api.php` | Throws `RuntimeException: Session store not set on request.` | Keep `routes/api.php` stateless; store ephemeral state in Redis/PostgreSQL. |
| Leaving `SESSION_SECURE_COOKIE=false` in HTTPS production | Session cookies can be intercepted if a client accidentally hits plain `http://`. | Set `SESSION_SECURE_COOKIE=true` and `SESSION_HTTP_ONLY=true` in production `.env`. |

---

## 7. Best Practices & Security

- Use `Hash::needsRehash($user->password)` on login (handled automatically by Laravel's `EloquentUserProvider::rehashPasswordIfRequired()`) so older hashes transparently upgrade when cost factors increase.
- Configure `BCRYPT_ROUNDS=12` (or `argon2id` in `config/hashing.php`) for production password storage.
- Never store sensitive PII inside unencrypted cookies—keep `config/session.php` `'encrypt' => true` if storing any non-trivial session metadata, or prefer server-side Redis sessions.

---

## 8. Exercises

1. **Session Error Reproduction:** Temporarily call `$request->session()->get('test')` inside an `api.php` route to observe `Session store not set on request` and understand why `api` middleware intentionally omits `StartSession`.
2. **CSRF Verification:** Execute the 3-step `curl` cookie + `X-CSRF-TOKEN` workflow against `/session-demo/verify` and observe `419` vs `200`.
3. **Encryption Integrity Test:** Tamper with one character of a `Crypt::encryptString()` ciphertext and catch `Illuminate\Contracts\Encryption\DecryptException`—proving HMAC prevents padding-oracle/tampering attacks.

---

## 9. Assessment Questions & Answers

**Q1. Why do `routes/api.php` endpoints using Bearer tokens not need CSRF tokens?**  
> **Answer:** CSRF exploits the fact that browsers automatically attach cookies (`laravel_session`) to cross-origin requests. Because `Authorization: Bearer <token>` headers are never sent automatically by browsers, third-party websites cannot forge authenticated Bearer requests.

**Q2. What happens if you call `$request->session()` inside a controller routed through `routes/api.php`?**  
> **Answer:** Laravel throws `RuntimeException: Session store not set on request` because the `api` middleware group intentionally excludes `StartSession`.

**Q3. Why does `Crypt::decryptString()` fail with `DecryptException` if even 1 byte of the payload is altered?**  
> **Answer:** Laravel's encrypter uses **authenticated encryption** (`AES-256-CBC` paired with an `HMAC-SHA256` MAC verified in constant time using `APP_KEY`), rejecting tampered ciphertexts before decryption.

**Q4. Explain session fixation and the single Laravel method that prevents it during session login.**  
> **Answer:** In session fixation, an attacker tricks a victim into logging in with a known session ID cookie. Calling `$request->session()->regenerate()` immediately after authentication issues a brand-new session ID and invalidates the old one.

**Q5. Why must passwords always be hashed with `Hash` rather than encrypted with `Crypt`?**  
> **Answer:** Encryption is two-way and relies on a single shared `APP_KEY`; if `APP_KEY` is leaked, every password can be decrypted. Hashing (`bcrypt`/`argon2id`) is mathematically one-way with unique per-user salts and configurable work factors to resist brute-forcing.

---

## Official References

- [Laravel 13.x Documentation — HTTP Session](https://laravel.com/docs/13.x/session)
- [Laravel 13.x Documentation — CSRF Protection](https://laravel.com/docs/13.x/csrf)
- [Laravel 13.x Documentation — Encryption & Hashing](https://laravel.com/docs/13.x/encryption)

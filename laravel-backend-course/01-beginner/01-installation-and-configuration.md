# Chapter 1.1 — Installation and Configuration

> **Module:** `01-beginner` | **Prerequisites:** Module 0 (`00-foundations`)  
> **Laravel Topics Covered:** Installation, Configuration  
> **Campus Stage:** [Stage 1 — Installation & Configuration](../05-campus-project/stage-01-installation-and-configuration.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Install and verify the complete **PHP 8.5+**, **Composer 2**, **PostgreSQL (`pdo_pgsql`)**, and **Laravel 13.x** toolchain.
2. Explain Laravel 13's slimmed directory structure and how it evolved from Laravel 10 and earlier.
3. Configure `.env`, `APP_KEY`, `config/*.php`, and PostgreSQL connections cleanly across local, testing, and production environments.
4. Explain internally how `php artisan config:cache` compiles configuration—and why calling `env()` outside `config/` breaks production applications.

---

## 1. What It Is & Why It Exists

### 1.1 What It Is

**Laravel Installation** scaffolds a standardized, PSR-4 autoloaded PHP application skeleton pre-wired with routing, configuration loading, database abstraction, testing (`Pest` or `PHPUnit`), and Artisan CLI tooling. **Laravel Configuration** is the layered system that reads environment-specific secrets from `.env` (or OS environment variables) into immutable PHP arrays inside `config/`, keeping code portable across laptops, CI runners, and production containers.

### 1.2 Why It Exists & Problem It Solves

Without standardized installation and configuration:
- Every developer invents a custom folder layout, autoloader, and `.env` parser.
- Secrets (`DB_PASSWORD`, `APP_KEY`, `REDIS_PASSWORD`) risk getting hard-coded into Git repositories.
- Production servers waste CPU re-parsing dozens of `.env` and `config/*.php` files on every HTTP request.

### 1.3 How It Works Internally

1. **Scaffolding (`laravel new` / `composer create-project`):** Composer downloads `laravel/laravel` and `laravel/framework` plus dependencies into `vendor/`, generates `vendor/autoload.php`, runs `@php -r "file_exists('.env') || copy('.env.example', '.env');"`, and runs `php artisan key:generate` to populate a cryptographically random 32-byte AES-256-CBC `APP_KEY` (`base64:...`).
2. **Environment Loading (`Dotenv`):** During framework bootstrap (`LoadEnvironmentVariables`), `vlucas/phpdotenv` parses `.env` into `$_ENV` / `$_SERVER` **only if configuration is not cached** and **only if the variable is not already set by the OS/Docker container**.
3. **Configuration Compilation (`config:cache`):** Running `php artisan config:cache` boots every file in `config/`, evaluates all `env('KEY', 'default')` calls once, and writes a single merged PHP array to `bootstrap/cache/config.php`. On subsequent requests, **Laravel skips reading `.env` completely**—meaning any `env()` call inside a controller, service, or model returns `null`!
4. **Laravel 11–13 Evolution (Historical Note):** In Laravel 10 and older, `app/Http/Kernel.php`, `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, and several default config files lived in userland. Since Laravel 11 (and continuing in **Laravel 13.x**), framework plumbing moved into `bootstrap/app.php` (`Application::configure()`) and `routes/api.php` is opt-in via `php artisan install:api` so minimal apps stay lean.

### 1.4 Real-World Analogy

Think of `.env` as the **Campus Registrar's Sealed Envelope of Credentials** handed to each campus building:
- The **blueprints** (`config/database.php`, `app/`, `routes/`) are identical across every campus branch and live in Git.
- The **sealed envelope** (`.env`) holds the building's specific vault password (`DB_PASSWORD`) and master seal (`APP_KEY`) and is **never photocopied into Git**.
- Before opening day (`config:cache`), the building manager reads every sealed envelope once, laminates a single master reference sheet (`bootstrap/cache/config.php`), and locks the original envelopes away. Anyone trying to read the envelope directly afterward (`env()`) finds an empty desk; everyone reads from the laminated master sheet (`config('database.connections.pgsql.host')`).

---

## 2. File Structure & Essential Artisan Commands

### 2.1 Required PHP 8.5+ Extensions

Laravel 13 requires PHP 8.3+ (our curriculum standardizes on **PHP 8.5+**) and the following extensions:

```text
ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl, pcre, pdo, pdo_pgsql, session, tokenizer, xml, zip, redis (ext-redis or predis)
```

Verify from your terminal:

```bash
php -v
php -m
composer -V
laravel -V
psql --version
```

### 2.2 Scaffolding & Inspecting a Project

```bash
# Option A: Using global Laravel Installer
composer global require laravel/installer
laravel new campus-api --pest --no-interaction

# Option B: Direct Composer create-project
composer create-project laravel/laravel campus-api

cd campus-api

# Enable stateless API routing (creates routes/api.php & installs Laravel Sanctum)
php artisan install:api

# Inspect environment, drivers, PHP version, and cache state
php artisan about

# Inspect resolved config using dot notation (never guess what value won)
php artisan config:show database.default
php artisan config:show database.connections.pgsql
```

### 2.3 Core Directory Anatomy (Laravel 13.x)

| Path | Responsibility | Tracked in Git? |
| :--- | :--- | :---: |
| `app/` | Controllers, Models, Services, Policies, Jobs, Enums | Yes |
| `bootstrap/app.php` | Routing, middleware, and exception configuration | Yes |
| `bootstrap/providers.php` | Application service provider registry | Yes |
| `bootstrap/cache/` | Compiled config, routes, events, and package manifest | **No** (`.gitignore`) |
| `config/` | Typed config files (`app.php`, `database.php`, `sanctum.php`, etc.) | Yes |
| `database/` | Migrations, seeders, factories | Yes |
| `public/index.php` | Single HTTP entry point | Yes |
| `routes/` | `web.php`, `api.php`, `console.php`, `channels.php` | Yes |
| `storage/` | Logs, local/private uploads, framework cache | **No** (`.gitignore`) |
| `tests/` | Pest/PHPUnit feature, unit, and architecture tests | Yes |
| `vendor/` | Composer dependencies | **No** (`.gitignore`) |
| `.env` | Machine-local environment secrets | **No** (`.gitignore`) |
| `.env.example` | Sanitized template documenting required env keys | Yes |

---

## 3. Standalone Example: Custom Configuration & `config:cache` Proof

Before wiring Campus endpoints, create a standalone custom configuration file (`config/academic.php`) to observe how `env()` -> `config()` -> `config:cache` behaves.

### 3.1 Code

**`.env` (local secret/setting):**
```dotenv
ACADEMIC_CURRENT_TERM="2026-FALL"
ACADEMIC_MAX_CREDITS=21
```

**`.env.example` (committed template—blank or safe defaults only):**
```dotenv
ACADEMIC_CURRENT_TERM=
ACADEMIC_MAX_CREDITS=21
```

**`config/academic.php`:**
```php
<?php

declare(strict_types=1);

return [
    'current_term' => env('ACADEMIC_CURRENT_TERM', '2026-SPRING'),
    'max_credits'  => (int) env('ACADEMIC_MAX_CREDITS', 18),
];
```

### 3.2 Verifying via Artisan & Tinker

```bash
php artisan config:show academic
```

Expected output:
```text
  academic.current_term ........................... 2026-FALL
  academic.max_credits ............................ 21
```

Now test what happens when config is cached:

```bash
php artisan config:cache
php artisan tinker --execute 'var_dump(env("ACADEMIC_CURRENT_TERM"), config("academic.current_term"));'
```

Output:
```text
NULL
string(9) "2026-FALL"
```

Notice `env("ACADEMIC_CURRENT_TERM")` returned **`NULL`** while `config("academic.current_term")` returned `"2026-FALL"`! Clear the cache during local development whenever finished testing:

```bash
php artisan config:clear
```

---

## 4. Applying It to the Campus Course Management System

In **Stage 1**, we configure our Campus API for **PHP 8.5+**, **PostgreSQL**, **Redis**, and **UTC timezones**.

### 4.1 `.env` PostgreSQL & Application Settings

```dotenv
APP_NAME="Campus Course Management API"
APP_ENV=local
APP_KEY=base64:generated_by_artisan_key_generate
APP_DEBUG=true
APP_TIMEZONE=UTC
APP_URL=http://127.0.0.1:8000

LOG_CHANNEL=stack
LOG_LEVEL=debug

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=campus_api
DB_USERNAME=campus_user
DB_PASSWORD=secret_local_password

SESSION_DRIVER=database
QUEUE_CONNECTION=redis
CACHE_STORE=redis

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### 4.2 `config/campus.php` (Campus Domain Settings)

```php
<?php

declare(strict_types=1);

return [
    'registration' => [
        'open' => (bool) env('CAMPUS_REGISTRATION_OPEN', true),
        'max_courses_per_student' => (int) env('CAMPUS_MAX_COURSES_PER_STUDENT', 6),
    ],
    'api' => [
        'per_page_default' => 15,
        'per_page_max' => 100,
    ],
];
```

### 4.3 Step-by-Step Execution Trace (`php artisan serve` + `/api/v1/health`)

1. Client calls `GET http://127.0.0.1:8000/up` (Laravel 13's built-in framework health endpoint defined in `bootstrap/app.php`) or our custom `GET /api/v1/health`.
2. `public/index.php` boots `bootstrap/app.php`.
3. `LoadEnvironmentVariables` loads `.env` (or `LoadConfiguration` loads `bootstrap/cache/config.php` if cached).
4. `config('database.connections.pgsql')` supplies PostgreSQL host, port `5432`, database `campus_api`, `search_path => 'public'`, and `sslmode`.
5. Laravel returns `200 OK` JSON without touching session cookies or CSRF tokens because the route lives in `routes/api.php`.

---

## 5. Connections to Other Laravel Features

- **Request Lifecycle (Chapter 1.2):** `LoadEnvironmentVariables` and `LoadConfiguration` are the first two HTTP/Console kernel bootstrappers.
- **Database Migrations (Chapter 1.9):** `php artisan migrate` reads `config('database.default')` to connect to PostgreSQL.
- **Encryption & Sanctum (Chapters 1.5 & 1.14):** `APP_KEY` signs cookies, encrypts payloads (`Crypt`), and signs signed URLs (`URL::temporarySignedRoute`).
- **Deployment & Docker (Chapters 4.8–4.9):** Production containers inject environment variables via Docker/Secrets and execute `php artisan config:cache` during container startup.

---

## 6. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Calling `env('CAMPUS_KEY')` inside a controller or service | Returns `null` in production as soon as `php artisan config:cache` runs. | Map `env()` exclusively inside `config/*.php` and read `config('campus.key')` in app code. |
| Committing `.env` to Git | Permanently leaks `APP_KEY`, DB credentials, and API tokens in Git history. | Keep `.env` in `.gitignore`; commit `.env.example` with blank secrets; rotate leaked keys immediately. |
| Forgetting `(int)` or `(bool)` casts in `config/*.php` | `.env` values are parsed as strings (`"false"` is truthy in PHP!). | Cast explicitly: `(int) env('...', 10)` or use `filter_var(..., FILTER_VALIDATE_BOOL)` / `(bool)` carefully. *(Note: `vlucas/phpdotenv` converts literal `true`/`false` in `.env`, but OS env vars in Docker are always raw strings!)* |
| Editing `.env` while `config:cache` is active locally | Changes appear ignored because `bootstrap/cache/config.php` takes precedence. | Run `php artisan config:clear` locally (only cache config in production/CI). |
| Missing `pdo_pgsql` extension | `php artisan migrate` throws `could not find driver`. | Enable `extension=pdo_pgsql` and `extension=pgsql` in `php.ini` and verify with `php -m`. |

---

## 7. Best Practices & Security

- **Rotate `APP_KEY` carefully:** Changing `APP_KEY` invalidates all encrypted data (`Crypt::encrypt`), existing signed URLs, and session cookies. Generate a fresh key per environment (`local`, `staging`, `prod`), never share one key across environments.
- **Keep `.env.example` synchronized:** Whenever you add an `env()` key in `config/*.php`, add the blank key to `.env.example` in the same commit so clean-clone deployments never miss a setting.
- **Verify `APP_DEBUG=false` and `APP_ENV=production`** on every deployed environment.
- **Pin `composer.lock` in Git:** Commit `composer.lock` so every developer and CI runner installs identical package versions via `composer install --no-interaction`.

---

## 8. Exercises

1. **Toolchain & Driver Check:** Run `php -m` and verify `pdo_pgsql`, `mbstring`, `openssl`, `xml`, and `curl` are loaded. Run `php artisan about` in a fresh Laravel 13 project and record the environment block.
2. **Docker String Env Trap:** Write a 3-line PHP snippet testing `$_ENV['FEATURE_FLAG'] = 'false';`—demonstrate why `(bool) 'false'` evaluates to `true` in PHP and how `filter_var('false', FILTER_VALIDATE_BOOL)` fixes it.
3. **Config Cache Verification:** Create `config/campus.php`, read it via `php artisan config:show campus`, run `php artisan config:cache`, prove `env()` returns `null` in Tinker while `config()` succeeds, and then run `php artisan config:clear`.

---

## 9. Assessment Questions & Answers

**Q1. Why does calling `env('MAIL_FROM_ADDRESS')` inside a `Mailable` work locally on your laptop and silently return `null` in production?**  
> **Answer:** Production deployments run `php artisan config:cache`, which compiles all `config/*.php` files into `bootstrap/cache/config.php` and skips loading `.env` on subsequent requests. Any `env()` call outside `config/*.php` therefore returns `null`. Reading `config('mail.from.address')` works in both cached and uncached modes.

**Q2. What is stored in `APP_KEY`, and what breaks if you leak it or rotate it carelessly?**  
> **Answer:** `APP_KEY` is the symmetric AES-256 secret used by Laravel's encrypter (`Crypt`), cookie encryption, signed URL HMAC signatures, and CSRF/session security. Leaking it lets attackers forge signed URLs and decrypt encrypted payloads; rotating it without migration invalidates existing encrypted database values and active sessions.

**Q3. In Laravel 13, what command sets up `routes/api.php` and why does a fresh `laravel new` omit it by default?**  
> **Answer:** `php artisan install:api` creates `routes/api.php`, registers it in `bootstrap/app.php`, and installs Laravel Sanctum. Fresh Laravel 11–13 installations omit API scaffolding until needed to keep minimal web/CLI applications lean.

**Q4. In Docker/Kubernetes production environments, why do `(bool) env('MY_FLAG')` checks sometimes evaluate `'false'` as `true`?**  
> **Answer:** Container orchestration passes environment variables as raw OS strings (`"false"`). In PHP, any non-empty string other than `"0"` is truthy, so `(bool) "false"` is `true`. Use `filter_var(env('MY_FLAG'), FILTER_VALIDATE_BOOL)` or rely on Laravel's internal `Env::get()` boolean parsing when `Dotenv` handles `.env` values.

**Q5. Why must `composer.lock` be committed to Git while `vendor/` and `.env` are ignored?**  
> **Answer:** `composer.lock` guarantees deterministic, reproducible dependency resolution across teammates, CI, and production (`composer install`). `vendor/` is large and regenerated cleanly from `composer.lock`, while `.env` contains machine-specific secrets that must never enter version control.

---

## Official References

- [Laravel 13.x Documentation — Installation](https://laravel.com/docs/13.x/installation)
- [Laravel 13.x Documentation — Configuration](https://laravel.com/docs/13.x/configuration)
- [Laravel 13.x Documentation — Directory Structure](https://laravel.com/docs/13.x/structure)

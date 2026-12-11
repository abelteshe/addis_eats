# Chapter 1.2 — Request Lifecycle & Service Providers

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/01-installation-and-configuration.md](./01-installation-and-configuration.md)  
> **Laravel Topics Covered:** Request Lifecycle, Service Providers  
> **Campus Stage:** [Stage 1 — Installation & Configuration](../05-campus-project/stage-01-installation-and-configuration.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Trace every phase of a Laravel 13.x HTTP request from `public/index.php` to response emission and `terminate()`.
2. Explain the six HTTP Kernel bootstrappers and where exceptions, config, facades, and providers initialize.
3. Distinguish `register()` from `boot()` inside a **Service Provider** and know what breaks if you touch database/routes inside `register()`.
4. Register providers in `bootstrap/providers.php`, use deferred providers / `ShouldDefer`, and understand how **Facades** resolve container bindings under the hood.

---

## 1. The Request Lifecycle

### 1.1 What It Is & Why It Exists

The **Laravel Request Lifecycle** is the deterministic pipeline that transforms a raw incoming HTTP request into a structured HTTP response—and tears down/terminates cleanly afterward.

Understanding this lifecycle eliminates framework "magic": when a bug produces a `401`, `404`, `422`, or `500`, you know **the exact stage** where execution stopped.

### 1.2 How It Works Internally (Laravel 13.x)

Every HTTP request enters through **`public/index.php`**—never directly into `routes/` or `app/`:

1. **Autoloader & Microtime (`public/index.php`):** Loads `vendor/autoload.php` and checks for maintenance mode (`storage/framework/maintenance.php`).
2. **Application Creation (`bootstrap/app.php`):** Calls `Application::configure(basePath: dirname(__DIR__))` with `->withRouting(...)`, `->withMiddleware(...)`, and `->withExceptions(...)`, returning the IoC Container (`Illuminate\Foundation\Application`).
3. **Request Capture & Handling:** `index.php` calls `$app->handleRequest(Request::capture())`. `Request::capture()` reads PHP globals (`$_GET`, `$_POST`, `$_SERVER`, `php://input`) into a Symfony-backed `Illuminate\Http\Request`.
4. **HTTP Kernel Bootstrapping:** Before any middleware or route runs, the HTTP Kernel runs six ordered bootstrappers:
   - `LoadEnvironmentVariables` (reads `.env` if not cached)
   - `LoadConfiguration` (loads `config/*.php` or `bootstrap/cache/config.php`)
   - `HandleExceptions` (registers PHP error/exception handlers)
   - `RegisterFacades` (registers alias loader and clears resolved facade instances)
   - `RegisterProviders` (calls `register()` on all framework, package, and `bootstrap/providers.php` providers)
   - `BootProviders` (calls `boot()` on all registered providers)
5. **Global Middleware -> Router -> Route Middleware -> Controller:** The request passes inward through global middleware, matches a route (`routes/api.php` or `routes/web.php`), passes through route/group middleware (`auth:sanctum`, `throttle`), resolves controller dependencies via the Service Container, and returns a `Response`.
6. **Response Emission & `terminate()`:** The response unwinds outward through middleware, sends HTTP headers and JSON body to Nginx/client, and executes any **terminable middleware** (`terminate($request, $response)`) for deferred logging/cleanup.

```mermaid
flowchart TD
    A["public/index.php"] --> B["bootstrap/app.php (Application::configure)"]
    B --> C["Request::capture()"]
    C --> D["Kernel Bootstrappers: Env -> Config -> Exceptions -> Facades"]
    D --> E["RegisterProviders: register()"]
    E --> F["BootProviders: boot()"]
    F --> G["Global Middleware Pipeline"]
    G --> H["Router Dispatch (routes/api.php)"]
    H --> I["Route Middleware (auth:sanctum, throttle)"]
    I --> J["Controller / FormRequest / Eloquent / Resource"]
    J --> K["Response Unwinds & Sent to Client"]
    K --> L["Terminable Middleware terminate()"]
```

### 1.3 Real-World Analogy

Think of the lifecycle like an **airport international departure**:
- `public/index.php` is the single terminal entrance.
- **Bootstrappers** turn on building power, security cameras (`HandleExceptions`), and staff radios (`RegisterProviders` -> `BootProviders`) *before* any passenger enters security.
- **Global & Route Middleware** are passport control and boarding-gate checks (`401` / `403` / `429`).
- **The Controller** is the gate agent assigning your seat and printing your boarding pass (`200` / `201`).
- **`terminate()`** is the post-departure flight log filed after the plane has already pushed back from the gate.

---

## 2. Service Providers

### 2.1 What It Is & Problem It Solves

**Service Providers** are the central bootstrapping hub of every Laravel application and third-party package. Without them, your application would have to manually wire database connections, cache drivers, route files, event listeners, and interface bindings inside one giant startup script.

### 2.2 `register()` vs. `boot()` — The Golden Rule

Every Service Provider extends `Illuminate\Support\ServiceProvider` and exposes two lifecycle methods:

| Method | When It Runs | What Belongs Here | What Is Forbidden Here |
| :--- | :--- | :--- | :--- |
| **`register()`** | Phase 1 — While other providers are still registering | `$this->app->bind(...)`, `$this->app->singleton(...)`, `$this->mergeConfigFrom(...)` | **Never** access routes, DB, other services, or `Auth`/`Log`/`Gate` facades—they may not be registered yet! |
| **`boot()`** | Phase 2 — **After** every single provider's `register()` has finished | `Gate::define(...)`, `Model::preventLazyLoading()`, `RateLimiter::for(...)`, `Event::listen(...)`, route macros | Heavy I/O queries on every request (hurts CLI & HTTP latency!) |

### 2.3 Registration & Package Auto-Discovery

- **Application providers** are listed in **`bootstrap/providers.php`** (in Laravel 10 and earlier, this lived in `config/app.php` `'providers' => [...]`).
- **Package providers** are discovered automatically via each package's `composer.json` under `"extra": { "laravel": { "providers": [...] } }` and cached in `bootstrap/cache/packages.php` during `php artisan package:discover`.
- **Deferred Providers:** Implementing `Illuminate\Contracts\Support\DeferrableProvider` and returning `provides(): array` tells Laravel not to instantiate that provider until a class in `provides()` is actually requested from the container—reducing boot overhead on unrelated requests.

### 2.4 How Facades Work Under the Hood

A **Facade** (`Log::info()`, `Cache::get()`, `DB::transaction()`) looks like a static method call, yet it is **not** global static state. Every Facade extends `Illuminate\Support\Facades\Facade` and implements `getFacadeAccessor()` (e.g., returning `'log'`). When you call `Log::info(...)`, PHP invokes `__callStatic()`, which asks the Service Container (`app('log')`) for the underlying bound instance and forwards the call. That is why `Log::shouldReceive(...)` works seamlessly in tests!

---

## 3. File Structure & Artisan Commands

```bash
# Generate a new Service Provider (automatically registered in bootstrap/providers.php)
php artisan make:provider AcademicServiceProvider

# Inspect registered providers and framework state
php artisan about
```

Generated file location: `app/Providers/AcademicServiceProvider.php`, registered in `bootstrap/providers.php`.

---

## 4. Standalone Example: Contract Binding via a Service Provider

Suppose we want an academic term-code generator whose algorithm can be swapped via config without touching callers.

### 4.1 Code

**`app/Contracts/TermCodeGenerator.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Contracts;

interface TermCodeGenerator
{
    public function currentTermCode(): string;
}
```

**`app/Services/SemesterTermCodeGenerator.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\TermCodeGenerator;

final class SemesterTermCodeGenerator implements TermCodeGenerator
{
    public function __construct(private readonly string $prefix) {}

    public function currentTermCode(): string
    {
        return sprintf('%s-%s', $this->prefix, now('UTC')->format('Y'));
    }
}
```

**`app/Providers/AcademicServiceProvider.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\TermCodeGenerator;
use App\Services\SemesterTermCodeGenerator;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;

final class AcademicServiceProvider extends ServiceProvider implements DeferrableProvider
{
    public function register(): void
    {
        $this->app->singleton(TermCodeGenerator::class, function ($app): TermCodeGenerator {
            return new SemesterTermCodeGenerator(
                prefix: (string) $app['config']->get('academic.term_prefix', 'FALL'),
            );
        });
    }

    public function boot(): void
    {
        // Only runs when TermCodeGenerator is actually resolved (because of DeferrableProvider)
    }

    /**
     * @return array<int, class-string>
     */
    public function provides(): array
    {
        return [TermCodeGenerator::class];
    }
}
```

Verify resolution in Tinker:

```bash
php artisan tinker --execute 'echo app(\App\Contracts\TermCodeGenerator::class)->currentTermCode() . PHP_EOL;'
```

Expected output:
```text
FALL-2026
```

---

## 5. Applying It to the Campus Course Management System

In `app/Providers/AppServiceProvider.php` of our Campus API, `boot()` is where we enforce framework-wide safety invariants early in development:

```php
<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind domain interfaces here
    }

    public function boot(): void
    {
        // Prevent N+1 lazy loading bugs & silent mass-assignment mistakes in local/testing
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
    }
}
```

### Step-by-Step Execution Trace

1. Request hits `public/index.php` -> `bootstrap/app.php`.
2. `RegisterProviders` executes `register()` on `AppServiceProvider` and all framework providers (database, routing, cache, Sanctum).
3. `BootProviders` executes `AppServiceProvider::boot()`, turning on strict Eloquent lazy-loading protection in non-production environments—*before* any controller or Eloquent query executes.
4. Router dispatches to a Campus endpoint, executes controller/service logic, and emits JSON.

---

## 6. Connections to Other Laravel Features

- **Routing & Middleware (Chapters 1.3–1.4):** Configured in `bootstrap/app.php` (`withRouting`, `withMiddleware`), executed right after `BootProviders`.
- **Service Container & DI (Chapter 4.1):** `register()` populates the container bindings that controllers and queued jobs inject.
- **Authorization Gates & Rate Limiters (Chapters 1.4 & 1.14):** Defined inside `AppServiceProvider::boot()` because `Gate` and `RateLimiter` facades are available only after `RegisterProviders` completes.
- **Package Development (Chapter 3.13):** Every Composer Laravel package ships a `ServiceProvider` discovered via `composer.json`.

---

## 7. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Calling `DB::`, `Gate::`, or `Route::` inside `register()` | Those services may not be registered yet, throwing `Target class does not exist` or `Call to a member function on null`. | Put bindings in `register()`; put `Gate`, `Model::`, `RateLimiter::`, and event hooks in `boot()`. |
| Running database queries directly in `AppServiceProvider::boot()` | Executes on *every* Artisan command (`composer install`, `config:cache`, tests)—even before migrations exist! | Never query DB tables unconditionally in `boot()`. |
| Creating a `ServiceProvider` manually without registering it | Laravel ignores the class until it appears in `bootstrap/providers.php`. | Use `php artisan make:provider` or add it to `bootstrap/providers.php`. |
| Using `DeferrableProvider` on a provider whose `boot()` must run on every request (e.g., `Gate` definitions) | Deferred providers do not boot unless one of `provides()` is resolved! | Never implement `DeferrableProvider` if `boot()` registers global listeners, gates, or macros. |

---

## 8. Best Practices & Security

- Enable `Model::preventLazyLoading(! $this->app->isProduction())` in `AppServiceProvider::boot()` from Day 1 so N+1 query bugs crash loudly during local testing instead of slowing down production.
- Keep `public/` strictly limited to `index.php`, `robots.txt`, and public build assets—never store `.env`, logs, or private uploads under `public/`.
- Remember that `php artisan optimize` caches config, routes, events, and views in production, which relies on `bootstrap/providers.php` and `bootstrap/app.php` staying free of dynamic closures that cannot serialize (closures inside `routes/*.php` prevent `route:cache`!).

---

## 9. Exercises

1. **Lifecycle Debug Drill:** Add a temporary `\Log::debug('step')` in `AppServiceProvider::register()`, `AppServiceProvider::boot()`, and a route closure in `routes/api.php`. Call the endpoint with `curl` and inspect `storage/logs/laravel.log` to prove exact execution order.
2. **Deferred Provider Verification:** Create `AcademicServiceProvider` implementing `DeferrableProvider`. Prove in `routes/api.php` that `boot()` does *not* execute on `/api/v1/health`, and *does* execute when `app(TermCodeGenerator::class)` is resolved.
3. **Lab Assignment:** Complete **Stage 1** in [05-campus-project/stage-01-installation-and-configuration.md](../05-campus-project/stage-01-installation-and-configuration.md).

---

## 10. Assessment Questions & Answers

**Q1. What happens in `public/index.php` and `bootstrap/app.php` before any route or controller code runs?**  
> **Answer:** `public/index.php` loads Composer's autoloader, checks maintenance mode, boots `Application::configure()` from `bootstrap/app.php`, and calls `handleRequest(Request::capture())`. The HTTP Kernel then runs six bootstrappers: environment loading, config loading, exception handling, facade registration, provider `register()`, and provider `boot()`.

**Q2. Why does calling `Gate::define(...)` inside `register()` instead of `boot()` risk crashing?**  
> **Answer:** During the `register()` phase, Laravel has not finished registering all core service providers. The `Gate` service or its dependencies may not be bound yet. `boot()` runs strictly *after* all providers have completed `register()`.

**Q3. Explain what a Facade like `Log::info()` actually does under the hood.**  
> **Answer:** Facades extend `Illuminate\Support\Facades\Facade` and map a static call via `__callStatic()` to a named binding inside Laravel's Service Container (`getFacadeAccessor()` -> `app('log')`). It is a convenient proxy to a container-managed instance, not a static global class.

**Q4. When should a Service Provider *not* implement `DeferrableProvider`?**  
> **Answer:** Whenever its `boot()` method registers global side effects needed on every request—such as `Gate` policies, `RateLimiter` rules, event listeners, or `Model::preventLazyLoading()`. Deferred providers only boot when one of their `provides()` bindings is explicitly resolved.

**Q5. Why must `Model::preventLazyLoading()` receive `! $this->app->isProduction()` rather than `true` unconditionally?**  
> **Answer:** In local/testing environments, throwing `LazyLoadingViolationException` catches N+1 bugs immediately. In production, throwing a `500` exception on a missed `with()` relationship degrades user experience—instead, pair `handleLazyLoadingViolationUsing()` in production to log a warning while keeping the endpoint alive.

---

## Official References

- [Laravel 13.x Documentation — Request Lifecycle](https://laravel.com/docs/13.x/lifecycle)
- [Laravel 13.x Documentation — Service Providers](https://laravel.com/docs/13.x/providers)
- [Laravel 13.x Documentation — Facades](https://laravel.com/docs/13.x/facades)

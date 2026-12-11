# Chapter 4.1 — Service Container & Dependency Injection Internals

> **Module:** `04-expert` | **Prerequisites:** Modules 0–3  
> **Laravel Topics Covered:** Service Container, Dependency Injection

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain how `Illuminate\Container\Container` resolves dependency graphs recursively using **PHP Reflection (`ReflectionClass`)** and circular-dependency detection.
2. Choose accurately between **`bind()`**, **`singleton()`**, **`scoped()`**, and **`instance()`**—and prevent stateful memory leaks under **Laravel Octane** and queue workers.
3. Implement **Contextual Binding** (`when()->needs()->give()`), **Container Tagging** (`tag()` / `tagged()`), and **Decorator extension** (`extend()`).
4. Eliminate the **Service Locator anti-pattern** (`app(...)` inside domain classes) in favor of explicit constructor injection.

---

## 1. What It Is, Why It Exists & Problem It Solves

**Dependency Injection (DI)** is the practice of passing a class's required collaborators from outside (typically via `__construct`) rather than instantiating them internally with `new` or fetching them globally. Laravel's **Service Container (`Illuminate\Container\Container`)** is the Inversion of Control (IoC) engine that automates building and wiring those object graphs.

Without a Service Container:
- Swapping a real HTTP client (`HttpRegistryClient`) for a deterministic fake in tests (`FakeRegistryClient`) forces rewriting every caller.
- Constructing deeply nested objects (`Controller -> Action -> Policy -> Cache -> Logger`) requires brittle manual factory glue across dozens of files.

### 1.1 How It Works Internally

`Illuminate\Foundation\Application` extends `Illuminate\Container\Container`. When Laravel calls `$container->make(EnrollStudentAction::class)`:

1. **Instance / Scoped Cache Lookup:** Checks `$this->instances[$abstract]`. If present, returns the existing object immediately.
2. **Concrete Resolution (`getConcrete`):** Looks up explicit `$this->bindings[$abstract]` (or contextual overrides for the current `$buildStack` parent!).
3. **Reflection Auto-Resolution (`build()`):** Creates `new ReflectionClass($concrete)`. Verifies `isInstantiable()` (throws `BindingResolutionException` for unbound interfaces or abstract classes).
4. **Recursive Parameter Wiring (`resolveDependencies()`):** Loops over `__construct()` parameters:
   - Class/interface type hints trigger recursive `$this->make($className)`.
   - Primitive parameters (`string $prefix`) check `$this->with` overrides, contextual `give(...)` values, or default values.
5. **Circular Guard (`$this->buildStack`):** Tracks currently-constructing classes so `A -> B -> A` throws an explicit `BindingResolutionException` instead of infinite recursion.

```mermaid
flowchart TD
    Req["container->make(Abstract)"] --> Inst{"In instances[]?"}
    Inst -->|Yes| Ret["Return Existing Instance"]
    Inst -->|No| Bind["Resolve Concrete via bindings[] or Contextual Map"]
    Bind --> Refl["ReflectionClass::getConstructor()"]
    Refl --> Params["For Each Typed Parameter: recursive make()"]
    Params --> New["newInstanceArgs()"]
    New --> Share{"shared / singleton / scoped?"}
    Share -->|Yes| Save["Store in instances[] (+ scopedInstances[])"]
    Share -->|No| Ret2["Return Fresh Instance"]
```

### 1.2 Real-World Analogy

Think of the Service Container as a **Campus Facilities Dispatcher**:
- When a Lecturer walks into a lecture hall (`Controller`), they don't build the projector or wire the electricity (`new PostgresConnection()`). Their syllabus (`__construct` type hints) states *"I need a `Projector` and `Whiteboard`."*
- The Dispatcher (`Container`) reads that list (`ReflectionClass`), supplies the exact room-configured projector (**Contextual Binding**), ensures temporary whiteboard notes are wiped between classes (**`scoped()`**), while keeping the building's electrical transformer shared permanently (**`singleton()`**).

---

## 2. Lifetimes: `bind` vs. `singleton` vs. `scoped`

| Method | Lifetime | Safe for Request-Mutable State? | Octane / `queue:work` Behavior |
| :--- | :--- | :---: | :--- |
| **`bind()`** | Fresh instance on **every** `make()` | Yes | Destroyed after use |
| **`singleton()`** | **One shared instance** for the entire PHP process lifetime | **NO!** | **Persists across HTTP requests in Octane & across jobs in `queue:work`!** |
| **`scoped()`** | One instance **per HTTP request or queued job** | Yes (within 1 request) | Automatically flushed by `forgetScopedInstances()` between requests/jobs |

> **Senior Octane/Worker Trap:** Binding a class holding `private ?User $actor = null;` as a `singleton()` leaks User A's identity into User B's request under Laravel Octane (FrankenPHP/Swoole)! Always use `scoped()` for per-request/per-job state and keep `singleton()` strictly for stateless services.

---

## 3. Standalone Example: Contextual Binding, Tagging & Decorators

### 3.1 File Structure & Commands

```bash
php artisan make:provider ContainerDemoProvider
```

```text
app/
├── Contracts/HealthProbe.php
├── Probes/ (PostgresProbe.php, RedisProbe.php)
└── Providers/ContainerDemoProvider.php
```

**`app/Contracts/HealthProbe.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Contracts;

interface HealthProbe
{
    public function name(): string;
    public function isHealthy(): bool;
}
```

**`app/Services/HealthAggregator.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\HealthProbe;

final class HealthAggregator
{
    /** @var array<int, HealthProbe> */
    private readonly array $probes;

    public function __construct(HealthProbe ...$probes)
    {
        $this->probes = $probes;
    }

    /**
     * @return array<string, bool>
     */
    public function report(): array
    {
        $results = [];
        foreach ($this->probes as $probe) {
            $results[$probe->name()] = $probe->isHealthy();
        }

        return $results;
    }
}
```

**`app/Providers/ContainerDemoProvider.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Providers;

use App\Probes\PostgresProbe;
use App\Probes\RedisProbe;
use App\Services\HealthAggregator;
use Illuminate\Support\ServiceProvider;

final class ContainerDemoProvider extends ServiceProvider
{
    public function register(): void
    {
        // 1. Tag multiple probes so new probes auto-register into HealthAggregator
        $this->app->tag([PostgresProbe::class, RedisProbe::class], 'campus.probes');

        $this->app->bind(HealthAggregator::class, function ($app): HealthAggregator {
            return new HealthAggregator(...$app->tagged('campus.probes'));
        });
    }
}
```

---

## 4. Applying It to the Campus Course Management System

In the Campus API:
1. **Per-request actor context (`scoped`):** Any `CampusAuditContext` holding the current `request_id` and acting `User` is bound via `$this->app->scoped(...)` so it stays isolated across Octane requests and queued jobs.
2. **Contextual Binding:** `AssignLecturerAction` and `EnrollStudentAction` can each receive distinct `AuditChannel` implementations via `$this->app->when(...)->needs(...)->give(...)`.
3. **Decorator Extension (`extend`):** Wrap `DepartmentDirectory` with `CachedDepartmentDirectory` transparently in `AppServiceProvider::register()` without modifying any controller injecting `DepartmentDirectory`.

### Step-by-Step Execution Trace

1. HTTP request arrives at `EnrollmentController::__construct(EnrollStudentAction $action)`.
2. Container checks `bindings[]`, builds `EnrollStudentAction` via `ReflectionClass`, recursively resolves `CourseCapacityPolicy` and `scoped` `CampusAuditContext`.
3. Request finishes; Laravel calls `$app->forgetScopedInstances()`, discarding `CampusAuditContext` while preserving stateless `singleton` services (`Logger`, `RedisManager`).

---

## 5. Connections, Mistakes & Best Practices

- **Connections:** Powers `Service Providers` (Chapter 1.2), `Contracts` (Chapter 3.7), `SOLID` (Chapter 4.2), and `Laravel Octane` (Chapter 4.7).
- **Common Mistakes:**
  - Calling `app(CoursePolicy::class)` inside domain methods (**Service Locator anti-pattern**)—hides dependencies and prevents clean constructor unit testing.
  - Injecting `Illuminate\Http\Request` into a `singleton()` constructor (captures the *first* HTTP request permanently!).
  - Binding primitive strings without `->needs('$apiKey')->giveConfig('services.registry.token')`.
- **Best Practices & Security:** Prefer constructor injection everywhere; use `scoped()` over `singleton()` whenever a class holds any mutable property; never store sensitive secrets in long-lived shared objects across tenants/users.

---

## 6. Exercises

1. **Lifetime Proof:** Bind a `RequestCounter` class first as `singleton()`, then as `scoped()`, resolve it twice in one test/route, then call `app()->forgetScopedInstances()` and resolve again—verify the `scoped` counter resets while `singleton` persists.
2. **Decorator Challenge:** Implement `DepartmentReader` interface + `DatabaseDepartmentReader`, then wrap it with `CachedDepartmentReader` using `$this->app->extend(...)` without modifying any controller.

---

## 7. Assessment Questions & Answers

**Q1. What is the critical difference between `$this->app->singleton()` and `$this->app->scoped()`?**  
> **Answer:** `singleton()` shares one instance for the entire PHP process lifetime (surviving across requests in Octane and across jobs in `queue:work`). `scoped()` acts as a singleton for one HTTP request or queued job and is automatically cleared afterward.

**Q2. How does Laravel instantiate `DepartmentController(DepartmentDirectory $dir)` without manual configuration?**  
> **Answer:** `Container::build()` inspects the constructor via `ReflectionClass`, resolves concrete class type hints recursively, and throws `BindingResolutionException` if an unbound interface or scalar has no default.

**Q3. Why is injecting `Request` into a `singleton` service a severe production bug?**  
> **Answer:** Because the `singleton` retains the exact `Request` object from the very first HTTP call processed by that worker, causing every subsequent caller to read the first user's headers/input!

**Q4. When is `Container::tag()` cleaner than manually passing an array of classes?**  
> **Answer:** When extending an extensible pipeline (health probes, enrollment rules, export formatters)—new implementations can be tagged in a Service Provider without modifying the aggregator's source code (Open/Closed Principle).

---

## Official References

- [Laravel 13.x Documentation — Service Container](https://laravel.com/docs/13.x/container)

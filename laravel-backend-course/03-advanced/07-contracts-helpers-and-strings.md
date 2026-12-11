# Chapter 3.7 — Contracts, Helpers, and String Manipulation

> **Module:** `03-advanced` | **Prerequisites:** Modules 1–2  
> **Laravel Topics Covered:** Contracts, Helpers, Strings

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain **Laravel Contracts (`Illuminate\Contracts\*`)** as decoupled interfaces and contrast injecting a Contract versus calling a Facade.
2. Use Laravel's built-in **Helpers** (`Arr`, `Number`, `Benchmark`, `filled()`, `blank()`, `retry()`, `rescue()`) and organize custom project helpers cleanly without polluting global scope unnecessarily.
3. Transform, normalize, mask, and generate identifiers fluently with **`Str` / `Stringable`** (`Str::of()`, `Str::ulid()`, `Str::mask()`, `Str::squish()`).

---

## 1. Contracts (`Illuminate\Contracts\*`)

### 1.1 What They Are & Problem They Solve

**Laravel Contracts** are pure PHP interfaces defining core framework services (`Illuminate\Contracts\Cache\Repository`, `Illuminate\Contracts\Queue\ShouldQueue`, `Illuminate\Contracts\Auth\Authenticatable`, `Illuminate\Contracts\Mail\Mailer`).

Instead of coupling a domain service or reusable Composer package tightly to `Illuminate\Support\Facades\Cache`, constructor-injecting `Illuminate\Contracts\Cache\Repository`:
- Makes dependencies **explicit** in the constructor signature.
- Enables pure **unit testing** with mock/fake implementations without booting the entire Laravel Facade container.
- Allows **Composer packages** (Chapter 3.13) to depend solely on `illuminate/contracts` rather than pulling the whole `laravel/framework`.

```php
<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;

final class CatalogSummaryService
{
    public function __construct(private readonly CacheRepository $cache) {}

    public function cachedCount(string $key, \Closure $resolver): int
    {
        return (int) $this->cache->remember($key, 300, $resolver);
    }
}
```

---

## 2. Helpers (`Arr`, `Number`, `Benchmark`, and Custom Helpers)

### 2.1 High-Value Laravel Utilities

- **`Arr::get($data, 'student.department.code', 'NONE')` / `Arr::only()` / `Arr::except()`:** Safe dot-notation array traversal without undefined key warnings.
- **`filled($val)` vs `blank($val)`:** Safer than PHP's `empty()` because `filled(0)` and `filled(false)` return `true`, while `blank('   ')` (whitespace-only string) returns `true`!
- **`retry(3, fn () => ..., sleepMilliseconds: 100)`:** Retries transient operations cleanly.
- **`Benchmark::dd(fn () => ...)`:** Measures exact execution time in milliseconds during local optimization.
- **`Number::format()` / `Number::fileSize()`:** Clean locale-aware numeric/size formatting (`Number::fileSize(1048576)` -> `'1 MB'`).

### 2.2 Custom Helpers: Static Class vs. Global `files` Autoload

Avoid dumping 30 global `function foo()` helpers in `composer.json` `"files"`—global functions cannot be mocked or autoloaded lazily (they parse on every request!). Prefer focused static utility classes (`App\Support\CourseFormatter`) or Services, reserving `autoload.files` for tiny 2–3 pure functions if genuinely needed.

---

## 3. Strings (`Str` & Fluent `Stringable`)

```php
use Illuminate\Support\Str;

// Fluent Stringable pipeline normalizing Campus course titles & codes
$cleanTitle = Str::of('   database   systems   101  ')
    ->squish()           // collapses repeated spaces/tabs/newlines -> "database systems 101"
    ->title()            // "Database Systems 101"
    ->limit(180)
    ->toString();

// Slug for filenames / URLs
$slug = Str::slug('CS301 Database Systems'); // "cs301-database-systems"

// Masking emails safely in logs or partial API responses
$masked = Str::mask('student@campus.edu', '*', 2, 5); // "st*****@campus.edu"

// Ordered, URL-safe, lexicographically sortable 26-char IDs (better B-Tree index locality than UUIDv4!)
$ulid = (string) Str::ulid();
```

---

## 4. Common Mistakes & Assessment Q&A

- **Mistake 1:** Using PHP `empty($input)` on `"0"` or `0`—use `blank($input)` / `filled($input)` when whitespace strings should count as empty and `0` should count as filled.
- **Mistake 2:** Generating random UUIDv4 primary keys for high-insert PostgreSQL tables when `Str::ulid()` or UUIDv7 preserves time-ordered B-Tree locality without index fragmentation.

**Q1. Why should a reusable Laravel Composer package depend on `illuminate/contracts` instead of Facades?**  
> **Answer:** `illuminate/contracts` contains lightweight, zero-dependency PHP interfaces (`Cache\Repository`, `Filesystem\Filesystem`). Depending on contracts avoids coupling the package to concrete framework classes or requiring the full `laravel/framework`.

**Q2. How does Laravel's `filled('   ')` behave compared to PHP's `!empty('   ')`?**  
> **Answer:** `!empty('   ')` returns `true` (whitespace is truthy in PHP), whereas `filled('   ')` trims whitespace and returns `false`, and `filled(0)` returns `true` (unlike `!empty(0)`).

---

## 5. Exercises

1. **Contract Swap:** Refactor `CatalogSummaryService` to inject `Illuminate\Contracts\Cache\Repository`, then test it in Pest with an in-memory `ArrayStore` repository without touching Redis.
2. **String Pipeline:** Normalize `"  cs  -  301 : intro to  databases  "` into a clean slug and title using `Str::of()->squish()`.

---

## Official References

- [Laravel 13.x Documentation — Contracts](https://laravel.com/docs/13.x/contracts)
- [Laravel 13.x Documentation — Helpers](https://laravel.com/docs/13.x/helpers)
- [Laravel 13.x Documentation — Strings](https://laravel.com/docs/13.x/strings)

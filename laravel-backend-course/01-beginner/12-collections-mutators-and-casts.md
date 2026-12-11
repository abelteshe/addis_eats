# Chapter 1.12 — Collections, Mutators, and Casts

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/11-eloquent-relationships.md](./11-eloquent-relationships.md)  
> **Laravel Topics Covered:** Collections, Mutators and Casts  
> **Campus Stages:** Feeds [Stage 5](../05-campus-project/stage-05-course-management.md) & [Stage 7](../05-campus-project/stage-07-student-course-registration.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Use `Illuminate\Support\Collection` pipelines fluently (`map`, `filter`, `values`, `pluck`, `groupBy`, `keyBy`, `reduce`, `flatMap`)—and know when work belongs in SQL instead of PHP memory.
2. Distinguish `Support\Collection` from `Eloquent\Collection` (`find`, `loadMissing`, `modelKeys`).
3. Implement clean `Attribute::make(get: ..., set: ...)` **Accessors & Mutators** on Eloquent models.
4. Configure `casts(): array` with built-in casts (`immutable_datetime`, `boolean`, `'hashed'`, `AsEnumCollection`), **Backed Enums**, and custom `CastsAttributes` Value Objects.

---

## 1. Laravel Collections

### 1.1 What It Is & How It Works Internally

`Illuminate\Support\Collection` is an immutable-style object wrapper around a PHP array implementing `ArrayAccess`, `Countable`, `IteratorAggregate`, and `JsonSerializable`. Every transformation method (`map`, `filter`, `sortBy`) returns a **new** `Collection` instance, enabling top-to-bottom readable pipelines instead of nested `array_map(array_filter(...))` calls.

`Illuminate\Database\Eloquent\Collection` extends `Support\Collection` with model-aware methods such as `->loadMissing('department')`, `->modelKeys()`, and `->find($id)`.

### 1.2 Essential Methods & The SQL-vs-Memory Rule

> **Golden Performance Rule:** Never fetch 10,000 rows (`Course::all()->filter(...)`) just to filter or count in PHP! Push `WHERE`, `COUNT`, `SUM`, and `ORDER BY` into PostgreSQL. Use Collections on **already-bounded result sets** (e.g., transforming a 20-item page or grouping a student's 5 registered courses).

| Method | Purpose | Critical Detail |
| :--- | :--- | :--- |
| `filter()` / `reject()` | Keep/drop items by predicate | **Preserves keys**—always chain `->values()` before JSON serialization! |
| `map()` / `flatMap()` | Transform 1-to-1 or flatten nested lists | `map()` preserves keys; `flatMap()` collapses one nesting level. |
| `pluck('title', 'code')` | Extract scalar column or key–value map | Works with dot notation (`pluck('department.code')`). |
| `groupBy('department.code')` | Bucket into `Collection<string, Collection>` | Outer keys are group names; values are inner `Collection`s. |
| `keyBy('id')` | Index items by unique key for $O(1)$ lookup | Duplicate keys overwrite earlier entries. |
| `sum()` / `avg()` / `min()` / `max()` | Aggregate scalar values | Accepts key name or callback (`->sum('credits')`). |

---

## 2. Mutators, Accessors, and Casts

### 2.1 Accessors & Mutators (`Attribute::make`)

Use `Illuminate\Database\Eloquent\Casts\Attribute` (modern Laravel syntax replacing legacy `getFooAttribute` / `setFooAttribute`) to normalize data on write or compute derived values on read:

```php
// app/Models/Course.php
use Illuminate\Database\Eloquent\Casts\Attribute;

protected function code(): Attribute
{
    return Attribute::make(
        get: fn (string $value): string => strtoupper($value),
        set: fn (string $value): string => strtoupper(trim($value)),
    );
}
```

Notice `set:` normalizes `' cs301 '` automatically whether created via `Course::create()`, `$course->code = ...`, or tests!

### 2.2 `casts(): array`, Backed Enums, and Custom Value-Object Casts

In modern Laravel (11–13), declare casts via the `protected function casts(): array` method:

```php
// app/Models/User.php
use App\Enums\UserRole;

protected function casts(): array
{
    return [
        'email_verified_at' => 'immutable_datetime', // Returns CarbonImmutable (prevents accidental date mutation!)
        'password'          => 'hashed',             // Automatically hashes via Hash::make on write if not already hashed
        'role'              => UserRole::class,      // Hydrates backed string enum automatically
    ];
}
```

**Custom `CastsAttributes` Class:** When a column stores structured domain state (e.g., `teaching_info` JSONB or an uppercase `CourseCode` Value Object), implement `Illuminate\Contracts\Database\Eloquent\CastsAttributes`.

---

## 3. Standalone Example: Custom Cast + Collection Report

**`app/Casts/TrimmedUpperCase.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<string, string>
 */
final class TrimmedUpperCase implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : strtoupper((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : strtoupper(trim((string) $value));
    }
}
```

**Collection Pipeline Example (Summarizing a Student's Semester Load):**
```php
$registeredCourses = collect([
    ['code' => 'CS301', 'department' => 'CS',   'credits' => 3, 'archived' => false],
    ['code' => 'CS305', 'department' => 'CS',   'credits' => 4, 'archived' => false],
    ['code' => 'MATH201', 'department' => 'MATH', 'credits' => 3, 'archived' => false],
    ['code' => 'OLD100', 'department' => 'CS',  'credits' => 2, 'archived' => true],
]);

$summary = $registeredCourses
    ->reject(fn (array $c): bool => $c['archived'])
    ->groupBy('department')
    ->map(fn ($items, string $dept): array => [
        'department' => $dept,
        'courses'    => $items->pluck('code')->values()->all(),
        'credits'    => $items->sum('credits'),
    ])
    ->values();
```

---

## 4. Applying It to the Campus Course Management System

On `Course`:
```php
protected function casts(): array
{
    return [
        'credits'     => 'integer',
        'capacity'    => 'integer',
        'archived_at' => 'immutable_datetime',
        'code'        => TrimmedUpperCase::class,
    ];
}
```

And a helpful accessor using `withCount('students')` safely:
```php
protected function isArchived(): Attribute
{
    return Attribute::get(fn (): bool => $this->archived_at !== null);
}
```

---

## 5. Connections to Other Laravel Features

- **API Resources (Chapter 1.13):** `$course->archived_at` is already a `CarbonImmutable` instance thanks to `casts()`, so `$this->archived_at?->toIso8601String()` works cleanly.
- **Advanced Collections (Chapter 3.5):** `LazyCollection` streams millions of PostgreSQL rows via PHP Generators with constant memory (`cursor()`).
- **Authentication (Chapter 1.14):** `'password' => 'hashed'` guarantees you never accidentally store plaintext passwords on `User::create()`.

---

## 6. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Using `'datetime'` instead of `'immutable_datetime'` | Mutating `$date->addDays(7)` mutates the original model attribute in place silently! | Always prefer `'immutable_datetime'` (`CarbonImmutable`). |
| Calling `->filter()` without `->values()` before returning JSON | Non-sequential keys serialize as a JSON object `{"1": {...}}` instead of array `[{...}]`. | Always chain `->values()` after `filter()`, `reject()`, or `sortBy()`. |
| Filtering huge tables via `Model::all()->where(...)` | Loads entire PostgreSQL table into PHP RAM. | Filter in SQL (`Model::query()->where(...)->get()`). |
| Hashing a password manually with `Hash::make()` *and* keeping `'password' => 'hashed'` | Safe in Laravel 11–13 (`Hash::isHashed()` skips double-hashing), yet redundant—avoid confusion by letting the `'hashed'` cast handle it consistently. | Rely on `'password' => 'hashed'` cast on `User`. |

---

## 7. Best Practices & Security

- Keep `casts()` explicit for every boolean, integer, enum, JSON, and timestamp column—PostgreSQL stringifies certain numeric/JSON fields unless cast.
- Use `Attribute::make(...)->shouldCache()` only for expensive deterministic computed getters that read already-loaded attributes (avoid caching mutable state).
- Never expose `password` or sensitive casts—pair casts with `$hidden` and API Resources (Chapter 1.13).

---

## 8. Exercises

1. **Immutability Test:** Compare `$a = now(); $b = $a->addDay();` vs. `$a = now()->toImmutable(); $b = $a->addDay();` in Tinker to see why `immutable_datetime` prevents subtle mutation bugs.
2. **Custom Cast:** Implement `TrimmedUpperCase` on `Department` (`code`) and verify `Department::create(['code' => '  ee  ', ...])` persists `'EE'` in PostgreSQL.

---

## 9. Assessment Questions & Answers

**Q1. Why is `immutable_datetime` safer than `datetime` in Eloquent `casts()`?**  
> **Answer:** Standard `Carbon` is mutable—calling `$course->archived_at->addDays(7)` mutates `$course->archived_at` in place and can mark the model dirty unintentionally. `CarbonImmutable` returns a new instance on every modification.

**Q2. What is the difference between `Course::where('credits', '>=', 3)->get()` and `Course::all()->where('credits', '>=', 3)`?**  
> **Answer:** The first executes `WHERE credits >= 3` inside PostgreSQL using indexes and loads only matching rows. The second downloads the **entire `courses` table** into PHP memory and filters in PHP.

**Q3. Why must `->values()` follow `->filter()` before returning a Collection in a JSON API?**  
> **Answer:** `filter()` preserves original array keys. Gaps in integer keys cause `json_encode()` to emit a JSON object `{...}` rather than a JSON array `[...]`.

**Q4. What does the `'role' => UserRole::class` cast do automatically on read and write?**  
> **Answer:** On read, it hydrates the database string into the `UserRole` backed enum case; on write, it validates/extracts `$role->value` cleanly.

---

## Official References

- [Laravel 13.x Documentation — Collections](https://laravel.com/docs/13.x/collections)
- [Laravel 13.x Documentation — Eloquent: Mutators & Casting](https://laravel.com/docs/13.x/eloquent-mutators)

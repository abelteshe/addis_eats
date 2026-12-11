# Chapter 3.5 — Caching Strategies & Advanced Collections

> **Module:** `03-advanced` | **Prerequisites:** Modules 1–2  
> **Laravel Topics Covered:** Cache, Advanced Collections  
> **Application Context:** Redis course-catalog caching, stampede defense & constant-memory `LazyCollection` streaming

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Architect Redis caching with `Cache::remember`, `Cache::flexible` (stale-while-revalidate), and explicit invalidation.
2. Prevent **cache stampedes** using **atomic locks (`Cache::lock()`)** and understand Redis key eviction & serialization costs.
3. Stream massive PostgreSQL datasets in constant $O(1)$ memory using **`LazyCollection`**, PHP **Generators (`yield`)**, and `Model::cursor()`.
4. Extend collections cleanly via **Custom Eloquent Collections** (`#[CollectedBy]`), **Higher-Order Messages**, and `Collection::macro()`.

---

## 1. Caching Internals & Patterns

### 1.1 Why Cache & What Never to Cache

Caching stores expensive, frequently read computation or query results in **Redis** (in-memory RAM) to reduce PostgreSQL CPU load and response latency from ~15ms to <1ms.

- **Good candidates:** Public department catalog, active course counts, configuration lookups.
- **Bad candidates:** Rapidly changing seat availability during live registration (`course_student` capacity must stay transactional in PostgreSQL!), or un-scoped user PII where a shared cache key leaks private data.

### 1.2 Cache Stampede & `Cache::flexible()` / `Cache::lock()`

When a hot cache key (`campus:departments:v1`) expires and 200 concurrent requests miss Redis at the same millisecond, all 200 requests slam PostgreSQL with the exact same heavy query (**thundering herd / cache stampede**).

Two modern Laravel defenses:
1. **`Cache::flexible($key, [$staleAfterSeconds, $expireAfterSeconds], $callback)`:** Serves the slightly stale cached value immediately to callers during the grace window while refreshing the cache once asynchronously (`defer()`) in the background!
2. **`Cache::lock($lockKey, 10)->block(5, ...)`:** Serializes cache rebuilds so only 1 worker queries PostgreSQL while others wait briefly or read the freshly populated key.

### 1.3 Cache Invalidation Without Tag Fragility

Remember: Redis supports cache tags (`Cache::tags(['courses'])->flush()`), **database/file drivers do not**, and flushed tags do not remove keys evenly across clustered Redis. Prefer deterministic versioned keys (`departments:index:v1`) or explicit `Cache::forget("course:{$course->id}:summary")` inside an Eloquent Observer/Action!

---

## 2. Advanced Collections (`LazyCollection`, Custom Collections & Macros)

### 2.1 `LazyCollection` & PHP Generators ($O(1)$ Memory)

A regular `Collection` holds every item in a PHP array in RAM. A **`LazyCollection`** wraps a PHP **Generator (`yield`)**—computing and yielding **one item at a time** as you iterate:

```php
use App\Models\Student;
use Illuminate\Support\LazyCollection;

// Reading a 500,000-line CSV or streaming 200,000 PostgreSQL rows using ~2 MB RAM total!
LazyCollection::make(function (): \Generator {
    $handle = fopen(storage_path('app/private/roster-import.csv'), 'r');
    while (($row = fgetcsv($handle)) !== false) {
        yield $row;
    }
    fclose($handle);
})
->skip(1) // skip header row
->chunk(500)
->each(function (LazyCollection $chunk): void {
    // Bulk upsert 500 rows at a time
});

// Eloquent equivalent using a single PostgreSQL server-side cursor:
Student::query()->with('user')->cursor()->each(function (Student $student): void {
    // Only 1 Student hydrated in memory at a time!
    // Note: cursor() cannot eager-load relations with ->with() in a single query; use lazyById() when eager loading!
});
```

> **Crucial Distinction (`cursor()` vs. `lazyById()`):** `cursor()` uses PDO unbuffered/cursor streaming (1 SQL query, **cannot** `with()` eager load), whereas `lazyById(500)` runs chunked `WHERE id > ? LIMIT 500` queries **with full `with()` eager loading**!

### 2.2 Custom Eloquent Collections & Higher-Order Messages

```php
// Higher-order message: concise proxy calling ->archive() or reading ->credits on each item
$totalCredits = $student->courses->sum->credits;

// Custom Eloquent Collection (app/Collections/CourseCollection.php)
final class CourseCollection extends \Illuminate\Database\Eloquent\Collection
{
    public function totalCapacity(): int
    {
        return $this->sum('capacity');
    }
}
```

Attach via `#[CollectedBy(CourseCollection::class)]` on `App\Models\Course`, enabling `$courses = Course::active()->get(); $courses->totalCapacity();`.

---

## 3. Applying Cache & `LazyCollection` to the Campus System

Cache the public department directory with `Cache::flexible()`:

```php
$departments = Cache::flexible('campus:departments:list', [60, 300], function () {
    return Department::query()
        ->withCount(['courses' => fn ($q) => $q->whereNull('archived_at')])
        ->orderBy('code')
        ->get();
});
```

Invalidate cleanly when a Department or Course is modified (`Cache::forget('campus:departments:list')`).

---

## 4. Common Mistakes & Assessment Q&A

- **Mistake 1:** Calling `Course::cursor()->with('department')` expecting eager loading—`cursor()` streams one row at a time so Eloquent cannot batch `WHERE id IN (...)`! Use `lazyById(500)` when streaming with relationships.
- **Mistake 2:** Caching `Eloquent\Collection` models that hold huge loaded nested relations in Redis without pruning columns (`select()`). Cache DTOs/resource arrays or pruned models.
- **Mistake 3:** Using `Cache::rememberForever()` without a clear invalidation event or version suffix (`:v1`).

**Q1. Explain the difference between `Course::query()->cursor()` and `Course::query()->lazyById(500)`.**  
> **Answer:** `cursor()` executes a single SQL query and streams one `Model` at a time via a Generator (minimal queries, cannot batch-eager-load `with()` relations). `lazyById(500)` fetches batches of 500 rows using keyset pagination (`WHERE id > ? LIMIT 500`) and *does* support eager loading (`with()`) on each batch.

**Q2. How does `Cache::flexible($key, [60, 300], ...)` prevent cache stampedes?**  
> **Answer:** Between 60s and 300s, callers receive the cached value immediately with zero latency while Laravel schedules a single background refresh (guarded by an atomic lock) after the response is sent.

---

## 5. Exercises

1. **Stampede Lock Drill:** Simulate a slow query (`sleep(1)`) inside `Cache::lock('dept-build', 5)->block(3, ...)` and prove two concurrent processes rebuild the cache only once.
2. **`LazyCollection` Memory Benchmark:** Stream 50,000 generated CSV rows with `LazyCollection::make()` and print `memory_get_peak_usage(true)` to verify flat memory consumption.

---

## Official References

- [Laravel 13.x Documentation — Cache](https://laravel.com/docs/13.x/cache)
- [Laravel 13.x Documentation — Collections & Lazy Collections](https://laravel.com/docs/13.x/collections#lazy-collections)

# Chapter 1.10 — Query Builder, Eloquent Fundamentals, and Pagination

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/09-migrations-seeding-and-factories.md](./09-migrations-seeding-and-factories.md)  
> **Laravel Topics Covered:** Query Builder, Pagination  
> **Campus Stage:** Feeds [Stage 4 — Lecturer Management](../05-campus-project/stage-04-lecturer-management.md) & [Stage 5 — Course Management](../05-campus-project/stage-05-course-management.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Distinguish **DB Query Builder** (`DB::table()`) from **Eloquent ORM** (`Model::query()`) and know when each is the optimal engineering choice.
2. Compose safe, conditional SQL queries using `when()`, local **Query Scopes**, parameterized bindings, and PostgreSQL `ILIKE`.
3. Prevent SQL injection in `whereRaw()` / `orderBy()` and avoid memory blowups using `select()`, `chunkById()`, and `lazyById()`.
4. Choose accurately between **Offset Pagination** (`paginate()`), **Simple Pagination** (`simplePaginate()`), and **Cursor Pagination** (`cursorPaginate()`).

---

## 1. Query Builder vs. Eloquent ORM

### 1.1 What They Are & How They Work Internally

1. **Query Builder (`Illuminate\Database\Query\Builder`):** A fluent SQL abstraction built directly over PDO prepared statements (`DB::table('courses')`). It compiles expressions via `PostgresGrammar` into parameterized PostgreSQL queries (`$1` / `?`) and returns `Collection<stdClass>` rows with minimal memory overhead.
2. **Eloquent ORM (`Illuminate\Database\Eloquent\Builder`):** Wraps Query Builder around Active Record `Model` classes (`Course::query()`). It hydrates database rows into typed `Model` instances with casts, relationships, mutators, soft deletes/archiving, and model events.

| Criterion | Query Builder (`DB::table`) | Eloquent (`Model::query`) |
| :--- | :--- | :--- |
| **Output** | Lightweight `stdClass` objects | Full `Model` instances with casts & relations |
| **Best For** | Heavy reporting aggregations, bulk updates, joins across millions of rows | CRUD, domain logic, relationships, policies, API Resources |
| **Default Choice** | Reporting / analytics | **90% of application endpoints** |

---

## 2. Composing Queries Safely (`when()`, Scopes, and PostgreSQL `ILIKE`)

### 2.1 Conditional Filtering with `when()`

Instead of nested `if ($request->filled(...))` blocks, `when()` keeps query composition linear and readable:

```php
$courses = Course::query()
    ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
    ->when($request->filled('search'), function ($q) use ($request): void {
        $term = '%' . addcslashes($request->string('search')->trim()->toString(), '%_\\') . '%';
        $q->where(fn ($sub) => $sub->where('code', 'ILIKE', $term)->orWhere('title', 'ILIKE', $term));
    })
    ->orderBy('code')
    ->paginate($perPage);
```

> **Two Crucial Details Above:**
> 1. **Grouped `where(fn ($sub) => ...)`:** Without wrapping `OR` clauses in a nested closure, `WHERE department_id = 1 AND code ILIKE ... OR title ILIKE ...` evaluates `(department_id = 1 AND code ILIKE ...) OR (title ILIKE ...)`, leaking courses from *other* departments!
> 2. **Escaping `%` and `_`:** Wildcard characters typed by a user (`100%`) act as SQL wildcards unless escaped with `addcslashes(..., '%_\\')`.

### 2.2 Local Query Scopes (`#[Scope]` or `scopeX`)

Reusable filters belong on the Model rather than duplicated across controllers:

```php
// app/Models/Course.php
public function scopeActive(Builder $query): void
{
    $query->whereNull('archived_at');
}

public function scopeInDepartment(Builder $query, ?int $departmentId): void
{
    $query->when($departmentId !== null, fn (Builder $q) => $q->where('department_id', $departmentId));
}
```

---

## 3. Pagination: Offset vs. Simple vs. Cursor

Returning an unbounded `Course::all()` in a list endpoint is a latent outage—it works with 20 rows in dev and crashes PHP memory at 50,000 rows.

| Method | SQL Mechanism | Response Metadata | Trade-offs | Best For |
| :--- | :--- | :--- | :--- | :--- |
| **`paginate($perPage)`** | `COUNT(*)` + `LIMIT x OFFSET y` | Total count, `last_page`, page links | `OFFSET 100000` scans & discards 100k rows; `COUNT(*)` is expensive on huge tables | Small/medium admin tables needing page numbers (`1..N`) |
| **`simplePaginate($perPage)`** | `LIMIT (x + 1) OFFSET y` | `next_page_url` / `prev_page_url` (no `total`) | Skips expensive `COUNT(*)`, still uses `OFFSET` | Lists needing Next/Prev without total counts |
| **`cursorPaginate($perPage)`** | `WHERE (id) > (?) ORDER BY id LIMIT (x + 1)` | Opaque `next_cursor` token | **$O(\log N)$ index seek** at any depth! No skipped/duplicated rows on live inserts; requires deterministic unique `ORDER BY` | Infinite scroll, large catalogs, mobile feeds |

---

## 4. Standalone Example: Query Builder Report + Cursor Pagination

Execute an aggregated department-level query using `DB::table()` alongside cursor pagination in Tinker or a reporting endpoint:

```php
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

// Aggregate active courses per department in a single SQL query (no N+1!)
$departmentStats = DB::table('departments as d')
    ->leftJoin('courses as c', function ($join): void {
        $join->on('c.department_id', '=', 'd.id')
             ->whereNull('c.archived_at');
    })
    ->select([
        'd.id',
        'd.code',
        'd.name',
        DB::raw('COUNT(c.id) AS active_courses_count'),
        DB::raw('COALESCE(SUM(c.capacity), 0) AS total_seats'),
    ])
    ->groupBy('d.id', 'd.code', 'd.name') // PostgreSQL requires every non-aggregated SELECT column in GROUP BY!
    ->orderBy('d.code')
    ->get();
```

And cursor-paginated courses:

```php
$page = Course::query()
    ->active()
    ->orderBy('id') // Deterministic unique tie-breaker required for cursorPaginate!
    ->cursorPaginate(20);
```

---

## 5. Applying It to the Campus Course Management System

In **Stage 4 (`LecturerController::index`)**, we filter lecturers by `department_id` and search by `staff_number` or user `name` using `ILIKE`, clamped `per_page`, and eager-loaded user/department relations:

```php
public function index(Request $request): JsonResponse
{
    $perPage = min(max($request->integer('per_page', 15), 1), 100);

    $lecturers = Lecturer::query()
        ->with(['user:id,name,email', 'department:id,code,name'])
        ->when(
            $request->filled('department_id'),
            fn ($q) => $q->where('department_id', $request->integer('department_id'))
        )
        ->when($request->filled('search'), function ($q) use ($request): void {
            $term = '%' . addcslashes($request->string('search')->trim()->toString(), '%_\\') . '%';
            $q->where(function ($sub) use ($term): void {
                $sub->where('staff_number', 'ILIKE', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'ILIKE', $term));
            });
        })
        ->orderBy('id')
        ->paginate($perPage);

    return response()->json($lecturers);
}
```

---

## 6. Connections to Other Laravel Features

- **Relationships (Chapter 1.11):** `with(...)` and `orWhereHas(...)` bridge Query Builder into Eloquent relationships cleanly without N+1 queries.
- **API Resources (Chapter 1.13):** `CourseResource::collection($courses)` preserves Laravel's pagination `meta` and `links` envelopes automatically!
- **Performance Optimization (Chapter 4.7):** `cursorPaginate()`, `select(...)` column pruning, `chunkById()`, and PostgreSQL `EXPLAIN ANALYZE` eliminate slow queries at scale.

---

## 7. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Ungrouped `->where('a', 1)->orWhere('b', 2)` | SQL `AND` binds tighter than `OR`, breaking tenant/department isolation. | Always wrap `orWhere` inside `->where(fn ($q) => $q->where(...)->orWhere(...))`. |
| Using `Course::all()` in `index()` | Loads the entire table into PHP memory, crashing as data grows. | Always paginate (`paginate()` or `cursorPaginate()`). |
| Interpolating user input into `whereRaw("title LIKE '%{$q}%'")` | Critical **SQL Injection** vulnerability. | Use parameterized bindings (`where('title', 'ILIKE', $term)` or `whereRaw('...', [$param])`). |
| Calling `cursorPaginate()` ordered by a non-unique column (`orderBy('credits')`) | Duplicate `credits` values break cursor positioning, skipping or repeating rows! | Always append a unique tie-breaker: `->orderBy('credits')->orderBy('id')`. |
| Using `chunk()` while mutating the queried filter column | Shifting offsets skip rows mid-loop! | Use `chunkById()` (keyset pagination) or `lazyById()`. |

---

## 8. Best Practices & Security

- Use `->toSql()` and `->getBindings()` (or `DB::enableQueryLog()`) in Tinker to inspect exact PostgreSQL SQL generated by complex queries.
- Never omit columns in `GROUP BY` on PostgreSQL—PostgreSQL strictly enforces SQL standard grouping rules.
- Clamp `per_page` and validate `sort` columns against a strict whitelist on every paginated list endpoint.

---

## 9. Exercises

1. **Grouped `OR` Drill:** Write a query filtering `courses` where `archived_at IS NULL` AND (`code ILIKE '%CS%'` OR `title ILIKE '%Database%'`). Call `->toSql()` and verify parentheses surround the `OR` clause.
2. **Cursor vs. Offset Comparison:** Seed 50 courses, compare SQL queries executed by `paginate(10)` (`2` queries: `COUNT` + `OFFSET`) vs. `cursorPaginate(10)` (`1` query: keyset `WHERE id > ? LIMIT 11`).
3. **Campus Builds:** Complete **Stage 3** and **Stage 4** in `05-campus-project/`.

---

## 10. Assessment Questions & Answers

**Q1. Why does `->where('department_id', 2)->orWhere('title', 'ILIKE', '%Data%')` cause a security/isolation bug?**  
> **Answer:** SQL evaluates `AND` before `OR`, so the query becomes `(archived_at IS NULL AND department_id = 2) OR title ILIKE '%Data%'`, returning matching rows from *all* departments and archived courses. Wrapping the `OR` condition in a closure groups it inside parentheses.

**Q2. When should you choose `cursorPaginate()` over `paginate()`, and what does `cursorPaginate()` require?**  
> **Answer:** Choose `cursorPaginate()` for large datasets or feeds where `COUNT(*)` and deep `OFFSET` scans become slow. It requires a deterministic, unique ordering (e.g., `orderBy('created_at')->orderBy('id')`).

**Q3. Why does `DB::table('courses')->whereRaw("code = '$input'")` fail security review even when using Laravel's Query Builder?**  
> **Answer:** `whereRaw()` bypasses automatic PDO parameter binding unless placeholders and a bindings array (`whereRaw('code = ?', [$input])`) are passed explicitly. Direct string interpolation exposes SQL injection.

**Q4. Why is `chunkById()` safer than `chunk()` when updating rows in batches?**  
> **Answer:** `chunk()` uses `OFFSET`, so if updates alter the `WHERE` condition or delete rows, subsequent pages shift and skip records. `chunkById()` uses keyset pagination (`WHERE id > $lastId`), guaranteeing every row is visited once.

**Q5. Why did a `GROUP BY d.id` query that worked in MySQL fail in PostgreSQL?**  
> **Answer:** PostgreSQL strictly follows the SQL standard requiring every non-aggregated column in `SELECT` (`d.code`, `d.name`) to appear in `GROUP BY` (unless functionally dependent on a primary key in `GROUP BY` in newer PG, though listing all selected columns explicitly is portable and clear).

---

## Official References

- [Laravel 13.x Documentation — Database: Query Builder](https://laravel.com/docs/13.x/queries)
- [Laravel 13.x Documentation — Pagination](https://laravel.com/docs/13.x/pagination)

# Chapter 1.11 — Eloquent Relationships & N+1 Prevention

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/10-query-builder-eloquent-and-pagination.md](./10-query-builder-eloquent-and-pagination.md)  
> **Laravel Topics Covered:** Relationships  
> **Campus Stages:** Feeds [Stage 5](../05-campus-project/stage-05-course-management.md), [Stage 6](../05-campus-project/stage-06-lecturer-course-assignment.md) & [Stage 7](../05-campus-project/stage-07-student-course-registration.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Model **1:1** (`hasOne`/`belongsTo`), **1:N** (`hasMany`/`belongsTo`), **M:N** (`belongsToMany` with pivot columns), `hasManyThrough`, and **Polymorphic** relationships with explicit return types.
2. Explain how Eloquent's **eager loading** (`with`, `load`, `withCount`) replaces $N+1$ queries with $2$ indexed `WHERE id IN (...)` queries.
3. Enforce strict `Relation::enforceMorphMap()` for polymorphic stability and `Model::preventLazyLoading()` to catch N+1 regressions automatically.
4. Query across relationships using `whereHas`, `whereDoesntHave`, and `attach`/`detach`/`sync`/`syncWithoutDetaching` on pivot tables.

---

## 1. What Relationships Are & How They Work Internally

### 1.1 Why Eloquent Relationships Exist

Relational databases normalize entities across tables (`users`, `departments`, `courses`, `course_student`). Eloquent relationships turn foreign-key joins into typed PHP methods that behave both as **Query Builders** (`$course->students()->where(...)`) and **hydrated Model/Collection properties** (`$course->students`).

### 1.2 How Eloquent Executes Eager Loading vs. Lazy Loading

- **Lazy Loading (`$courses = Course::all(); foreach ($courses as $c) { $c->department->name; }`):** Executes `1` query for 50 courses, then **50 separate `SELECT * FROM departments WHERE id = ?` queries** inside the loop ($N+1$ queries). At 500 rows, this stalls PHP-FPM workers and overwhelms PostgreSQL.
- **Eager Loading (`Course::with('department:id,code,name')->get()`):**
  1. Executes Query 1: `SELECT * FROM courses`.
  2. Extracts unique non-null `department_id` values in PHP (`[1, 2, 4]`).
  3. Executes Query 2: `SELECT id, code, name FROM departments WHERE id IN (1, 2, 4)`.
  4. Matches each `Department` back onto its parent `Course` in memory via hash lookup ($O(N)$). Total SQL queries: **2**, regardless of whether there are 10 or 1,000 courses!

```mermaid
flowchart LR
    Q1["1. SELECT * FROM courses (50 rows)"] --> Keys["Extract unique department_ids"]
    Keys --> Q2["2. SELECT * FROM departments WHERE id IN (...)"]
    Q2 --> Hydrate["Attach Department models in memory (Total: 2 queries)"]
```

---

## 2. Core Relationship Types in Laravel 13

### 2.1 One-to-One & One-to-Many

```php
// app/Models/User.php
public function student(): HasOne
{
    return $this->hasOne(Student::class);
}

public function lecturer(): HasOne
{
    return $this->hasOne(Lecturer::class);
}

// app/Models/Department.php
public function courses(): HasMany
{
    return $this->hasMany(Course::class);
}

// app/Models/Course.php
public function department(): BelongsTo
{
    return $this->belongsTo(Department::class);
}
```

### 2.2 Many-to-Many (`belongsToMany`) & Pivot Metadata

In our Campus domain, `courses` <-> `lecturers` (`course_lecturer`) and `courses` <-> `students` (`course_student`) carry extra pivot columns (`is_primary`, `registered_at`):

```php
// app/Models/Course.php
public function lecturers(): BelongsToMany
{
    return $this->belongsToMany(Lecturer::class, 'course_lecturer')
        ->withPivot('is_primary')
        ->withTimestamps();
}

public function students(): BelongsToMany
{
    return $this->belongsToMany(Student::class, 'course_student')
        ->withPivot('registered_at')
        ->withTimestamps();
}
```

**Pivot mutation methods (know the exact difference!):**
- `attach($lecturerId, ['is_primary' => true])` — inserts pivot row (throws `23505` if duplicate!).
- `detach($lecturerId)` — deletes pivot row(s).
- `sync([...])` — replaces the entire set (detaches omitted IDs, attaches new ones—dangerous if you only meant to add one!).
- `syncWithoutDetaching([$id => ['registered_at' => now()]])` — idempotent add/update without removing existing entries.

### 2.3 `hasManyThrough` & Polymorphic Relations

- **`hasManyThrough`:** e.g., `Department` -> `hasManyThrough(CourseAnnouncement::class, Course::class)` traverses `Department -> Course -> Announcement` in one SQL join.
- **Polymorphic (`morphTo` / `morphMany`):** Lets one `attachments` or `audit_logs` table belong to multiple parent models (`Course`, `Department`). **Senior Rule:** Always register `Relation::enforceMorphMap(['course' => Course::class, 'department' => Department::class])` in `AppServiceProvider::boot()` so refactoring a PHP namespace never breaks stored database `commentable_type` strings!

---

## 3. Standalone Example: Eager Loading & `withCount` Proof

Inspecting exact query counts with `DB::enableQueryLog()` in Tinker:

```php
DB::enableQueryLog();

// 1 query for courses (with SQL subquery count) + 1 query for departments + 1 query for lecturers = 3 queries total
$courses = Course::query()
    ->with(['department:id,code,name', 'lecturers.user:id,name'])
    ->withCount('students')
    ->whereNull('archived_at')
    ->get();

foreach ($courses as $course) {
    // Accessing $course->students_count triggers ZERO extra queries!
    echo "{$course->code} ({$course->department->code}): {$course->students_count}/{$course->capacity}\n";
}

dump(count(DB::getQueryLog())); // Always 4 (1 courses + 1 departments + 1 lecturers + 1 users) regardless of course count!
```

---

## 4. Applying It to the Campus Course Management System

```php
// Querying courses where a specific lecturer is assigned:
$assignedCourses = Course::query()
    ->whereHas('lecturers', fn ($q) => $q->where('lecturers.id', $lecturer->id))
    ->withCount('students')
    ->orderBy('code')
    ->paginate(15);

// Querying available (non-archived) courses a student has NOT yet registered for:
$availableCourses = Course::query()
    ->whereNull('archived_at')
    ->whereDoesntHave('students', fn ($q) => $q->where('students.id', $student->id))
    ->with('department:id,code,name')
    ->withCount('students')
    ->paginate(15);
```

---

## 5. Connections to Other Laravel Features

- **Service Providers (Chapter 1.2):** `Model::preventLazyLoading(! app()->isProduction())` catches accidental N+1 bugs immediately.
- **API Resources (Chapter 1.13):** `whenLoaded('department')` and `whenCounted('students')` serialize relationships *only* if they were eager-loaded, guaranteeing Resources never trigger hidden lazy queries!
- **Transactions (Chapter 4.4):** `attach()` / `syncWithoutDetaching()` on `course_student` must run inside `DB::transaction()` with `lockForUpdate()` to protect seat capacity.

---

## 6. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Forgetting `id` or foreign key inside constrained eager loading (`with('department:code,name')`) | Eloquent needs `id` (or the FK) in PHP to match child rows to parent rows—otherwise `$course->department` is **`null`**! | Always include `id` and relevant FKs: `with('department:id,code,name')`. |
| Using `sync([$id])` to enroll a single student | **Wipes out every other student** enrolled in the course! | Use `attach()` (inside a transaction) or `syncWithoutDetaching()`. |
| Calling `$course->students()->count()` inside a loop instead of `withCount('students')` | Triggers a `COUNT(*)` SQL query per course (N+1)! | Use `Course::withCount('students')` and read `$course->students_count`. |
| Unmapped polymorphic `morphTo` models | Stores `"App\Models\Course"` in PostgreSQL; moving models breaks historical rows. | Call `Relation::enforceMorphMap([...])` in `AppServiceProvider::boot()`. |

---

## 7. Best Practices & Security

- Explicitly type-hint every relationship method (`: BelongsTo`, `: HasMany`, `: BelongsToMany`, `: HasOne`).
- Never load unbounded child collections (`$course->students` when a course has 5,000 attendees) inside JSON endpoints—paginate the relationship query (`$course->students()->paginate(20)`).
- Always pair `belongsToMany` pivots with composite `UNIQUE` indexes in PostgreSQL migrations.

---

## 8. Exercises

1. **Constrained Eager-Load Trap:** Run `Course::with('department:name')->get()` in Tinker and observe why `$course->department` returns `null`—then fix it by adding `id`.
2. **`whereDoesntHave` Query:** Write a query finding all active courses in department `1` that currently have zero assigned lecturers (`doesntHave('lecturers')`).

---

## 9. Assessment Questions & Answers

**Q1. Why does `$course->department` return `null` when you write `Course::with('department:code,name')->get()`?**  
> **Answer:** Eloquent joins eager-loaded parents and children in PHP memory by matching `courses.department_id` against `departments.id`. Omitting `id` from the selected columns prevents Eloquent from matching the records.

**Q2. What is the difference between `$course->students()->count()` and `$course->students_count` (loaded via `withCount('students')`)?**  
> **Answer:** Calling `students()->count()` executes a fresh `SELECT COUNT(*)` SQL query every time it is called. `withCount('students')` injects a correlated subquery into the initial `SELECT`, populating `students_count` on every model with zero extra queries.

**Q3. Why is calling `$course->students()->sync([$studentId])` catastrophic when registering one student for a course?**  
> **Answer:** `sync()` replaces the entire pivot set to match the given array—detaching all other students previously enrolled in that course!

**Q4. Why should polymorphic relationships always use `Relation::enforceMorphMap()`?**  
> **Answer:** It stores short stable aliases (`'course'`) instead of FQCN strings (`'App\Models\Course'`), preventing broken queries if classes are moved/refactored and preventing arbitrary class instantiation vulnerabilities.

---

## Official References

- [Laravel 13.x Documentation — Eloquent: Relationships](https://laravel.com/docs/13.x/eloquent-relationships)

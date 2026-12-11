# Chapter 4.2 — SOLID Principles & Practical Design Patterns in Laravel

> **Module:** `04-expert` | **Prerequisites:** [04-expert/01-service-container-and-dependency-injection.md](./01-service-container-and-dependency-injection.md)  
> **Laravel Topics Covered:** SOLID, Design Patterns

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Apply all five **SOLID** principles practically in Laravel without creating over-engineered abstraction layers.
2. Refactor fat controllers into focused **Action classes**, **Strategy interfaces**, **Decorators**, **Adapters**, and **Query objects**.
3. Explain why generic `BaseRepository` wrappers over Eloquent usually introduce friction rather than value—and what to use instead.

---

## 1. What They Are, Why They Exist & Problem They Solve

**SOLID** is a set of five object-oriented design principles aimed at keeping software easy to extend, test, and change safely. **Design Patterns** are proven structural solutions to recurring architectural problems.

In growing Laravel projects, dumping SQL, validation, locking, notifications, and HTTP formatting into 400-line controllers creates brittle code where changing one rule breaks three unrelated endpoints. Conversely, over-engineering every simple CRUD model with 6 layers of interfaces slows teams down. Senior Laravel engineering balances clean boundaries with framework idiomaticity.

### 1.1 Real-World Analogy

Think of **Campus Academic Governance**:
- **Single Responsibility:** The **Registration Office** verifies student records, **Faculty** approve course syllabi, and **IT** operates the announcement system—no single clerk does all three.
- **Strategy:** Whether a course checks prerequisites via `CreditCountRule` or `DepartmentMatchRule`, the enrollment desk applies a uniform `EnrollmentRule` contract without rewriting its desk procedure.

---

## 2. SOLID Mapped to Idiomatic Laravel

| Principle | Core Rule | Practical Laravel Implementation |
| :--- | :--- | :--- |
| **S — Single Responsibility** | One reason to change | `Controller` (HTTP), `FormRequest` (validation), `Policy` (authorization), `Action` (domain mutation), `JsonResource` (serialization). |
| **O — Open/Closed** | Open for extension, closed for modification | Register new `EnrollmentRule` implementations via tagged container bindings instead of editing `if/elseif` blocks in `EnrollStudentAction`. |
| **L — Liskov Substitution** | Subtypes honor parent contracts | `HttpAcademicRegistryClient` and `FakeAcademicRegistryClient` both return identical DTOs and throw identical domain exceptions. |
| **I — Interface Segregation** | Small, cohesive interfaces | Prefer `CalculatesCourseLoad` and `ChecksPrerequisites` over one 20-method `AcademicServiceInterface`. |
| **D — Dependency Inversion** | Depend on contracts, not concrete drivers | Inject `AcademicRegistryContract` instead of calling `Http::post('https://...')` directly inside an Action. |

---

## 3. Standalone Example: Strategy + Action + Pipeline Pattern

Suppose an isolated tuition/credit-fee or workload evaluator applies pluggable rules (`RuleA`, `RuleB`) cleanly via Strategy + Container Tagging:

**`app/Contracts/EnrollmentRule.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Course;
use App\Models\Student;

interface EnrollmentRule
{
    public function ensureSatisfied(Student $student, Course $course): void;
}
```

**`app/Rules/Enrollment/CourseNotArchivedRule.php` & `MaxActiveCoursesRule.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Rules\Enrollment;

use App\Contracts\EnrollmentRule;
use App\Exceptions\DomainConflictException;
use App\Models\Course;
use App\Models\Student;

final class CourseNotArchivedRule implements EnrollmentRule
{
    public function ensureSatisfied(Student $student, Course $course): void
    {
        if ($course->archived_at !== null) {
            throw new DomainConflictException('course_archived', 'Cannot register for an archived course.');
        }
    }
}
```

**`app/Actions/Enrollment/EnrollStudentAction.php` (Campus Application):**
```php
<?php

declare(strict_types=1);

namespace App\Actions\Enrollment;

use App\Contracts\EnrollmentRule;
use App\Events\StudentEnrolledInCourse;
use App\Models\Course;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

final class EnrollStudentAction
{
    /** @var iterable<EnrollmentRule> */
    private readonly iterable $rules;

    public function __construct(EnrollmentRule ...$rules)
    {
        $this->rules = $rules;
    }

    public function execute(Student $student, int $courseId): Course
    {
        return DB::transaction(function () use ($student, $courseId): Course {
            $course = Course::query()->whereKey($courseId)->lockForUpdate()->firstOrFail();

            foreach ($this->rules as $rule) {
                $rule->ensureSatisfied($student, $course);
            }

            $course->students()->attach($student->id, ['registered_at' => now('UTC')]);
            DB::afterCommit(fn () => StudentEnrolledInCourse::dispatch($course, $student));

            return $course->load('department')->loadCount('students');
        }, attempts: 3);
    }
}
```

### Step-by-Step Execution Trace

1. `StudentRegistrationController::store` validates `course_id` via `StoreRegistrationRequest` and authorizes role via `Gate`.
2. Controller delegates to `$action->execute($student, $courseId)`.
3. Inside `DB::transaction`, PostgreSQL locks `Course` row (`lockForUpdate()`).
4. `EnrollStudentAction` iterates all injected `EnrollmentRule` strategies (`CourseNotArchivedRule`, `CourseCapacityRule`, `AlreadyEnrolledRule`, `MaxActiveCoursesRule`).
5. First violated rule throws `DomainConflictException` -> rolls back transaction -> `bootstrap/app.php` renders `409 Conflict`.
6. If all pass, pivot inserts, transaction commits, and `DB::afterCommit` dispatches `StudentEnrolledInCourse`.

---

## 4. Patterns to Embrace vs. Avoid in Laravel

- **Action Classes:** Best default for mutations (`RegisterStudentAction`, `AssignLecturerAction`).
- **Query Objects (`AvailableCoursesQuery`):** Best for complex reusable read queries—keeps controllers clean without hiding Eloquent features.
- **Decorator (`CachedDepartmentDirectory`):** Ideal for adding Redis caching or metrics around read services via `$this->app->extend(...)`.
- **Adapter (`HttpRegistryAdapter`):** Isolates external vendor payload shapes from Campus domain DTOs.
- **Avoid Generic `BaseRepository` Wrappers:** Wrapping Eloquent in `find()`/`all()`/`paginate()` hides scopes, `withCount`, `cursorPaginate`, and `whenLoaded()` for zero practical benefit.

---

## 5. Common Mistakes, Best Practices & Exercises

- **Common Mistakes:** Putting `DB::transaction()` inside the controller instead of the Action; creating an interface for every single Action class that will only ever have one implementation (unnecessary indirection).
- **Best Practices:** Introduce interfaces when **two+ implementations exist** (or for external APIs/fakes); keep Action methods small and focused on one business use case.

**Exercise:** Extract a `CourseCapacityRule` and `MaxActiveCoursesRule` implementing `EnrollmentRule`, tag them in `AppServiceProvider`, and prove adding a new rule requires zero edits to `EnrollStudentAction` or `StudentRegistrationController`.

---

## 6. Assessment Questions & Answers

**Q1. Why do senior Laravel teams prefer Action classes + Query objects over generic `RepositoryInterface` wrappers around Eloquent?**  
> **Answer:** Generic repositories strip away Eloquent's expressive power (`withCount`, scopes, `cursorPaginate`, `lockForUpdate`) while adding boilerplate code nobody ever swaps away from Eloquent. Action classes encapsulate state-changing business transactions, and Query objects encapsulate complex reads.

**Q2. How does the Strategy + Container Tagging pattern satisfy the Open/Closed Principle in `EnrollStudentAction`?**  
> **Answer:** Adding a new prerequisite or enrollment rule means writing a new class implementing `EnrollmentRule` and tagging it in a Service Provider—`EnrollStudentAction` loops over injected rules without modifying its own source code.

**Q3. When *should* you wrap a dependency behind a PHP `interface` in Laravel?**  
> **Answer:** Whenever multiple runtime implementations exist (e.g., `AcademicRegistryContract` with `HttpRegistryAdapter` in production and `InMemoryRegistryAdapter` in tests/local dev) or when building a Decorator via `$this->app->extend()`.

---

## Official References

- [Laravel 13.x Documentation — Service Container](https://laravel.com/docs/13.x/container)

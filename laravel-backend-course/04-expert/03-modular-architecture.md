# Chapter 4.3 — Modular Monolith Architecture

> **Module:** `04-expert` | **Prerequisites:** [04-expert/02-solid-and-design-patterns.md](./02-solid-and-design-patterns.md)  
> **Laravel Topics Covered:** Modular Architecture

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Contrast a **Layered Monolith**, a **Modular Monolith**, and **Microservices**—and articulate the operational trade-offs of each.
2. Structure independent domain modules (`Registration`, `Curriculum`, `Enrollment`) with isolated providers, routes, actions, DTOs, and policies.
3. Prevent cross-module spaghetti dependencies automatically using **Pest Architecture Tests**.

---

## 1. What It Is, Why It Exists & Problem It Solves

As a codebase expands, grouping files solely by technical type (`app/Models/`, `app/Http/Controllers/`) scatters every business capability across 6–8 folders and allows any class to call any other class freely. On the other extreme, splitting a small/medium team's API into 6 microservices introduces network latency, distributed transaction nightmares, and duplicated deployments.

A **Modular Monolith** keeps **one deployable Laravel codebase and one PostgreSQL database**, while enforcing strict vertical **domain module boundaries** inside the repository.

### 1.1 Real-World Analogy

Think of a **University Campus Administration Building**:
- **Registration**, **Curriculum**, and **Enrollment** work under one roof sharing one utility grid (**single Laravel runtime + PostgreSQL**), yet each office has its own locked filing room (**private Models/Actions**) and communicates with other offices only through official inter-office memos (**Contracts/DTOs & Domain Events**).

---

## 2. Campus Modular Directory Structure & Wiring

```text
app/
├── Modules/
│   ├── Registration/
│   │   ├── Actions/RegisterStudentAction.php
│   │   ├── DTOs/RegisteredStudentData.php
│   │   ├── Http/Controllers/StudentController.php
│   │   ├── Models/Student.php
│   │   ├── Policies/StudentPolicy.php
│   │   ├── Providers/RegistrationServiceProvider.php
│   │   └── Routes/api_v1.php
│   ├── Curriculum/
│   │   ├── Http/Controllers/ (DepartmentController.php, CourseController.php)
│   │   ├── Models/ (Department.php, Lecturer.php, Course.php)
│   │   ├── Policies/CoursePolicy.php
│   │   ├── Providers/CurriculumServiceProvider.php
│   │   └── Routes/api_v1.php
│   └── Enrollment/
│       ├── Actions/EnrollStudentAction.php
│       ├── Events/StudentEnrolledInCourse.php
│       ├── Providers/EnrollmentServiceProvider.php
│       └── Routes/api_v1.php
└── Shared/
    ├── Contracts/StudentLookupContract.php
    ├── Enums/UserRole.php
    └── Http/Responses/ApiResponse.php
```

**Module Provider (`app/Modules/Enrollment/Providers/EnrollmentServiceProvider.php`):**
```php
<?php

declare(strict_types=1);

namespace App\Modules\Enrollment\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class EnrollmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Register module-specific interface bindings
    }

    public function boot(): void
    {
        Route::prefix('api/v1')
            ->middleware(['api', 'auth:sanctum', 'throttle:api'])
            ->group(__DIR__ . '/../Routes/api_v1.php');
    }
}
```

Register module providers inside `bootstrap/providers.php` alongside `AppServiceProvider`.

### Enforcing Boundaries with Pest Architecture Tests

```php
// tests/Architecture/ModuleBoundariesTest.php
arch('registration module never accesses enrollment internals directly')
    ->expect('App\Modules\Registration')
    ->not->toUse('App\Modules\Enrollment\Actions');

arch('curriculum module never mutates student records directly')
    ->expect('App\Modules\Curriculum')
    ->not->toUse('App\Modules\Registration\Actions');
```

---

## 3. Step-by-Step Cross-Module Interaction Trace

1. Registration Office registers a new student (`POST /api/v1/students`) via `Registration\Actions\RegisterStudentAction`.
2. `Registration` module persists `User` + `Student` and dispatches `Shared\Events\StudentRegistered`.
3. If `Enrollment` needs to verify a student's admission status, it injects `Shared\Contracts\StudentLookupContract` (returning a readonly `StudentSummaryDto`) rather than importing `Registration`'s internal Actions directly.

---

## 4. Common Mistakes, Best Practices & Exercises

- **Common Mistakes:** Circular synchronous calls (`Registration` -> `Enrollment` -> `Registration`); sharing raw Eloquent write models casually across modules instead of explicit Contracts/DTOs; splitting into microservices prematurely before module boundaries stabilize.
- **Best Practices:** Start the Campus project with standard Laravel structure (Stages 1–8) while learning fundamentals, and adopt Modular structure only as domain complexity warrants it; protect boundaries via CI `arch()` tests.

**Exercise:** Write a Pest `arch()` test verifying that no module under `App\Modules\*` imports controllers from another module (`App\Modules\*\Http\Controllers`).

---

## 5. Assessment Questions & Answers

**Q1. Why is a Modular Monolith typically preferred over Microservices for systems like the Campus Course Management System?**  
> **Answer:** It achieves strong domain isolation, clear ownership, and enforced module contracts without distributed network latency, eventual-consistency headaches, split PostgreSQL transactions, or multi-repo CI/CD overhead.

**Q2. How do two modules inside a Modular Monolith communicate without creating tight coupling?**  
> **Answer:** Through **Shared Contracts returning immutable DTOs** (for synchronous read queries) and **Domain Events** (for asynchronous side effects).

---

## Official References

- [Laravel 13.x Documentation — Service Providers](https://laravel.com/docs/13.x/providers)
- [Pest PHP — Architecture Testing](https://pestphp.com/docs/arch-testing)

# Chapter 1.13 — API Resources & Serialization

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/12-collections-mutators-and-casts.md](./12-collections-mutators-and-casts.md)  
> **Laravel Topics Covered:** API Resources, Serialization  
> **Campus Stages:** Feeds [Stage 5](../05-campus-project/stage-05-course-management.md), [Stage 6](../05-campus-project/stage-06-lecturer-course-assignment.md) & [Stage 7](../05-campus-project/stage-07-student-course-registration.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain why returning raw Eloquent models directly (`return $student;`) violates **Excessive Data Exposure** and couples database columns to public API contracts.
2. Control basic model serialization (`$hidden`, `$visible`, `makeHidden`, `serializeDate`) and explain why dedicated **API Resources (`JsonResource`)** supersede `$hidden` for APIs.
3. Build versioned `JsonResource` classes using `when()`, `whenLoaded()`, `whenCounted()`, and `whenPivotLoaded()`.
4. Preserve Laravel's pagination metadata (`data`, `links`, `meta`) automatically via `CourseResource::collection($paginated)`.

---

## 1. What It Is & Why It Exists

### 1.1 Serialization vs. API Resources

- **Model Serialization (`toArray()` / `toJson()`):** Converts an Eloquent model and its loaded relations into arrays/JSON directly. Controlled coarsely via `$hidden` / `$visible` on the model.
- **API Resources (`Illuminate\Http\Resources\Json\JsonResource`):** An explicit **presentation/transformation layer** between Eloquent models and outgoing JSON responses.

### 1.2 The Problem It Solves

Returning `return $user;` or `return response()->json($course);` directly creates three severe problems:
1. **Excessive Data Exposure (OWASP API3):** Accidental `load()` or new migration columns automatically leak into the JSON response (internal notes, emails, `remember_token`, pivot timestamps).
2. **Schema Coupling:** Renaming a database column (`teaching_info` -> `syllabus_summary`) breaks every mobile and external client unless decoupled by a Resource mapping.
3. **Hidden N+1 Triggers:** Calling `$this->department` inside `toArray()` silently lazy-loads `department` unless guarded with `whenLoaded()`.

---

## 2. How `JsonResource` Works Internally

1. `JsonResource` delegates property reads (`$this->code`) to the wrapped `$this->resource` model via PHP's `__get()` proxy.
2. When a controller returns `new CourseResource($course)` or `CourseResource::collection($paginator)`:
   - Laravel checks if `$resource` is an `AbstractPaginator`. If yes, `AnonymousResourceCollection` wraps each item in `CourseResource` **and** automatically injects `links` and `meta` alongside `"data"`.
   - `whenLoaded('department')` checks `$this->resource->relationLoaded('department')`: if loaded, it invokes the closure; if not loaded, it returns a `MissingValue` sentinel object that `JsonResource::filter()` strips completely from the final JSON!

---

## 3. Standalone Example: Nested Resource With Conditional Attributes

```bash
php artisan make:resource Api/V1/DepartmentResource
php artisan make:resource Api/V1/CourseResource
```

**`app/Http/Resources/Api/V1/DepartmentResource.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DepartmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'code'        => $this->code,
            'name'        => $this->name,
            'description' => $this->whenNotNull($this->description),
        ];
    }
}
```

**`app/Http/Resources/Api/V1/CourseResource.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CourseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'code'           => $this->code,
            'title'          => $this->title,
            'credits'        => $this->credits,
            'capacity'       => $this->capacity,
            'teaching_info'  => $this->teaching_info,
            'is_archived'    => $this->archived_at !== null,
            'archived_at'    => $this->archived_at?->toIso8601String(),
            'department'     => new DepartmentResource($this->whenLoaded('department')),
            'lecturers'      => LecturerSummaryResource::collection($this->whenLoaded('lecturers')),
            'enrolled_count' => $this->whenCounted('students'),
            'pivot'          => $this->whenPivotLoaded('course_lecturer', fn (): array => [
                'is_primary' => (bool) $this->pivot->is_primary,
            ]),
        ];
    }
}
```

Notice:
- Calling `CourseResource::make($course)` without loading `department` omits the `'department'` key entirely instead of returning `null` or firing a lazy query!
- Returning `CourseResource::collection($courses)->response()->setStatusCode(200)` returns clean paginated JSON:

```json
{
  "data": [
    {
      "id": 15,
      "code": "CS301",
      "title": "Database Systems",
      "credits": 3,
      "capacity": 40,
      "teaching_info": "Tues/Thurs 10:00 Lab B",
      "is_archived": false,
      "archived_at": null,
      "department": { "id": 1, "code": "CS", "name": "Computer Science" },
      "enrolled_count": 28
    }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "per_page": 15, "total": 42 }
}
```

---

## 4. Applying It to the Campus Course Management System

Every Campus actor resource (`DepartmentResource`, `StudentResource`, `LecturerResource`, `CourseResource`) lives under `app/Http/Resources/Api/V1/`:
- **Role-conditional fields:** `StudentResource` can expose `email` only to Registration Office or the owning student via `$this->when($request->user()?->canViewEmailFor($this->resource), $this->user->email)`.
- **Consistency:** Both `GET /courses` and `POST /courses` (`201 Created`) serialize through `CourseResource`, guaranteeing clients receive the exact same JSON shape for a resource everywhere.

---

## 5. Connections to Other Laravel Features

- **Eloquent Relationships (Chapter 1.11):** `whenLoaded()` and `whenCounted()` directly consume eager-loaded relationships.
- **API Documentation / Scribe (Chapter 2.2):** Scribe inspects `JsonResource` response calls to generate accurate OpenAPI schemas.
- **API Security (Chapter 4.5):** Eliminates OWASP API3 (Broken Object Property Level Authorization / Excessive Data Exposure).

---

## 6. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Writing `$this->department->name` inside `CourseResource` without `whenLoaded` | Triggers `LazyLoadingViolationException` or silent N+1 queries whenever `department` wasn't eager-loaded. | Always wrap relations in `new DepartmentResource($this->whenLoaded('department'))`. |
| Returning `Model::toArray()` with only `$hidden` | New sensitive columns added later leak by default unless remembered in `$hidden`. | Use explicit allow-list `JsonResource` arrays—nothing leaves unless explicitly listed! |
| Wrapping `CourseResource::collection($paginator)` inside `ApiResponse::success(...)` | Double-wraps `data` (`{"data": {"data": [...]}}`) and strips `meta`/`links`! | Return `CourseResource::collection($paginator)` directly for paginated collections. |

---

## 7. Best Practices & Security

- **Allow-list, never block-list:** Explicitly list every field inside `toArray()` rather than returning `$this->resource->toArray()`.
- Format timestamps consistently with `->toIso8601String()` in UTC.
- Never execute database queries inside `JsonResource::toArray()`; prepare all eager loads (`with`, `withCount`) in the controller or query class.

---

## 8. Exercises

1. **Missing Relation Guard:** Call `new CourseResource($course)` *with* and *without* `->load('department')` in Tinker, convert both to JSON, and verify `'department'` appears only when loaded.
2. **Pagination Envelope:** Return `CourseResource::collection(Course::with('department')->withCount('students')->paginate(5))` from a route and inspect `data`, `links`, and `meta`.
3. **Lab Assignment:** Complete [Lab 06 — Relationships, Casts & API Resources](../06-laboratory-exercises/lab-06-relationships-casts-resources.md).

---

## 9. Assessment Questions & Answers

**Q1. Why are `JsonResource` classes safer than relying solely on Eloquent's `$hidden` array?**  
> **Answer:** `$hidden` is a block-list (everything not listed is serialized, so newly added columns leak automatically), whereas `JsonResource` is an explicit allow-list where only intentionally mapped fields are serialized—and it cleanly transforms schema names and nested conditional relations.

**Q2. What does `$this->whenLoaded('department')` return internally when `department` was NOT eager-loaded, and why does that prevent N+1 queries?**  
> **Answer:** It checks `relationLoaded('department')`. When false, it does not access `$this->resource->department` (preventing lazy loading) and returns a `MissingValue` sentinel that Laravel strips from the output array.

**Q3. Why should you never wrap `CourseResource::collection($paginator)` inside `response()->json(['data' => ...])`?**  
> **Answer:** Calling `->json(['data' => $collection])` converts the `AnonymousResourceCollection` into a plain array, losing the `links` and `meta` pagination envelopes and creating redundant `data.data` nesting.

**Q4. How do you serialize pivot table columns (like `is_primary` on `course_lecturer`) cleanly inside a Resource?**  
> **Answer:** Use `$this->whenPivotLoaded('course_lecturer', fn () => ['is_primary' => (bool) $this->pivot->is_primary])`.

---

## Official References

- [Laravel 13.x Documentation — Eloquent: Serialization](https://laravel.com/docs/13.x/eloquent-serialization)
- [Laravel 13.x Documentation — Eloquent: API Resources](https://laravel.com/docs/13.x/eloquent-resources)

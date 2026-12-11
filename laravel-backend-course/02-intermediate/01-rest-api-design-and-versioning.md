# Chapter 2.1 — REST API Design, Versioning, and Deprecation

> **Module:** `02-intermediate` | **Prerequisites:** Module 1 (`01-beginner`)  
> **Campus Stages:** Feeds [Stage 8](../05-campus-project/stage-08-authentication-and-authorization.md) & all Campus endpoints

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Apply Roy Fielding's **six REST architectural constraints** and diagnose violations (such as server-side session state).
2. Model non-CRUD domain workflows (archiving a course, assigning a lecturer, enrolling a student) cleanly as REST resources or sub-resource state transitions.
3. Distinguish **breaking** from **non-breaking** API changes and implement **URI versioning** (`routes/api_v1.php`, `routes/api_v2.php`) without duplicating domain logic.
4. Design a clean **API deprecation policy** using HTTP `Deprecation` and `Sunset` response headers.

---

## 1. REST Architecture & Why Design Discipline Matters

### 1.1 The Six REST Constraints

1. **Client–Server Separation:** Clients own UI/presentation; the Laravel backend owns data, invariants, and security.
2. **Statelessness:** Every HTTP request contains all authentication and context needed to process it—zero server-side conversational session memory between API calls.
3. **Cacheability:** Responses declare whether clients/CDNs may cache them (`Cache-Control: public, max-age=60` for public course catalog vs. `Cache-Control: no-store` for private student profiles).
4. **Uniform Interface:** Plural resource nouns (`/courses`, `/students`), standard HTTP verbs (`GET`/`POST`/`PATCH`/`DELETE`), self-descriptive status codes, and consistent JSON envelopes.
5. **Layered System:** Clients cannot tell whether they are talking directly to PHP-FPM, through Nginx, behind Cloudflare, or via an API gateway.
6. **Code on Demand (Optional):** Not used in backend JSON APIs.

### 1.2 Real-World Analogy

Think of a published REST API as an **international shipping container standard**: ports, cranes, trucks, and ships can be upgraded or replaced independently without breaking global trade *only* because the container dimensions and latch points (**the API contract**) never break silently.

---

## 2. Resource Modeling & Non-CRUD Domain Actions

### 2.1 Four Resource Naming Rules

1. **Plural nouns, never verbs:** `/api/v1/courses`, not `/api/v1/getAllCourses` or `/api/v1/createCourse`.
2. **Lowercase kebab-case:** `/api/v1/courses/15/teaching-info`, not `/teachingInfo` or `/Teaching_Info`.
3. **Max 2 levels of nesting:** `/departments/{department}/courses` is clear; `/departments/{d}/courses/{c}/lecturers/{l}/schedules` becomes brittle—use shallow routes (`/courses/{course}/lecturers`).
4. **Model non-CRUD actions as sub-resources or state patches:**
   - Assigning a lecturer to a course -> `POST /api/v1/courses/{course}/lecturers` (creating a relationship record!).
   - Registering a student -> `POST /api/v1/student/registrations` (creating a registration resource).
   - Archiving a course -> `DELETE /api/v1/courses/{course}` (or `POST /api/v1/courses/{course}/archive` if distinct from hard deletion).

---

## 3. Versioning, Breaking Changes & Deprecation

### 3.1 What Breaks Existing Clients?

| Breaking Change (Requires `v2`) | Non-Breaking Change (Safe in `v1`) |
| :--- | :--- |
| Removing or renaming a JSON field (`title` -> `course_title`) | Adding a **new optional** JSON field (`syllabus_url`) |
| Changing a field's type (`credits: 3` -> `"3"`) | Adding an optional query filter (`?credits=3`) |
| Adding a new **required** field to an existing `POST` payload | Adding a brand-new endpoint (`GET /v1/courses/{id}/announcements`) |
| Changing an error code or status code clients switch on | Fixing a `500` crash to return proper `422`/`409` |

### 3.2 Versioning Strategies & Clean Laravel Implementation

URI path versioning (`/api/v1/...`, `/api/v2/...`) is the most transparent and cache-friendly strategy for mobile, web, and third-party APIs (header-based `Accept: application/vnd.campus.v2+json` hides version visibility in browser/cURL logs).

**Clean File Separation (`routes/api.php`):**
```php
Route::prefix('v1')->name('v1.')->group(base_path('routes/api_v1.php'));
// When v2 ships, share domain Services/Actions while exposing V2 Controllers & V2 JsonResources:
// Route::prefix('v2')->name('v2.')->group(base_path('routes/api_v2.php'));
```

### 3.3 Deprecation Middleware (RFC 8594 / `Deprecation` & `Sunset` Headers)

Never turn off `v1` silently on launch day. Announce a deprecation window and attach standard headers via middleware:

```php
// app/Http/Middleware/DeprecationHeaders.php
public function handle(Request $request, Closure $next, string $sunsetDate): Response
{
    $response = $next($request);
    $response->headers->set('Deprecation', 'true');
    $response->headers->set('Sunset', $sunsetDate); // e.g., 'Wed, 30 Jun 2027 23:59:59 GMT'

    return $response;
}
```

---

## 4. Connections, Mistakes & Exercises

- **Connections:** Feeds directly into OpenAPI generation (Chapter 2.2), Postman collections (Chapter 2.3), and Modular Actions (Chapter 4.2) where `V1` and `V2` controllers reuse identical domain Services.
- **Common Mistakes:** Copying entire domain models/services into `V2/` instead of only versioning `V2/Controllers` + `V2/Resources`; changing JSON field names in-place on `v1`; forgetting `Cache-Control: no-store` on authenticated user responses.
- **Exercise:** Audit all Campus endpoints in `05-campus-project/README.md` and classify each change scenario (adding `archived_at` to `CourseResource` vs. renaming `student_number` to `matric_id`) as breaking or non-breaking.

---

## 5. Assessment Questions & Answers

**Q1. Why should `Cache-Control: no-store` be returned on `GET /api/v1/student/profile` while `Cache-Control: public, max-age=60` may fit public department lists?**  
> **Answer:** Shared proxies or CDNs must never cache user-specific authenticated responses (`no-store`), whereas public, non-personalized reference data can safely be cached briefly to reduce database load.

**Q2. How do you introduce a breaking rename (`title` -> `name`) in `CourseResource` without breaking existing mobile clients on `/api/v1/courses`?**  
> **Answer:** Keep `V1\CourseResource` returning `title` on `routes/api_v1.php`, add `V2\CourseResource` returning `name` on `routes/api_v2.php` sharing the same `Course` model/service, and attach `Deprecation`/`Sunset` headers to `v1`.

---

## Official References

- [IETF RFC 9110 — HTTP Caching & Semantics](https://httpwg.org/specs/rfc9110.html)
- [Laravel 13.x Documentation — Routing](https://laravel.com/docs/13.x/routing)

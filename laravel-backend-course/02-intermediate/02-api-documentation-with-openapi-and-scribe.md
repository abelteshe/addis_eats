# Chapter 2.2 — API Documentation with OpenAPI & Scribe

> **Module:** `02-intermediate` | **Prerequisites:** [02-intermediate/01-rest-api-design-and-versioning.md](./01-rest-api-design-and-versioning.md)  
> **Tools:** OpenAPI 3.1 · `knuckleswtf/scribe` (or `darkaonline/l5-swagger`)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain why **generated** OpenAPI documentation beats hand-written documentation (zero contract drift).
2. Read and structure an **OpenAPI 3.1** specification (`paths`, `components/schemas`, `securitySchemes`).
3. Configure **Scribe** in Laravel 13 to introspect routes, `FormRequest` rules, and `JsonResource` outputs—including generating a Postman collection and `openapi.yaml`.
4. Maintain an explicit **`ERRORS.md` Error Catalogue** alongside generated docs.

---

## 1. What It Is & Why Generated Docs Matter

### 1.1 The Drift Problem

Hand-written API documentation in Notion or Markdown becomes stale the week a developer adds a required validation rule or renames a query parameter. **Generated OpenAPI documentation** derives parameters, types, validation constraints, and response schemas directly from your actual PHP code (`routes/api_v1.php`, `FormRequest::rules()`, `JsonResource`) during CI/build.

### 1.2 Scribe vs. L5-Swagger

| Tool | Approach | Strengths |
| :--- | :--- | :--- |
| **`knuckleswtf/scribe`** | Static analysis + `FormRequest` inspection + response-call / `#[ResponseFromApiResource]` | Minimal boilerplate, generates clean HTML docs, `openapi.yaml`, *and* Postman collection JSON |
| **`darkaonline/l5-swagger`** | PHP `#[OA\Get(...)]` OpenAPI attributes | 100% explicit OpenAPI control, verbose annotations |

---

## 2. Installing & Configuring Scribe in Laravel 13

```bash
composer require --dev knuckleswtf/scribe
php artisan vendor:publish --tag=scribe-config
```

Key settings in `config/scribe.php`:

```php
return [
    'title' => 'Campus Course Management API',
    'description' => 'Backend REST API for Registration Office, Department, Lecturer, and Student workflows.',
    'base_url' => env('APP_URL', 'http://127.0.0.1:8000'),
    'routes' => [
        [
            'match' => ['prefixes' => ['api/v1/*']],
        ],
    ],
    'auth' => [
        'enabled' => true,
        'in' => 'bearer',
        'name' => 'Authorization',
    ],
    'postman' => ['enabled' => true],
    'openapi' => ['enabled' => true],
];
```

### Documenting Endpoints Cleanly (Minimal Annotations)

Scribe reads validation rules automatically from `StoreCourseRequest::rules()`. Enhance it with `bodyParameters()` or PHP attributes (`#[Group]`, `#[ResponseFromApiResource]`):

```php
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromApiResource;

#[Group('Courses', 'Department course catalog management')]
final class CourseController
{
    #[ResponseFromApiResource(CourseResource::class, Course::class, status: 201)]
    public function store(StoreCourseRequest $request): JsonResponse
    {
        // ...
    }
}
```

Generate docs & OpenAPI spec:

```bash
php artisan scribe:generate
```

Outputs:
- Interactive docs at `/docs`
- Machine-readable OpenAPI YAML at `storage/app/private/scribe/openapi.yaml` (or `public/docs/openapi.yaml`)
- Ready-to-import Postman collection at `public/docs/collection.json`

---

## 3. Standalone Verification & Security

- **Protect `/docs` in production if private:** Either gate `scribe` routes behind authentication/VPN or publish only `openapi.yaml` to authorized partners.
- **Never point Scribe's `responseCalls` at a live database!** Run `scribe:generate` against a clean seeded local/CI database (`php artisan migrate:fresh --seed`) inside a rollback transaction (`'database_connections_to_transact' => ['pgsql']`).
- **Publish an explicit Error Catalogue (`ERRORS.md`):** Document every stable `error.code` (`validation_failed`, `unauthenticated`, `forbidden`, `not_found`, `course_full`, `already_registered`) and its HTTP status code.

---

## 4. Exercises & Assessment Q&A

**Exercise:** Install Scribe in a practice project, annotate `DepartmentController` and `StoreDepartmentRequest`, run `php artisan scribe:generate`, and inspect the generated `openapi.yaml` and `collection.json`.

**Q1. Why does Scribe recommend configuring `database_connections_to_transact => ['pgsql']` during `scribe:generate`?**  
> **Answer:** When Scribe executes example `POST`/`PATCH` response calls to capture real JSON payloads, wrapping each call in a PostgreSQL transaction and rolling back afterward prevents documentation generation from mutating or polluting your seeded database.

**Q2. What breaks if you rely solely on manual Markdown API docs without CI regeneration?**  
> **Answer:** Docs silently drift from `FormRequest` rules and `JsonResource` fields, causing frontend/mobile integration failures.

---

## Official References

- [OpenAPI Specification 3.1](https://spec.openapis.org/oas/latest.html)
- [Scribe for Laravel Documentation](https://scribe.knuckles.wtf/laravel)

# Chapter 3.12 — Localization & Full-Text Search (PostgreSQL & Scout)

> **Module:** `03-advanced` | **Prerequisites:** Modules 1–2  
> **Laravel Topics Covered:** Localization, Search  
> **Campus Stage:** Feeds [Stage 9 — Advanced Laravel Features](../05-campus-project/stage-09-advanced-laravel-features.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Configure backend API **Localization** (`lang/` files, `SetLocale` middleware reading `Accept-Language`, `__()`, `trans_choice()`) without storing state in sessions.
2. Implement fast **PostgreSQL Full-Text Search** (`to_tsvector`, `websearch_to_tsquery`, `GIN` indexes, `ts_rank`) inside Eloquent queries.
3. Integrate **Laravel Scout** (`#[SearchUsingFullText]`, `database`/`meilisearch` drivers) and know when native PostgreSQL FTS beats external search engines.

---

## 1. API Localization (`Accept-Language` Middleware)

Because REST APIs are stateless, locale must be negotiated **per request** via the `Accept-Language` header (validated against an allow-list `['en', 'am', 'fr']`):

```bash
php artisan lang:publish
```

**Middleware (`app/Http/Middleware/SetLocale.php`):**
```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    private const SUPPORTED = ['en', 'am'];

    public function handle(Request $request, Closure $next): Response
    {
        $preferred = $request->getPreferredLanguage(self::SUPPORTED) ?? 'en';
        App::setLocale($preferred);

        $response = $next($request);
        $response->headers->set('Content-Language', $preferred);

        return $response;
    }
}
```

Use translation keys in domain exceptions and responses:
```php
// lang/en/campus.php -> 'course_full' => 'Course :code has reached its capacity of :capacity students.'
throw new DomainConflictException('course_full', __('campus.course_full', [
    'code'     => $course->code,
    'capacity' => $course->capacity,
]));
```

---

## 2. Full-Text Search (PostgreSQL `tsvector` + GIN vs. Laravel Scout)

### 2.1 Why `ILIKE '%keyword%'` Hits a Wall

`WHERE title ILIKE '%database%'` with a leading `%` **cannot use a standard B-Tree index**—it forces a Sequential Scan across every row!

### 2.2 PostgreSQL Native Full-Text Search (`to_tsvector` + `GIN`)

PostgreSQL includes built-in stemming, stop-words, ranking (`ts_rank`), and inverted `GIN` indexes (`whereFullText()` in Laravel!):

**Migration:**
```php
DB::statement("
    ALTER TABLE courses
    ADD COLUMN search_vector tsvector
    GENERATED ALWAYS AS (
        setweight(to_tsvector('english', coalesce(code, '')), 'A') ||
        setweight(to_tsvector('english', coalesce(title, '')), 'B') ||
        setweight(to_tsvector('english', coalesce(teaching_info, '')), 'C')
    ) STORED
");
DB::statement('CREATE INDEX courses_search_vector_gin ON courses USING GIN (search_vector)');
```

**Eloquent Query (`whereFullText` / `websearch_to_tsquery`):**
```php
$courses = Course::query()
    ->whereNull('archived_at')
    ->whereFullText(['code', 'title', 'teaching_info'], $term, ['mode' => 'websearch'])
    ->paginate(15);
```

### 2.3 Laravel Scout (`database` vs. `meilisearch`)

When you need typo tolerance (`"databse"` -> `"database"`), faceted counts, or multi-million-row sub-20ms search, install **Laravel Scout** (`composer require laravel/scout`) and add `Searchable` + `toSearchableArray()` on `Course`—or use Scout's built-in `database` driver with `#[SearchUsingFullText(['title', 'teaching_info'])]` backed by PostgreSQL directly.

---

## 3. Common Mistakes & Assessment Q&A

- **Mistake 1:** Accepting arbitrary `Accept-Language` strings into `App::setLocale()` without whitelisting—validate via `$request->getPreferredLanguage(self::SUPPORTED)`.
- **Mistake 2:** Relying on `LIKE '%term%'` on large tables without `GIN` trigram (`pg_trgm`) or `tsvector` indexes.

**Q1. Why can a standard PostgreSQL B-Tree index speed up `code ILIKE 'CS%'` yet fail completely on `title ILIKE '%systems%'`?**  
> **Answer:** A leading `%` wildcard means PostgreSQL cannot jump to a prefix range inside the B-Tree, forcing a full sequential scan. Use `tsvector` + `GIN` indexes (`whereFullText`) or `pg_trgm` GIN indexes for infix/full-text search.

**Q2. In a stateless REST API, where should the active locale come from on each request?**  
> **Answer:** From the `Accept-Language` HTTP request header (validated via an allow-list in middleware), never from server-side session state.

---

## 4. Exercises

1. **Locale Negotiation:** Add `lang/en/campus.php` and `lang/am/campus.php`, send `Accept-Language: am` via `curl`, and confirm the localized error message and `Content-Language: am` header return.
2. **GIN Index Plan Check:** Seed 1,000 courses and run `EXPLAIN ANALYZE` on `whereFullText(...)` to confirm PostgreSQL executes a `Bitmap Index Scan` on `courses_search_vector_gin`.

---

## Official References

- [Laravel 13.x Documentation — Localization](https://laravel.com/docs/13.x/localization)
- [Laravel 13.x Documentation — Full-Text Search & Laravel Scout](https://laravel.com/docs/13.x/scout)

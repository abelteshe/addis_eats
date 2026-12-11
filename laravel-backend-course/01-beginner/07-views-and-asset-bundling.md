# Chapter 1.7 — Views (Blade) & Asset Bundling (Vite) — Backend Perspective

> **Module:** `01-beginner` | **Prerequisites:** [01-beginner/06-controllers-requests-and-responses.md](./06-controllers-requests-and-responses.md)  
> **Laravel Topics Covered:** Views, Asset Bundling  
> **Course Boundary:** Backend-only course—no SPA or browser frontend app is built; we master Blade & Vite for server-rendered emails, printable receipts, API docs, and deployment diagnostics.

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain how Laravel's **Blade engine** compiles `.blade.php` templates into cached native PHP scripts inside `storage/framework/views/`.
2. Distinguish XSS-safe output (`{{ $var }}`) from unescaped output (`{!! $var !!}`) and build reusable Blade components for server-rendered emails and PDFs.
3. Explain how **Vite** (`vite.config.js` + `public/build/manifest.json`) bundles assets with content hashes for HTTP cache busting—and why pure JSON APIs still encounter Vite errors if misconfigured.
4. Render a Campus course enrollment summary email/receipt template purely on the backend without building a frontend application.

---

## 1. Views (Blade)

### 1.1 What It Is & Why It Exists

**Blade** is Laravel's zero-overhead server-side templating engine (`resources/views/*.blade.php`). Even in a pure backend REST API project, backend engineers still need server-side HTML rendering for:
- **Transactional Emails** (`Mailable` HTML & Markdown email templates)
- **Generated PDFs** (e.g., Campus course registration confirmation slips)
- **Generated API Documentation & Monitoring Dashboards** (Scribe, Horizon, Telescope, Pulse)

Without a structured template engine, concatenating HTML strings inside PHP controllers creates unreadable code and severe **Cross-Site Scripting (XSS)** vulnerabilities.

### 1.2 How It Works Internally

1. **Compiler (`BladeCompiler`):** Blade does **not** interpret templates dynamically on every request. On the first render (or when a file's mtime changes), `Illuminate\View\Compilers\BladeCompiler` regex-compiles directives (`@if`, `@foreach`, `<x-alert>`) into plain PHP files stored under `storage/framework/views/<sha1>.php`.
2. **View Cache (`php artisan view:cache`):** In production, pre-compiles every `.blade.php` template during deployment so PHP-FPM + OPcache execute raw PHP directly with zero regex overhead.
3. **Automatic XSS Escaping (`e()` helper):** `{{ $studentName }}` compiles to `<?php echo e($studentName); ?>`, which runs `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. If a malicious student registers with name `<script>alert(1)</script>`, Blade renders literal `&lt;script&gt;` text instead of executable JavaScript.

### 1.3 Real-World Analogy

Think of **Blade** as a **university registrar's laser-printed certificate template**:
- You design one clean template with blank fields (`{{ $studentName }}`, `{{ $courseCode }}`).
- `view:cache` pre-loads the template plates onto the press so every certificate prints instantly.
- `{{ ... }}` sanitizes ink inputs automatically so nobody can inject forged formatting codes into the document.

---

## 2. Asset Bundling (Vite)

### 2.1 What It Is & Why It Exists

**Asset Bundling** compiles, minifies, tree-shakes, and content-hashes CSS/JS files for browser delivery. Laravel uses **Vite** (`vite.config.js` + `laravel-vite-plugin`).

### 2.2 How It Works Internally (`dev` Server vs. `manifest.json`)

| Mode | How `@vite(...)` Resolves Assets | When Used |
| :--- | :--- | :--- |
| **Development (`npm run dev`)** | Sees `public/hot` file -> injects `<script type="module" src="http://localhost:5173/...">` for Hot Module Replacement (HMR). | Interactive frontend dev |
| **Production (`npm run build`)** | Reads `public/build/manifest.json` -> maps `resources/css/app.css` to `/build/assets/app-C4f91a2b.css` (immutable content hash!). | Production / Docker |

> **Why Backend Engineers Hit `"Vite manifest not found at: public/build/manifest.json"`:**  
> When an HTML view (or package view) uses `@vite(...)` while `npm run dev` is stopped and `npm run build` has never run, Laravel throws `ViteManifestNotFoundException` (`500`). For pure backend APIs, either omit `@vite` from Blade email/PDF templates (emails use inline CSS!) or run `npm run build` in your CI/Docker stage when serving built docs/dashboards.

---

## 3. Standalone Example: Rendering a Blade Template Without HTTP Browser UI

Prove Blade compiles and renders HTML cleanly from PHP/Artisan using `view()->render()`—ideal for testing email bodies or PDF HTML before sending:

### 3.1 File Structure & Code

**`resources/views/components/badge.blade.php`:**
```blade
@props(['label'])

<span style="display:inline-block;padding:2px 8px;border-radius:4px;background:#eef2ff;color:#1e3a8a;font-size:12px;">
    {{ $label }}
</span>
```

**`resources/views/emails/enrollment-slip.blade.php`:**
```blade
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Course Registration Confirmation</title>
</head>
<body style="font-family:sans-serif;color:#111827;">
    <h1>Campus Course Registration Slip</h1>
    <p>Student: <strong>{{ $studentName }}</strong> ({{ $studentNumber }})</p>
    <p>Course: <x-badge :label="$courseCode" /> {{ $courseTitle }}</p>
    <p>Credits: {{ $credits }}</p>
</body>
</html>
```

### 3.2 Render & Verify in Tinker (No Frontend Required)

```bash
php artisan tinker --execute 'echo view("emails.enrollment-slip", [
    "studentName" => "Sara <script>alert(1)</script>",
    "studentNumber" => "STU-2026-0042",
    "courseCode" => "CS301",
    "courseTitle" => "Database Systems",
    "credits" => 3,
])->render();'
```

Expected HTML snippet (notice `<script>` is safely HTML-encoded):
```html
<p>Student: <strong>Sara &lt;script&gt;alert(1)&lt;/script&gt;</strong> (STU-2026-0042)</p>
<p>Course: <span ...>CS301</span> Database Systems</p>
```

Inspect the compiled PHP file created inside `storage/framework/views/`—you will see native PHP `<?php echo e($studentName); ?>`.

---

## 4. Applying It to the Campus Course Management System

In our backend-only **Campus Course Management System**:
1. **No frontend SPA is built** in Laravel—all API routes return JSON via `routes/api.php`.
2. **Blade is reserved strictly for:**
   - **Stage 9 Mailable Templates** (`resources/views/mail/courses/announcement.blade.php`) sent asynchronously via queues when a Lecturer publishes a course announcement.
   - **Self-contained printable/PDF HTML** using inline CSS (never `@vite`, because email clients and PDF renderers cannot reach Vite dev servers or external manifest assets cleanly).
3. **Production caching:** `php artisan view:cache` pre-compiles all mail/notification Blade views in Docker builds.

---

## 5. Connections to Other Laravel Features

- **Mail & Notifications (Chapter 3.9):** Markdown Mailables (`<x-mail::message>`) compile directly through Blade components.
- **Protection / XSS (Chapter 1.5):** Blade `{{ }}` enforces output escaping at the HTML boundary.
- **Deployment (Chapter 4.9):** `php artisan optimize` runs `config:cache`, `route:cache`, `event:cache`, and `view:cache`.

---

## 6. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Using `{!! $userInput !!}` for user-supplied fields | Disables `htmlspecialchars()`, introducing stored XSS in emails/PDFs/admin views. | Always use `{{ $userInput }}`; reserve `{!! !!}` strictly for trusted, sanitized HTML. |
| Leaving `@vite(...)` in a layout used by emails or unused API views | Throws `ViteManifestNotFoundException` (`500`) if `npm run build` wasn't run. | Use inline styles for email Blade views; run `npm run build` only when serving compiled web assets. |
| Returning `view(...)` from an `api/*` endpoint on error | Breaks JSON API clients expecting `application/json`. | Keep `routes/api.php` strictly JSON; use Blade only inside Mailables, notifications, or explicit HTML doc routes. |
| Leaving `public/hot` committed or deployed | Production servers try to load JS/CSS from `localhost:5173`. | Ensure `public/hot` is in `.gitignore` and never copied into production images. |

---

## 7. Best Practices & Security

- **Always prefer `{{ ... }}`** over `{!! ... !!}`—treat every database string as untrusted in HTML contexts.
- **Keep Blade templates declarative:** Never run Eloquent queries inside `.blade.php` files (`@php $courses = Course::all(); @endphp`); pass prepared data from the Mailable/Controller.
- **Clean views during CI/deployment:** Run `php artisan view:clear` locally if testing compiled view behavior, and `php artisan view:cache` in production container builds.

---

## 8. Exercises

1. **XSS Proof:** Render a Blade template containing `{{ '<img src=x onerror=alert(1)>' }}` via `php artisan tinker` and inspect the generated PHP file in `storage/framework/views/`.
2. **Vite Manifest Exploration:** Inspect `vite.config.js` and `package.json` in a Laravel project; explain what `manifest.json` maps and why `public/hot` must never exist in production.

---

## 9. Assessment Questions & Answers

**Q1. Why does Blade compile templates into `storage/framework/views/` instead of parsing `.blade.php` strings on every request?**  
> **Answer:** Compiling `.blade.php` once into plain PHP allows PHP-FPM and OPcache to execute native PHP opcodes directly on subsequent requests with near-zero templating overhead.

**Q2. What is the security difference between `{{ $title }}` and `{!! $title !!}`?**  
> **Answer:** `{{ $title }}` escapes HTML entities via `e()` (`htmlspecialchars()`), neutralizing XSS payloads. `{!! $title !!}` outputs raw unescaped strings and must never be used on untrusted user input.

**Q3. Why does `"Vite manifest not found at public/build/manifest.json"` happen, and how does Vite work in production vs. dev?**  
> **Answer:** In development (`npm run dev`), Vite writes `public/hot` so `@vite` points to the HMR dev server. In production, `public/hot` does not exist, so `@vite` reads `public/build/manifest.json` created by `npm run build`. If neither exists, Laravel throws `ViteManifestNotFoundException`.

**Q4. In a backend-only REST API course, where do Blade templates still legitimately appear?**  
> **Answer:** Inside transactional email templates (`Mailable` / `Notification` Markdown views), PDF receipt generation, and server-side developer tools/dashboards.

---

## Official References

- [Laravel 13.x Documentation — Blade Templates](https://laravel.com/docs/13.x/blade)
- [Laravel 13.x Documentation — Asset Bundling (Vite)](https://laravel.com/docs/13.x/vite)

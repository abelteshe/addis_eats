# Chapter 3.13 — Laravel Package Development (Standalone Composer Package)

> **Module:** `03-advanced` | **Prerequisites:** [01-beginner/02-request-lifecycle-and-service-providers.md](../01-beginner/02-request-lifecycle-and-service-providers.md), [03-advanced/07-contracts-helpers-and-strings.md](./07-contracts-helpers-and-strings.md)  
> **Laravel Topics Covered:** Package Development  
> **Application Context:** Independent standalone Composer package (`campus/api-envelope`)—demonstrated outside the Campus app architecture

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Structure an independent **Laravel Composer Package** with PSR-4 autoloading and **auto-discovery** (`extra.laravel.providers`).
2. Author a `PackageServiceProvider` that merges config (`mergeConfigFrom`), publishes assets (`publishes`), and registers Artisan commands/routes conditionally.
3. Develop and test packages locally via Composer `"type": "path"` repositories and **`orchestra/testbench`** without needing a full host Laravel project inside the package repo.

---

## 1. What It Is & Why Packages Exist

When multiple Laravel microservices share identical conventions (e.g., standardized JSON error envelopes, correlation-ID middleware, or custom audit drivers), copy-pasting files across repos creates maintenance drift. A **Composer Package** encapsulates reusable PHP + Laravel infrastructure with semantic versioning, automated tests, and zero-config Laravel auto-discovery.

---

## 2. Standalone Example: `acme/http-trace-header` Package

### 2.1 Package Directory Layout (Outside `campus-api`)

```text
packages/http-trace-header/
├── composer.json
├── config/
│   └── trace-header.php
├── src/
│   ├── Http/Middleware/AttachTraceHeader.php
│   └── TraceHeaderServiceProvider.php
└── tests/
    └── TraceHeaderTest.php
```

**`composer.json`:**
```json
{
    "name": "acme/http-trace-header",
    "description": "Lightweight X-Trace-Id middleware package for Laravel APIs.",
    "type": "library",
    "license": "MIT",
    "require": {
        "php": "^8.5",
        "illuminate/contracts": "^13.0",
        "illuminate/http": "^13.0",
        "illuminate/support": "^13.0"
    },
    "require-dev": {
        "orchestra/testbench": "^11.0",
        "pestphp/pest": "^5.0"
    },
    "autoload": {
        "psr-4": {
            "Acme\\TraceHeader\\": "src/"
        }
    },
    "extra": {
        "laravel": {
            "providers": [
                "Acme\\TraceHeader\\TraceHeaderServiceProvider"
            ]
        }
    }
}
```

**`config/trace-header.php`:**
```php
<?php

return [
    'header' => env('TRACE_HEADER_NAME', 'X-Trace-Id'),
];
```

**`src/TraceHeaderServiceProvider.php`:**
```php
<?php

declare(strict_types=1);

namespace Acme\TraceHeader;

use Illuminate\Support\ServiceProvider;

final class TraceHeaderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/trace-header.php', 'trace-header');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/trace-header.php' => config_path('trace-header.php'),
            ], 'trace-header-config');
        }
    }
}
```

### 2.2 Local Path Testing & Orchestra Testbench

- In a host Laravel app's `composer.json`, test locally via symlink before publishing to Packagist:
  ```json
  "repositories": [{ "type": "path", "url": "../packages/http-trace-header" }]
  ```
  Then `composer require acme/http-trace-header:@dev`.
- Inside the package itself, **`orchestra/testbench`** boots a minimal in-memory Laravel container (`TestCase extends Orchestra\Testbench\TestCase`) so Pest tests run standalone via `vendor/bin/pest`!

---

## 3. Common Mistakes & Assessment Q&A

- **Mistake 1:** Requiring `"laravel/framework"` inside a package's `composer.json` instead of granular `"illuminate/support"` + `"illuminate/contracts"`.
- **Mistake 2:** Calling `$this->publishes(...)` without checking `$this->app->runningInConsole()`, or forgetting `mergeConfigFrom()` in `register()` (causing null config keys if the host user never publishes the config file!).

**Q1. Why must a package ServiceProvider call `$this->mergeConfigFrom(...)` inside `register()` even when `$this->publishes(...)` is configured in `boot()`?**  
> **Answer:** Publishing config is optional for package users. `mergeConfigFrom()` ensures every default key from the package's config file is available immediately, overriding only the keys a user explicitly publishes and customizes.

**Q2. How does Laravel automatically discover and boot a third-party package without editing `bootstrap/providers.php`?**  
> **Answer:** `composer` post-autoload-dump runs `php artisan package:discover`, scanning every dependency's `composer.json` for `extra.laravel.providers` and caching them in `bootstrap/cache/packages.php`.

---

## 4. Exercises

1. **Standalone Package Setup:** Create `packages/http-trace-header` with `TraceHeaderServiceProvider`, install `orchestra/testbench`, and run `vendor/bin/pest` directly inside the package directory.
2. **Local Path Linking:** Link the package into a host Laravel app via a Composer `path` repository and run `php artisan vendor:publish --tag=trace-header-config`.

---

## Official References

- [Laravel 13.x Documentation — Package Development](https://laravel.com/docs/13.x/packages)

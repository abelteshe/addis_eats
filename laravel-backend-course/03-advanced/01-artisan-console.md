# Chapter 3.1 — Artisan Console & CLI Engineering

> **Module:** `03-advanced` | **Prerequisites:** Modules 0–2  
> **Laravel Topics Covered:** Artisan Console  
> **Application Context:** Standalone CLI tools & Campus operational reporting commands

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain how Laravel boots the **Console Kernel** (`Illuminate\Foundation\Console\Kernel` via Symfony Console) differently from HTTP requests.
2. Author robust Artisan commands with typed signatures (required/optional arguments, value/boolean/array options), Laravel Prompts, and deterministic exit codes (`Command::SUCCESS`, `Command::FAILURE`, `Command::INVALID`).
3. Keep CLI commands memory-safe (`chunkById`, `lazyById`) and signal-safe (`Isolatable` / `SignalableCommandInterface`).
4. Test custom Artisan commands cleanly with Pest (`$this->artisan(...)->expectsOutput(...)->assertExitCode(0)`).

---

## 1. What It Is & Why It Exists

**Artisan** is Laravel's command-line interface built on top of `symfony/console`. Beyond built-in generators (`make:*`) and ops tools (`migrate`, `queue:work`), custom Artisan commands let backend engineers run administrative scripts, backfills, audits, scheduled maintenance, and cron jobs inside the exact same Service Container, Eloquent models, and config as HTTP controllers—**without exposing dangerous operational endpoints over the public web**.

### 1.1 How It Works Internally

When you run `php artisan <command>`:
1. The `artisan` binary boots `bootstrap/app.php` -> `Application::handleCommand(new ArgvInput())`—skipping HTTP middleware and sessions entirely.
2. Laravel auto-discovers commands in `app/Console/Commands/` (plus closure commands in `routes/console.php`).
3. The Service Container resolves your command class and runs `handle()` with constructor/method dependency injection.
4. **Key Operational Difference vs. PHP-FPM:** CLI PHP runs with **no HTTP request timeout** (`max_execution_time = 0` by default) and often processes thousands of rows—making memory leaks (`DB::disableQueryLog()`, `chunkById()`) critical to manage!

---

## 2. Standalone Example: Custom Signature, Prompts, Table & Isolation

```bash
php artisan make:command AuditCampusHealthCommand
```

**`app/Console/Commands/AuditCampusHealthCommand.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Course;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class AuditCampusHealthCommand extends Command implements Isolatable
{
    protected $signature = 'campus:audit-health
                            {--department= : Filter by department code}
                            {--json : Output machine-readable JSON}';

    protected $description = 'Verify PostgreSQL connectivity and report active course seat utilization.';

    public function handle(): int
    {
        try {
            DB::select('SELECT 1');
        } catch (Throwable $e) {
            $this->components->error("PostgreSQL unreachable: {$e->getMessage()}");

            return self::FAILURE;
        }

        $deptCode = $this->option('department');

        $rows = Course::query()
            ->whereNull('archived_at')
            ->when(
                is_string($deptCode) && $deptCode !== '',
                fn ($q) => $q->whereHas('department', fn ($d) => $d->where('code', strtoupper($deptCode)))
            )
            ->withCount('students')
            ->orderBy('code')
            ->get(['id', 'code', 'title', 'capacity'])
            ->map(fn (Course $c): array => [
                'code'     => $c->code,
                'title'    => $c->title,
                'enrolled' => $c->students_count,
                'capacity' => $c->capacity,
            ]);

        if ($this->option('json')) {
            $this->line($rows->toJson(JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->table(['Code', 'Title', 'Enrolled', 'Capacity'], $rows->all());
        $this->components->info("Audited {$rows->count()} active courses.");

        return self::SUCCESS;
    }
}
```

> **Why `implements Isolatable` Matters:** If an operator or cron triggers `campus:audit-health` while a previous instance is still running, `Isolatable` acquires an atomic cache lock automatically so two instances never collide (`--isolated` flag).

Run and test:
```bash
php artisan campus:audit-health --department=CS
php artisan campus:audit-health --json
```

---

## 3. Connections, Mistakes & Best Practices

- **Connections:** Powers `Task Scheduling` (Chapter 3.4), `Queues` (`queue:work`, Chapter 3.3), and `Package Development` (Chapter 3.13 registers package commands via `$this->commands([...])`).
- **Common Mistakes:**
  - Loading 100,000 rows with `Student::all()` in a command (OOM crash)—use `chunkById(500)` or `lazyById()`.
  - Forgetting `DB::disableQueryLog()` in long-running loops (query log accumulates every SQL string in RAM).
  - Returning `0` implicitly on failure instead of `self::FAILURE` (`1`), causing CI/cron alerting to report false success!
- **Best Practices:** Use `$this->components->info()`/`error()` for clean CLI output, support `--dry-run` on destructive data-fix commands, and test commands via Pest (`$this->artisan('campus:audit-health --json')->assertSuccessful()`).

---

## 4. Exercises & Assessment Q&A

**Exercise:** Write a command `campus:archive-empty-courses {--dry-run}` that finds active courses with `0` enrolled students, prints them in `$this->table(...)`, and archives them only when `--dry-run` is omitted.

**Q1. Why do long-running Artisan commands leak memory if you run `Course::with(...)->get()` inside an infinite loop or over 200,000 rows?**  
> **Answer:** CLI scripts run without PHP-FPM's per-request teardown. Calling `get()` hydrates every model in RAM simultaneously (and query logging / event listeners accumulate references). Use `chunkById()` / `lazyById()` and `DB::disableQueryLog()`.

**Q2. What does implementing `Isolatable` on a `Command` accomplish?**  
> **Answer:** It uses Laravel's atomic cache lock so only one instance of that Artisan command can execute at a time across servers/processes.

---

## Official References

- [Laravel 13.x Documentation — Artisan Console](https://laravel.com/docs/13.x/artisan)

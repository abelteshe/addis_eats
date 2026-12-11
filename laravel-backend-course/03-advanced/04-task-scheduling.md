# Chapter 3.4 — Task Scheduling

> **Module:** `03-advanced` | **Prerequisites:** [03-advanced/01-artisan-console.md](./01-artisan-console.md), [03-advanced/03-queues-and-background-jobs.md](./03-queues-and-background-jobs.md)  
> **Laravel Topics Covered:** Task Scheduling  
> **Application Context:** Automated Campus token pruning, stale cache warmups & end-of-term archiving

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Replace fragile multi-line server crontabs with Laravel's version-controlled scheduler in `routes/console.php`.
2. Configure overlap prevention (`withoutOverlapping()`), multi-server Redis locks (`onOneServer()`), and non-blocking execution (`runInBackground()`).
3. Inspect, simulate, and test scheduled tasks using `schedule:list` and `schedule:test`.

---

## 1. What It Is & How It Works Internally

Instead of editing `/etc/crontab` manually on servers whenever a new periodic job is added, you configure **one single OS cron entry** on the server:

```cron
* * * * * cd /var/www/campus-api && php artisan schedule:run >> /dev/null 2>&1
```

Every minute, `schedule:run` boots the Console Kernel, evaluates all schedules defined in **`routes/console.php`** (in Laravel 11–13; previously `app/Console/Kernel.php::schedule()`), checks which cron expressions match the current UTC minute, and executes due commands/jobs.

---

## 2. Production-Safe Scheduling (`routes/console.php`)

```php
<?php

declare(strict_types=1);

use App\Jobs\PurgeExpiredExportsJob;
use Illuminate\Support\Facades\Schedule;

// 1. Prune expired Sanctum personal access tokens daily at 02:00 UTC
Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('02:00')
    ->timezone('UTC')
    ->onOneServer()
    ->withoutOverlapping(expiresAt: 30);

// 2. Dispatch a queued background job every Sunday
Schedule::job(new PurgeExpiredExportsJob())
    ->weeklyOn(0, '03:00')
    ->onOneServer();

// 3. Long-running command: runInBackground() prevents blocking subsequent tasks in the same minute!
Schedule::command('campus:audit-health --json')
    ->hourly()
    ->runInBackground()
    ->withoutOverlapping();
```

### Three Production Safeguards Explained

| Method | Problem It Solves | Requirement |
| :--- | :--- | :--- |
| **`withoutOverlapping()`** | Prevents minute `T+1` from starting another copy if minute `T`'s command takes >60s. | Cache lock (Redis/DB) |
| **`onOneServer()`** | When running 3 API/scheduler containers behind a load balancer, ensures the task runs **once**, not 3 times! | Centralized cache store (**Redis** / PostgreSQL) + named tasks for closures |
| **`runInBackground()`** | Runs commands asynchronously (`&`) so a 45-second task doesn't delay other tasks due in the same minute. | Only for `Schedule::command()` / `exec()` |

---

## 3. Verifying Locally

```bash
# List every registered scheduled task and its next due UTC timestamp
php artisan schedule:list

# Interactively pick and run a scheduled task immediately
php artisan schedule:test

# Local daemon alternative to cron during development
php artisan schedule:work
```

---

## 4. Common Mistakes & Assessment Q&A

- **Common Mistakes:**
  - Running `schedule:run` on 2 Kubernetes pods / EC2 instances without `onOneServer()` (every email/cleanup job runs twice!).
  - Using `onOneServer()` with `CACHE_STORE=file` across multiple containers (file locks aren't shared across machines—requires Redis/DB!).
  - Defining heavy `Schedule::call(fn () => ...)` closures instead of `Schedule::job()` or `Schedule::command()`.

**Q1. Why does `onOneServer()` fail silently if `CACHE_STORE=file` across two Docker containers?**  
> **Answer:** Each container has its own local filesystem, so atomic mutex locks are never shared. Both containers acquire the lock and run the task concurrently. Always use a shared store like Redis or PostgreSQL.

**Q2. What happens if a scheduled task takes 90 seconds to finish and `withoutOverlapping()` is omitted?**  
> **Answer:** At the next 1-minute cron tick, Laravel starts a second overlapping instance of the same command, causing race conditions and spiraling CPU/DB load.

---

## 5. Exercises

1. **Schedule Inspection:** Add a nightly `sanctum:prune-expired --hours=24` schedule in `routes/console.php`, run `php artisan schedule:list`, and execute it interactively with `php artisan schedule:test`.
2. **Overlap Lock Drill:** Configure `withoutOverlapping(expiresAt: 5)` on a command that sleeps 10 seconds and verify a second overlapping `schedule:run` skips cleanly.

---

## Official References

- [Laravel 13.x Documentation — Task Scheduling](https://laravel.com/docs/13.x/scheduling)

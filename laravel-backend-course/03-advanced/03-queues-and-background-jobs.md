# Chapter 3.3 — Queues & Background Jobs (Redis, Idempotency & Workers)

> **Module:** `03-advanced` | **Prerequisites:** [03-advanced/02-events-and-listeners.md](./02-events-and-listeners.md)  
> **Laravel Topics Covered:** Queues  
> **Campus Stage:** Feeds [Stage 9 — Advanced Laravel Features](../05-campus-project/stage-09-advanced-laravel-features.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain why **Queues** are PHP-FPM's primary concurrency and latency-isolation mechanism.
2. Trace how Laravel serializes jobs (`SerializesModels`), pushes payloads to **Redis** or PostgreSQL, and executes them in `queue:work` daemons.
3. Design **idempotent, retry-safe** jobs (`$tries`, `backoff()`, `ShouldBeUnique`, `ShouldBeUniqueUntilProcessing`, `WithoutOverlapping`, `afterCommit`).
4. Orchestrate multi-step workflows with `Bus::chain()` and `Bus::batch()`, handle `failed_jobs`, and test via `Queue::fake()`.

---

## 1. Why Queues Exist in PHP & How They Work Internally

### 1.1 The Problem They Solve

In PHP-FPM, one worker serves one HTTP request from start to finish. If `POST /api/v1/courses/15/announcements` synchronously sends 120 notification emails over SMTP (150ms each = 18 seconds), the Lecturer waits 18 seconds, Nginx hits gateway timeouts (`504`), and PHP workers saturate!

### 1.2 Internal Mechanics (`SerializesModels` & Worker Daemons)

1. **Dispatch:** `SendAnnouncementEmail::dispatch($announcement)->onQueue('notifications')` serializes the job object into JSON.
2. **`SerializesModels` Trait:** Instead of serializing an entire Eloquent model (which could be stale or huge), `SerializesModels` stores only `(ModelClass, PrimaryKey, Relations)`. When the worker pops the job, it re-queries PostgreSQL (`Model::findOrFail($id)`) to hydrate fresh state! *(If the row was deleted before the worker ran, `public bool $deleteWhenMissingModels = true;` drops the job cleanly instead of failing.)*
3. **Worker Loop (`php artisan queue:work redis --queue=high,notifications,default`):** Unlike HTTP PHP-FPM, a queue worker is a **long-running CLI process**. **Crucial consequences:**
   - Memory leaks accumulate unless bounded (`--max-jobs=1000`, `--max-time=3600`, `--memory=256`).
   - Workers keep old PHP code in RAM after deployment until restarted via **`php artisan queue:restart`**!

```mermaid
flowchart LR
    HTTP["HTTP Request: POST /announcements"] -->|1ms Push| Redis["Redis Queue (notifications)"]
    HTTP -->|201 Created Immediately| Client
    Redis -->|Pop Job| Worker["Supervised queue:work Daemon"]
    Worker -->|Re-hydrate via SerializesModels| PG["PostgreSQL"]
    Worker -->|Send Email / Broadcast| Ext["SMTP / Reverb"]
    Worker -->|On Max Retries| Failed["failed_jobs Table"]
```

---

## 2. Correctness Under Retries, Uniqueness & Middleware

**Golden Rule:** *"Writing a job that works once is easy; senior engineers write jobs that survive running twice."*

If a worker crashes *after* sending an email or calling a payment API but *before* acknowledging completion, Laravel retries the job! Guard jobs with:
- **`$tries` + `backoff(): array`:** Exponential backoff (`[10, 60, 300]`) avoids hammering struggling external servers.
- **`ShouldBeUnique`:** Acquires an atomic Redis lock so duplicate dispatches (e.g., rapid double-clicks) do not enqueue redundant jobs.
- **Job Middleware (`WithoutOverlapping`):** Serializes execution per resource ID (`(new WithoutOverlapping("course:{$this->course->id}"))->releaseAfter(30)`).
- **`afterCommit`:** Set `'after_commit' => true` globally in `config/queue.php` so dispatched jobs never race ahead of open PostgreSQL transactions!

---

## 3. Standalone Example: Idempotent Job, Chain & Batch

```bash
php artisan make:job ProcessCourseRosterExport
```

**`app/Jobs/ProcessCourseRosterExport.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Course;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessCourseRosterExport implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 4;
    public int $uniqueFor = 300; // Seconds lock remains active
    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly Course $course) {}

    public function uniqueId(): string
    {
        return "export-course-{$this->course->id}";
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 30, 120];
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("course-export:{$this->course->id}"))->dontRelease(),
        ];
    }

    public function handle(): void
    {
        Log::info('roster.export.completed', ['course_id' => $this->course->id]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('roster.export.failed', [
            'course_id' => $this->course->id,
            'error'     => $exception?->getMessage(),
        ]);
    }
}
```

**Chains & Batches:**
- `Bus::chain([new GenerateCsv($course), new EmailRegistrar($course)])->dispatch();` — runs sequentially; aborts on failure.
- `Bus::batch($jobs)->then(fn () => ...)->catch(fn () => ...)->dispatch();` — runs in parallel across workers and fires `then()` when all succeed (requires `job_batches` table).

---

## 4. Connections, Mistakes & Best Practices

- **Connections:** Powers `Mail` & `Notifications` (`ShouldQueue`, Chapter 3.9), `Broadcasting` (Chapter 3.10), `Redis` (Chapter 4.7), and `Supervisor`/`Docker` workers (Chapters 4.8–4.9).
- **Common Mistakes:**
  - Leaving `QUEUE_CONNECTION=sync` in `.env` during local/staging testing (jobs run inline—hiding serialization and `afterCommit` bugs!). Use `database` or `redis` locally.
  - Passing non-serializable closures or open file handles into a Job constructor.
  - Forgetting `php artisan queue:restart` after deploying new code.
  - Using `dispatchSync()` where async is expected, or neglecting idempotency on retryable jobs.

---

## 5. Exercises & Assessment Q&A

**Exercise:** Switch `.env` to `QUEUE_CONNECTION=database` (or `redis`), dispatch `ProcessCourseRosterExport`, inspect the pending row before running `php artisan queue:work --once`, and write a Pest test asserting `Queue::fake()` -> `Queue::assertPushedOn(...)`.

**Q1. Why must you run `php artisan queue:restart` on every deployment?**  
> **Answer:** `queue:work` is a persistent CLI daemon that keeps loaded PHP classes in RAM. Without `queue:restart`, workers keep executing stale code from before the deploy.

**Q2. What happens if `after_commit` is `false` and you dispatch a job inside `DB::transaction()`?**  
> **Answer:** A fast worker may reserve and run the job *before* PostgreSQL commits the transaction, triggering `ModelNotFoundException` or reading stale state.

**Q3. What does `SerializesModels` store in Redis instead of the full Eloquent model attributes?**  
> **Answer:** It stores a `ModelIdentifier` containing the class name, primary key ID, and loaded relation names, re-querying fresh data from the database when the worker wakes up.

---

## Official References

- [Laravel 13.x Documentation — Queues](https://laravel.com/docs/13.x/queues)

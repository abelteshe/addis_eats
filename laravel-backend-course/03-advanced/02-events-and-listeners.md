# Chapter 3.2 — Events, Listeners, and Decoupled Architecture

> **Module:** `03-advanced` | **Prerequisites:** [03-advanced/01-artisan-console.md](./01-artisan-console.md)  
> **Laravel Topics Covered:** Events  
> **Campus Stage:** Feeds [Stage 9 — Advanced Laravel Features](../05-campus-project/stage-09-advanced-laravel-features.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Decouple primary domain transactions from side effects (emails, audit logs, real-time broadcasts) using **Events & Listeners**.
2. Explain how Laravel auto-discovers typed listeners and executes **`ShouldQueue` + `ShouldDispatchAfterCommit`**.
3. Contrast explicit **Domain Events** (`StudentRegisteredForCourse`) against **Model Observers** (`CourseObserver`) and avoid silent transaction/testing pitfalls.
4. Test event dispatching cleanly without executing side effects via `Event::fake()`.

---

## 1. What It Is & Why It Exists

An **Event** is an immutable fact declaring *"this domain action just happened"* (e.g., `CourseAnnouncementPublished`). **Listeners** react independently to that fact (sending emails, pushing WebSocket broadcasts, writing audit trails).

Without Events, `EnrollmentController::store()` or `RegisterStudentAction` becomes tightly coupled to Mail, Notifications, Broadcasting, and Analytics—every new side effect forces edits to core enrollment logic and breaks tests.

### 1.1 How It Works Internally

1. **Dispatch:** `StudentEnrolledInCourse::dispatch($course, $student)` sends the event instance to `Illuminate\Events\Dispatcher`.
2. **Listener Discovery:** Laravel scans `app/Listeners/` (cached in production via `php artisan event:cache`) for `handle(StudentEnrolledInCourse $event)` type hints.
3. **Sync vs. Queued (`ShouldQueue`) + `ShouldDispatchAfterCommit`:**
   - Synchronous listeners run inline inside the same request.
   - Implementing `ShouldQueue` pushes the listener onto Redis/DB queues so the HTTP response returns immediately.
   - **Critical Transaction Trap:** If an event is dispatched *inside* `DB::transaction()` and a queued listener starts on a worker *before* PostgreSQL commits, the worker queries `ModelNotFoundException`! Implementing **`ShouldDispatchAfterCommit`** (or `after_commit => true` in `config/queue.php`) delays pushing the queued listener until the DB transaction commits.

```mermaid
flowchart LR
    Tx["DB::transaction: attach student"] -->|Commit| Ev["Event: StudentEnrolledInCourse"]
    Ev -->|ShouldDispatchAfterCommit| L1["Listener 1: SendEnrollmentNotification (Queued)"]
    Ev -->|Sync| L2["Listener 2: LogAuditEntry"]
```

---

## 2. Standalone Example: Domain Event & Queued Listener

```bash
php artisan make:event CourseAnnouncementPublished
php artisan make:listener NotifyEnrolledStudents --event=CourseAnnouncementPublished
```

**`app/Events/CourseAnnouncementPublished.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\CourseAnnouncement;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class CourseAnnouncementPublished
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly CourseAnnouncement $announcement,
    ) {}
}
```

**`app/Listeners/NotifyEnrolledStudents.php`:**
```php
<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\CourseAnnouncementPublished;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

final class NotifyEnrolledStudents implements ShouldQueue, ShouldHandleEventsAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    public function handle(CourseAnnouncementPublished $event): void
    {
        // Fan out notifications to enrolled students safely off the HTTP request
    }
}
```

---

## 3. Domain Events vs. Model Observers

- **Prefer explicit Domain Events** (`StudentEnrolledInCourse::dispatch(...)`) for business milestones because they carry rich intent and are explicitly visible at the call site.
- **Use Model Observers (`CourseObserver`) sparingly** only for purely persistence-level invariants (e.g., invalidating a cache key whenever `Course` is updated/deleted)—remember that bulk `Course::where(...)->update([...])` **does not fire** Eloquent `updated` model events!

---

## 4. Connections, Mistakes & Assessment Q&A

- **Connections:** Feeds `Queues` (Chapter 3.3), `Notifications` (Chapter 3.9), `Broadcasting` (`ShouldBroadcast`, Chapter 3.10), and `Transactions` (`afterCommit`, Chapter 4.4).
- **Common Mistakes:** Dispatching queued listeners inside `DB::transaction()` without `ShouldHandleEventsAfterCommit` (race condition); throwing exceptions inside non-critical listeners that crash the user's primary `201` request; assuming `Course::where(...)->update()` triggers Observers.
- **Testing:** `Event::fake([CourseAnnouncementPublished::class]);` -> assert `Event::assertDispatched(...)` without breaking model boot events!

**Q1. Why does `Event::fake()` (with no arguments) sometimes break Eloquent model `creating`/`booted` events in tests?**  
> **Answer:** Calling `Event::fake()` globally intercepts *all* Laravel events—including Eloquent's internal `eloquent.creating` / `eloquent.saved` hooks. Always pass the specific event array (`Event::fake([CourseAnnouncementPublished::class])`) or `Event::fakeFor(fn () => ...)`!

**Q2. What race condition does `ShouldHandleEventsAfterCommit` prevent?**  
> **Answer:** When an event fires inside an open `DB::transaction()`, a fast queue worker can pick up the queued listener *before* PostgreSQL executes `COMMIT`, causing `ModelNotFoundException` or stale reads. `ShouldHandleEventsAfterCommit` waits until the transaction commits before dispatching.

---

## 5. Exercises

1. **After-Commit Race Proof:** Dispatch a queued listener inside `DB::transaction()` that sleeps `0ms` before throwing `new \RuntimeException('boom')` at the end of the transaction—compare `ShouldHandleEventsAfterCommit` vs. without it to prove rolled-back transactions never fire queued listeners.
2. **Scoped Faking:** Write a Pest test creating a `Course` via factory while calling `Event::fake([CourseAnnouncementPublished::class])` and assert the event was dispatched once.

---

## Official References

- [Laravel 13.x Documentation — Events](https://laravel.com/docs/13.x/events)

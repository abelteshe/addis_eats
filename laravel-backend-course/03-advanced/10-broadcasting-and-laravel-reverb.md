# Chapter 3.10 — Real-Time Broadcasting & Laravel Reverb

> **Module:** `03-advanced` | **Prerequisites:** [03-advanced/09-mail-and-notifications.md](./09-mail-and-notifications.md)  
> **Laravel Topics Covered:** Broadcasting, Laravel Reverb  
> **Campus Stage:** Feeds [Stage 9 — Advanced Laravel Features](../05-campus-project/stage-09-advanced-laravel-features.md) (Live Course Announcements)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Compare **Short Polling**, **Long Polling**, **Server-Sent Events (SSE)**, and **WebSockets**—and know when WebSockets are overkill.
2. Explain **Laravel Reverb** architecture (persistent PHP/ReactPHP WebSocket server + Redis Pub/Sub for horizontal scaling).
3. Author **`ShouldBroadcast`** events with explicit `broadcastWith()` payloads (preventing accidental model leaks over WebSockets!).
4. Secure **`PrivateChannel`** and **`PresenceChannel`** subscriptions in `routes/channels.php` for Sanctum-authenticated Campus users.

---

## 1. Transport Comparison & Laravel Reverb Internals

| Transport | Direction | Cost | Best Use |
| :--- | :--- | :--- | :--- |
| **Polling** | Client asks every $N$ sec | Repeated HTTP headers & idle DB queries | Simple status checks changing infrequently |
| **SSE** | Server -> Client (HTTP stream) | Low, unidirectional text | Live log tails, AI token streaming |
| **WebSockets (`Reverb`)** | Full-duplex bidirectional | Held TCP connections + dedicated server process | Live course announcements, collaborative presence |

### How Laravel Reverb Works

1. Install: `php artisan install:broadcasting` (installs `laravel/reverb`, creates `config/reverb.php`, `routes/channels.php`).
2. Start server: `php artisan reverb:start --debug` (listens on port `8080` by default; Nginx proxies `/app/*` WebSocket upgrades `101 Switching Protocols` in production).
3. **Horizontal Scaling:** With `REVERB_SCALING_ENABLED=true`, multiple Reverb instances coordinate via **Redis Pub/Sub**, so a queue worker pushing an event reaches clients connected to *any* Reverb node.

---

## 2. Applying It to Campus Course Announcements

**Event (`app/Events/CourseAnnouncementBroadcasted.php`):**
```php
<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\CourseAnnouncement;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class CourseAnnouncementBroadcasted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly CourseAnnouncement $announcement) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("courses.{$this->announcement->course_id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'announcement.published';
    }

    /**
     * Explicitly shape wire payload—NEVER rely on default public property serialization!
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id'         => $this->announcement->id,
            'course_id'  => $this->announcement->course_id,
            'title'      => $this->announcement->title,
            'body'       => $this->announcement->body,
            'created_at' => $this->announcement->created_at?->toIso8601String(),
        ];
    }
}
```

### Channel Authorization (`routes/channels.php`)

Only students enrolled in `{courseId}` or lecturers assigned to `{courseId}` may subscribe to `private-courses.{courseId}`:

```php
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('courses.{courseId}', function (User $user, int $courseId): bool {
    if ($user->student !== null) {
        return $user->student->courses()->where('courses.id', $courseId)->exists();
    }

    if ($user->lecturer !== null) {
        return $user->lecturer->courses()->where('courses.id', $courseId)->exists();
    }

    return false;
});
```

---

## 3. Common Mistakes & Assessment Q&A

- **Mistake 1:** Omitting `broadcastWith()` on `ShouldBroadcast`—Laravel serializes **all** public properties and loaded relations, leaking sensitive `User` emails/fields onto the WebSocket!
- **Mistake 2:** Treating WebSockets as the *only* delivery path—mobile clients that are offline miss broadcasts! Always pair real-time broadcasts with durable `database` notifications (`CourseAnnouncement` table).
- **Mistake 3:** Using a `Channel` (public) instead of `PrivateChannel` for course announcements—anyone could listen without enrolling.

**Q1. Why must you always define `broadcastWith()` on `ShouldBroadcast` events?**  
> **Answer:** Without `broadcastWith()`, Laravel serializes every public property and its loaded Eloquent relationships verbatim onto the WebSocket frame, risking accidental exposure of private user data.

**Q2. What happens if a student's phone is in airplane mode when `CourseAnnouncementBroadcasted` fires?**  
> **Answer:** WebSockets do not buffer missed frames for disconnected clients. Storing the announcement durably in `course_announcements` / `notifications` ensures the student still reads it when they fetch `GET /api/v1/courses/{id}/announcements` later.

---

## 4. Exercises

1. **Reverb Live Stream:** Run `php artisan reverb:start --debug`, trigger `CourseAnnouncementBroadcasted`, and observe the WebSocket frame delivery in the Reverb debug output.
2. **Channel Authorization Check:** Call `POST /broadcasting/auth` as an unenrolled student for `private-courses.1` and verify Laravel denies access (`403 Forbidden`).

---

## Official References

- [Laravel 13.x Documentation — Broadcasting](https://laravel.com/docs/13.x/broadcasting)
- [Laravel 13.x Documentation — Laravel Reverb](https://laravel.com/docs/13.x/reverb)

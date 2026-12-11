# Chapter 3.9 — Mail & Multi-Channel Notifications

> **Module:** `03-advanced` | **Prerequisites:** [03-advanced/03-queues-and-background-jobs.md](./03-queues-and-background-jobs.md), [01-beginner/07-views-and-asset-bundling.md](../01-beginner/07-views-and-asset-bundling.md)  
> **Laravel Topics Covered:** Mail, Notifications  
> **Campus Stage:** Feeds [Stage 9 — Advanced Laravel Features](../05-campus-project/stage-09-advanced-laravel-features.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Configure Laravel's mail stack per environment (`log` / `Mailpit` locally, `array` in tests, `ses`/`resend`/`postmark` with `failover` in production).
2. Author **Markdown Mailables** (`Envelope`, `Content`, `Attachment`) and queue them cleanly.
3. Architect event-driven **Notifications** spanning `mail`, `database` (in-app inbox), and `broadcast` channels—including `ShouldQueue` + `afterCommit()`.
4. Test email & notification delivery cleanly with `Mail::fake()` and `Notification::fake()`.

---

## 1. Mailable vs. Notification

| Construct | Purpose | Best Use Case |
| :--- | :--- | :--- |
| **`Mailable`** (`app/Mail/`) | Rich, custom email document (attachments, custom headers, complex layout) | Formal registration confirmation PDF slip |
| **`Notification`** (`app/Notifications/`) | Short, multi-channel alert routed via `via($notifiable)` | Course announcement sent to `database` + `mail` + `broadcast` |

---

## 2. Mail Stack & Markdown Mailables

Never send real emails from local dev machines! Run **Mailpit** (`MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`) or `MAIL_MAILER=log`. In production, configure `failover` across two providers in `config/mail.php` so an SMTP outage automatically fails over to a backup mailer.

```bash
php artisan make:mail CourseEnrollmentConfirmation --markdown=mail.courses.enrolled
```

```php
// app/Mail/CourseEnrollmentConfirmation.php
final class CourseEnrollmentConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Student $student,
        public readonly Course $course,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Enrollment Confirmed: {$this->course->code}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.courses.enrolled');
    }
}
```

---

## 3. Multi-Channel Notifications (`database` + `mail` + `broadcast`)

```bash
php artisan make:notifications-table && php artisan migrate
php artisan make:notification CourseAnnouncementNotification
```

```php
final class CourseAnnouncementNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly CourseAnnouncement $announcement)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail', 'broadcast'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("[{$this->announcement->course->code}] {$this->announcement->title}")
            ->line($this->announcement->body);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'announcement_id' => $this->announcement->id,
            'course_id'       => $this->announcement->course_id,
            'course_code'     => $this->announcement->course->code,
            'title'           => $this->announcement->title,
        ];
    }
}
```

---

## 4. Testing, Mistakes & Assessment Q&A

- **Testing:** `Notification::fake();` -> `Notification::assertSentTo($students, CourseAnnouncementNotification::class);`
- **Common Mistakes:** Sending mail synchronously inside an HTTP request (adds 500–2000ms latency and turns SMTP blips into `500` errors); forgetting `afterCommit()`; sending notifications to 500 users without chunking `Notification::send($students, ...)`.

**Q1. Why should every `Mailable` and `Notification` implement `ShouldQueue` + `afterCommit()`?**  
> **Answer:** Network calls to SMTP/API mailers are slow and failure-prone. Queueing keeps API responses fast and retryable on transient outages, while `afterCommit()` guarantees workers don't run before the PostgreSQL transaction commits.

---

## 5. Exercises

1. **Mailpit / Log Preview:** Configure `MAIL_MAILER=log`, dispatch `CourseEnrollmentConfirmation`, and inspect the rendered Markdown MIME email inside `storage/logs/laravel.log`.
2. **Multi-Channel Notification Test:** Write a Pest test using `Notification::fake()` asserting `CourseAnnouncementNotification` is queued for all enrolled students and not sent to unenrolled students.

---

## Official References

- [Laravel 13.x Documentation — Mail](https://laravel.com/docs/13.x/mail)
- [Laravel 13.x Documentation — Notifications](https://laravel.com/docs/13.x/notifications)

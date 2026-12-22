# Simple Email Notification in Laravel 12/13

This guide demonstrates how to send a simple email notification using
Laravel's built-in **Notification** system.

We will use a student registration example: after a student registers,
Laravel sends a confirmation email.

## 1. Configure email (SMTP)

Open your `.env` file and configure your email provider. The following
example uses Gmail SMTP:

``` env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your-email@gmail.com
MAIL_PASSWORD=your-16-character-app-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=your-email@gmail.com
MAIL_FROM_NAME="${APP_NAME}"
```

**Important:** For Gmail, use a Google App Password (when available),
not your normal Gmail password. Keep credentials out of source control
and never commit your `.env` file.

After changing mail configuration, clear the cached configuration:

``` bash
php artisan config:clear
```

## 2. Create a notification

Run:

``` bash
php artisan make:notification StudentRegistered
```

Laravel creates:

`app/Notifications/StudentRegistered.php`

## 3. Write the notification

Open `app/Notifications/StudentRegistered.php`:

``` php
<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class StudentRegistered extends Notification
{
    use Queueable;

    public function __construct(
        public string $studentName
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Student Registration Successful')
            ->greeting('Hello ' . $this->studentName . '!')
            ->line('Your student registration was successful.')
            ->line('Welcome to our institution.')
            ->salutation('Thank you!');
    }
}
```

### What do these methods do?

- `via()` tells Laravel which notification channel to use. Here, it
    uses email.
- `toMail()` builds the email message.
- `subject()` sets the email subject.
- `greeting()` adds the greeting.
- `line()` adds a line of message content.
- `salutation()` sets the closing text.

## 4. Send the notification

You can send an email to an address without creating a `Notifiable`
model by using `Notification::route()`.

For example, create or update a controller:

``` php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use App\Notifications\StudentRegistered;

class StudentController extends Controller
{
    public function store(Request $request)
    {
        // In a real application, validate the request and save the student first.
        $studentName = 'Abel Teshome';
        $email = 'student@gmail.com';

        Notification::route('mail', $email)
            ->notify(new StudentRegistered($studentName));

        return response()->json([
            'message' => 'Student registered and email sent successfully.',
        ]);
    }
}
```

**Important:** This is a minimal demonstration. In a real registration
flow, validate the submitted data, create the student record, and then
send the notification using the saved student's name and email address.

## 5. Test the notification

Start the Laravel development server:

``` bash
php artisan serve
```

Call the route connected to `StudentController@store`. If SMTP is
configured correctly, check the recipient's inbox and spam folder.

For local development, you can also use a mail testing service such as
Mailpit, or Laravel's `log` mailer to inspect messages without
delivering them to a real inbox.

Example `.env` setting for logging email instead of sending it:

``` env
MAIL_MAILER=log
```

Then clear the configuration cache:

``` bash
php artisan config:clear
```

The generated email content will be written to the Laravel log, usually
`storage/logs/laravel.log`.

## 6. Test with Laravel's notification fake

Laravel can test that a notification was dispatched without sending a
real email.

Example Pest test:

``` php
<?php

use App\Notifications\StudentRegistered;
use Illuminate\Support\Facades\Notification;

it('sends a student registration notification', function () {
    Notification::fake();

    Notification::route('mail', 'student@gmail.com')
        ->notify(new StudentRegistered('Abel'));

    Notification::assertSentOnDemand(StudentRegistered::class);
});
```

Run the test:

``` bash
php artisan test
```

## 7. Understand the workflow

1. A student submits the registration form.
2. The controller validates and saves the student.
3. The controller dispatches the `StudentRegistered` notification.
4. Laravel builds the email using `toMail()`.
5. Laravel sends the email through the configured SMTP mail server.
6. The student receives the email.

## 8. Notification vs. direct mail

  -----------------------------------------------------------------------
  Feature                 `Mail`                  `Notification`
  ----------------------- ----------------------- -----------------------
  Main purpose            Send email messages     Deliver notifications
                                                  through supported
                                                  channels

  Email content           Commonly uses mailables Can use `toMail()`

  Multiple channels       Email-focused           Can support mail,
                                                  database, and other
                                                  channels

Best starting point     Custom email workflows  Application events and
                                                  user notifications
  -----------------------------------------------------------------------

For this lesson, use `Notification` because it introduces Laravel's
notification system. A notification can later be extended to other
channels.

## 9. Optional: Send to a user model

If your `User` model uses Laravel's `Notifiable` trait (the default
Laravel user model does), you can notify the user directly:

``` php
use App\Models\User;
use App\Notifications\StudentRegistered;

$user = User::findOrFail(1);

$user->notify(
    new StudentRegistered($user->name)
);
```

Laravel uses the model's `email` attribute as the mail recipient by
default.

## 10. Optional: Queue the notification

For a production application, you may want to send email in the
background so the HTTP request does not wait for the mail server. To
queue a notification, implement `ShouldQueue`:

``` php
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class StudentRegistered extends Notification implements ShouldQueue
{
    // Keep the rest of the notification implementation here.
}
```

Configure a queue connection and run a queue worker:

``` bash
php artisan queue:work
```

Queued notifications require a working queue backend and worker. For the
first exercise, keep the notification synchronous as shown in the main
example.

------------------------------------------------------------------------

## Practice exercise

Create a `CourseEnrolled` notification that sends an email when a
student enrolls in a course.

The email should include:

- Student name
- Course title
- A confirmation message
- A suitable subject line

**Challenge:** Send the notification only after the enrollment record
has been successfully saved.

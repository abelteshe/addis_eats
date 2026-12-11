# Chapter 3.6 — Concurrency, Context, and Processes

> **Module:** `03-advanced` | **Prerequisites:** [03-advanced/05-cache-and-advanced-collections.md](./05-cache-and-advanced-collections.md)  
> **Laravel Topics Covered:** Concurrency, Context, Processes  
> **Application Context:** Isolated `Concurrency` & `Process` demonstrations + Campus `Context` request/job correlation

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Execute independent I/O-bound closures concurrently via **`Concurrency::run()`** and post-response via **`Concurrency::defer()`**, understanding `process`, `fork`, and `sync` drivers.
2. Propagate request correlation metadata automatically across logs and queued jobs using **`Context::add()`** and **`Context::addHidden()`**.
3. Run external OS binaries safely via **`Process`** using argument arrays (preventing shell injection), timeouts, pools, and **`Process::fake()`** in tests.

---

## 1. Concurrency (`Concurrency::run` & `Concurrency::defer`)

### 1.1 What It Is & How It Works Internally

Because standard PHP runs synchronously line-by-line, running 3 slow independent tasks (e.g., querying two external microservices + crunching a report taking 400ms each) sequentially takes 1,200ms. Laravel's `Concurrency` facade spawns concurrent worker tasks using:
- **`process` driver (default):** Serializes closures (`opis/closure`) and invokes `php artisan concurrency:invoke` child processes via Symfony Process, collecting JSON results concurrently.
- **`fork` driver (Linux/macOS with `pcntl` + `spatie/fork`):** Forks child processes directly without re-booting Laravel (fastest in CLI; **unsafe inside PHP-FPM/web**!).
- **`sync` driver:** Runs sequentially (useful for testing/debugging).

### 1.2 Isolated Standalone Example (Parallel Calculation & Deferred Work)

```php
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\Log;

// Isolated example: execute three independent computations concurrently
[$primeCount, $hashDigest, $checksum] = Concurrency::run([
    fn (): int => count(array_filter(range(2, 5000), fn (int $n): bool => gmp_prob_prime($n) > 0)),
    fn (): string => hash('sha256', str_repeat('campus-audit-', 500)),
    fn (): int => array_sum(range(1, 10000)),
], timeout: 10);

// Defer non-critical work until AFTER the HTTP response has been sent to the client
Concurrency::defer([
    fn () => Log::info('deferred.metric.recorded', ['primes' => $primeCount]),
]);
```

> **Important Limitation:** Closures sent to `Concurrency::run()` must serialize cleanly—never capture open PDO connections, file handles, or unserializable objects inside the `use (...)` scope. Pass plain scalar IDs and resolve dependencies inside the closure!

---

## 2. Context (`Illuminate\Support\Facades\Context`)

### 2.1 What It Is & Why It Exists

**`Context`** is a request/execution-scoped metadata store built specifically for **observability and cross-boundary propagation**. Unlike `Log::withContext()`, `Context` automatically:
1. Attaches public context (`Context::add(...)`) to **every Monolog log entry** emitted during the request.
2. **Dehydrates and re-hydrates** automatically across **queued jobs**! If an HTTP request sets `Context::add('request_id', $id)` and dispatches `SendAnnouncementEmail`, the queue worker running 10 seconds later automatically inherits `'request_id'` in its logs!
3. Keeps sensitive internal metadata out of logs via **`Context::addHidden()`** (`Context::getHidden('internal_trace')`).

### 2.2 Applying `Context` to the Campus System

In `RequestId` middleware (upgrading Chapter 1.4):

```php
Context::add([
    'request_id' => $id,
    'path'       => $request->path(),
]);

// After authentication (e.g., inside a controller or auth listener):
Context::add('actor_id', $request->user()?->id);
```

Now every `Log::info()` in controllers, services, **and** downstream queued `ShouldQueue` jobs automatically carries `request_id` and `actor_id`!

---

## 3. Processes (`Illuminate\Support\Facades\Process`)

### 3.1 Safe External Binary Execution (Command Injection Defense)

When a backend must invoke an OS binary (`pdftotext`, `pg_dump`, `ffmpeg`, `git`), PHP's raw `shell_exec("pdftotext {$userFilename}")` is catastrophic: a filename like `syllabus.pdf; rm -rf /` executes arbitrary shell commands (**OS Command Injection**).

**`Process`** wraps Symfony Process and passes **an array of arguments** (`Process::command(['git', 'rev-parse', '--short', 'HEAD'])`) directly to `execve()` without invoking `/bin/sh`—neutralizing shell metacharacters (`;`, `|`, `&&`, `$()`) completely!

### 3.2 Isolated Standalone Example (External Command + Timeout + Fake)

```php
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

// Isolated example: check system disk / PHP version safely with timeout & argument array
$result = Process::timeout(5)
    ->path(base_path())
    ->run(['php', '-v']);

if ($result->failed()) {
    throw new \RuntimeException('Command failed: ' . $result->errorOutput());
}

$phpBanner = trim($result->output());

// Pipeline example: run two processes chained or concurrently via pool
$poolResults = Process::pool(function ($pool): void {
    $pool->as('php')->command(['php', '-v'])->timeout(5);
    $pool->as('composer')->command(['composer', '--version'])->timeout(5);
})->start()->wait();

// In Pest tests: prevent real OS binary execution!
Process::fake([
    'php -v' => Process::result(output: 'PHP 8.5.12'),
]);
Process::preventStrayProcesses();
```

---

## 4. Common Mistakes & Assessment Q&A

- **Mistake 1:** Passing a string command with interpolated user variables (`Process::run("ls {$dir}")`) instead of an argument array (`Process::run(['ls', $dir])`)—array syntax bypasses the shell and prevents injection.
- **Mistake 2:** Capturing `$request` or `$pdo` inside `Concurrency::run()` closures (fails closure serialization).
- **Mistake 3:** Putting secrets (Bearer tokens, passwords) in `Context::add()` instead of `Context::addHidden()`—`Context::add()` writes directly into every Monolog log file!

**Q1. What is the security difference between `Process::run("git log {$branch}")` and `Process::run(['git', 'log', $branch])`?**  
> **Answer:** Passing a single string invokes a shell (`/bin/sh -c`), allowing `;` or `$(...)` inside `$branch` to execute arbitrary OS commands. Passing an array passes arguments directly to the binary (`execve`), eliminating shell command injection.

**Q2. What happens to `Context::add('request_id', ...)` when an HTTP controller dispatches a `ShouldQueue` job to Redis?**  
> **Answer:** Laravel automatically serializes the active `Context` payload into the job metadata and restores it inside the queue worker process before `handle()` executes, preserving trace correlation across async boundaries.

---

## 5. Exercises

1. **Isolated Concurrency Timing:** Compare sequential vs. `Concurrency::run()` across three `usleep(300_000)` closures and measure total wall-clock elapsed time.
2. **Cross-Job Context:** Add `Context::add('request_id', 'req-123')` before dispatching a `ShouldQueue` job and confirm the worker's `Log::info()` output automatically includes `'request_id' => 'req-123'`.
3. **Process Fake Test:** Write a Pest unit test using `Process::fake()` and `Process::preventStrayProcesses()` verifying error handling when an external CLI exits with code `1`.

---

## Official References

- [Laravel 13.x Documentation — Concurrency](https://laravel.com/docs/13.x/concurrency)
- [Laravel 13.x Documentation — Context](https://laravel.com/docs/13.x/context)
- [Laravel 13.x Documentation — Processes](https://laravel.com/docs/13.x/processes)

# Chapter 3.11 — HTTP Client & External API Integration

> **Module:** `03-advanced` | **Prerequisites:** Modules 1–2  
> **Laravel Topics Covered:** HTTP Client  
> **Application Context:** Standalone integration with a **Mock External National Academic Registry API**

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Consume external REST APIs cleanly using Laravel's Guzzle-backed **`Http` Facade** (`withToken`, `baseUrl`, `acceptJson`, `throw`).
2. Protect PHP-FPM workers from hanging on slow external APIs using explicit **`connectTimeout()`**, **`timeout()`**, and **`retry()`** with jitter.
3. Execute parallel external requests cleanly using **`Http::pool()`** and encapsulate integrations behind interfaces + `Http::macro()`.
4. Test external integrations deterministically with zero network calls using **`Http::fake()`** and **`Http::preventStrayRequests()`**.

---

## 1. Why Defensive HTTP Integration Matters

An external HTTP dependency differs from PostgreSQL in three dangerous ways:
1. **Latency is unbounded:** Without a timeout, a hung remote server stalls your PHP-FPM worker for 30–60s (`max_execution_time`), cascading into total worker exhaustion!
2. **Failures are frequent:** Rate limits (`429`), transient `502`/`503` blips, and schema drift happen regularly.
3. **Never call slow external APIs inside user-facing DB transactions:** Move non-blocking syncs onto queues, and always keep `timeout()` + `connectTimeout()` short (e.g., 3s connect / 5s total).

---

## 2. Standalone Example: Mock National Academic Registry Client

Register a clean `Http::macro('academicRegistry', ...)` inside `AppServiceProvider::boot()` reading credentials from `config('services.registry')` (never `env()` directly!):

```php
// app/Providers/AppServiceProvider.php -> boot()
Http::macro('academicRegistry', function (): PendingRequest {
    return Http::baseUrl((string) config('services.registry.url'))
        ->withToken((string) config('services.registry.token'))
        ->acceptJson()
        ->connectTimeout(3)
        ->timeout(8)
        ->retry(
            times: 3,
            sleepMilliseconds: 200,
            when: fn (\Throwable $e, PendingRequest $req): bool =>
                $e instanceof ConnectionException ||
                ($e instanceof RequestException && $e->response->status() >= 500),
            throw: false,
        );
});
```

**Calling & Parallelizing with `Http::pool()`:**
```php
$response = Http::academicRegistry()->get('/v1/institutions/verify', [
    'code' => 'CS301',
]);

if ($response->failed()) {
    Log::warning('registry.verify.failed', ['status' => $response->status()]);
}

// Parallel requests (runs concurrently via Guzzle async promises!)
$responses = Http::pool(fn (Pool $pool): array => [
    $pool->as('accreditation')->timeout(5)->get('https://mock-registry.test/v1/accreditation/CS'),
    $pool->as('calendar')->timeout(5)->get('https://mock-registry.test/v1/calendar/2026'),
]);
```

### Testing With `Http::fake()` & `preventStrayRequests()`

```php
// tests/Feature/RegistryClientTest.php
Http::preventStrayRequests();

Http::fake([
    'mock-registry.test/v1/institutions/verify*' => Http::response([
        'accredited' => true,
        'code'       => 'CS301',
    ], 200),
]);

$res = Http::get('https://mock-registry.test/v1/institutions/verify', ['code' => 'CS301']);
expect($res->json('accredited'))->toBeTrue();
Http::assertSentCount(1);
```

---

## 3. Common Mistakes & Assessment Q&A

- **Mistake 1:** Calling `Http::get(...)` with no `timeout()` (defaults can hang workers up to 30+ seconds).
- **Mistake 2:** Retrying `400`/`422` validation errors—only retry `ConnectionException` or `5xx`/`429`!
- **Mistake 3:** Forgetting `Http::preventStrayRequests()` in `Pest.php` / tests—allowing tests to hit real internet endpoints slowly or unpredictably.

**Q1. Why should `retry()` inspect `$e->response->status() >= 500` instead of retrying every `4xx` failure?**  
> **Answer:** `400`, `401`, `403`, `404`, and `422` are deterministic client errors—retrying them 3 times wastes latency and burns rate limits without changing the outcome. Only transient network failures and `5xx`/`429` errors benefit from retries.

**Q2. What does `Http::preventStrayRequests()` protect against in automated test suites?**  
> **Answer:** It throws an exception immediately if any code attempts a real outbound HTTP request not explicitly stubbed in `Http::fake()`, preventing slow, flaky tests and accidental hits against live third-party APIs.

---

## 4. Exercises

1. **Retry Sequence Test:** Using `Http::fakeSequence()`, simulate two `503` failures followed by `200 OK` and verify `Http::academicRegistry()->get(...)` succeeds on attempt 3.
2. **Timeout Guard:** Point a test `Http::timeout(1)` call at a slow mock sequence and verify it aborts cleanly instead of hanging.

---

## Official References

- [Laravel 13.x Documentation — HTTP Client](https://laravel.com/docs/13.x/http-client)

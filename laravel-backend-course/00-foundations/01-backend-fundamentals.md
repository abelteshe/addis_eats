# Chapter 0.1 — Backend Fundamentals: Network Transport, HTTP Semantics, JSON, and API Contracts

> **Module:** `00-foundations` | **Prerequisites:** Basic programming logic and command-line familiarity  
> **Target Stack:** PHP 8.5+ · Laravel 13.x · PostgreSQL 16+ · Postman / Insomnia / cURL

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain what a backend server is at the operating-system process, socket, and worker-pool level.
2. Trace an HTTPS request internally from DNS resolution, TCP/TLS handshakes, and reverse proxy forwarding (`Nginx` -> `PHP-FPM`) to Symfony `HttpFoundation` / Laravel `Request` construction.
3. Dissect the exact wire anatomy of HTTP/1.1 requests and responses, including headers, content negotiation, and bodies.
4. Select semantically accurate HTTP methods (safe vs. idempotent) and status codes (`2xx`, `3xx`, `4xx`, `5xx`), avoiding common API contract defects.
5. Design and verify a language-agnostic REST JSON contract for the **Campus Course Management System** using **cURL**, **Postman**, and **Insomnia**.

---

## 1. What Is a Backend Server?

### 1.1 Definition & Problem It Solves

A **backend server** is a long-running operating-system process that binds to a network interface and TCP port, accepts concurrent incoming client connections, executes application and database logic in a trusted environment, and returns structured responses.

It solves three fundamental problems that client-side code (browsers, mobile apps, desktop tools) cannot solve safely on its own:

1. **Centralized Source of Truth:** Multiple clients read and mutate shared state (PostgreSQL) without conflicting local copies.
2. **Trust Boundary & Security Enforcement:** Passwords, authorization rules, database credentials, and rate limits cannot live in client code, because users control everything running on their own devices.
3. **Protocol Translation & Orchestration:** Clients speak HTTP/JSON over the public internet; the backend coordinates SQL transactions, Redis caches, background queues, and external APIs behind a stable contract.

### 1.2 How It Works Internally: Sockets, Reverse Proxies, and PHP-FPM

Unlike Node.js or Go—where one persistent application process holds an internal event loop and keeps objects in memory across requests—traditional Laravel runs under a **shared-nothing, process-per-request** architecture (with optional long-running workers like Laravel Octane or Laravel Reverb covered in Expert/Advanced modules):

1. **OS Socket Binding:** A process calls `bind()` and `listen()` on an IP address and TCP port (for example, `0.0.0.0:443` for Nginx, `127.0.0.1:8000` for `php artisan serve`, or `127.0.0.1:5432` for PostgreSQL). The OS kernel forbids two processes from binding the exact same `(IP, port, protocol)` tuple simultaneously—hence `Address already in use`.
2. **TCP & TLS Handshake:** Before a single byte of HTTP travels, the client and server perform a TCP 3-way handshake (`SYN` -> `SYN-ACK` -> `ACK`), followed by a TLS 1.3 handshake to verify the server's X.509 certificate and negotiate symmetric encryption keys.
3. **Reverse Proxy & FastCGI (`Nginx` -> `PHP-FPM`):** In production, **Nginx** terminates TLS, serves static files directly, enforces upload body limits, and forwards dynamic requests over a Unix domain socket (`/run/php/php8.5-fpm.sock`) using the **FastCGI** binary protocol to a pool of pre-forked **PHP-FPM** worker processes.
4. **Request Parsing & Teardown:** The PHP-FPM worker executes `public/index.php`, populates PHP superglobals (`$_SERVER`, `$_GET`, `$_POST`) and `php://input` (which Laravel wraps via Symfony `HttpFoundation`), runs your application, writes the HTTP response back to Nginx, and **destroys all request memory** before picking up the next job.

```mermaid
sequenceDiagram
    autonumber
    participant Client as Client (cURL / Postman / Mobile)
    participant DNS as DNS Resolver
    participant Proxy as Nginx (:443 TLS Termination)
    participant FPM as PHP-FPM Worker Pool
    participant DB as PostgreSQL (:5432)

    Client->>DNS: Query A/AAAA record for api.campus.edu
    DNS-->>Client: 203.0.113.10
    Client->>Proxy: TCP 3-Way + TLS 1.3 Handshake
    Client->>Proxy: HTTP Request (POST /api/v1/student/registrations)
    Proxy->>FPM: FastCGI Request over Unix Socket
    FPM->>DB: SQL Query / Transaction
    DB-->>FPM: Result Set
    FPM-->>Proxy: Status + Headers + JSON Body (memory freed)
    Proxy-->>Client: Encrypted HTTP/2 or HTTP/1.1 Response
```

### 1.3 Real-World Analogy

Think of the **Campus Registration Office**:

- **Host (`api.campus.edu`)** is the campus building address resolved from the university directory (**DNS**).
- **Port (`443`, `5432`, `6379`)** is the specific numbered service window inside that building (`443` = public HTTPS entrance, `5432` = PostgreSQL records vault, `6379` = Redis fast-lookup desk).
- **Nginx** is the front-desk security officer: verifies encrypted envelopes (TLS), rejects oversized packages (`413 Payload Too Large`), and routes valid requests to an available clerk (**PHP-FPM worker**).
- **Statelessness** means the clerk retains zero memory between visits. If a student submits two requests 200 milliseconds apart, they must attach their identification badge (`Authorization: Bearer ...`) to every single request.

---

## 2. URL Anatomy, DNS, and Hosts

Every URL encodes routing instructions for multiple network and application layers:

```text
https://api.campus.edu:443/api/v1/departments/4/courses?archived=false&page=2
\___/   \____________/\__/\___________________________/ \_____________________/
Scheme       Host     Port            Path                   Query String
```

| Part | Layer That Reads It | Responsibility |
| :--- | :--- | :--- |
| **Scheme** (`http` / `https`) | Client & Transport | Determines plain TCP vs. TLS-encrypted connection. |
| **Host** (`api.campus.edu`) | DNS & `Host` header | Resolves to a server IP; lets one proxy host multiple virtual domains. |
| **Port** (`:8000`, `:443`) | OS TCP/IP stack | Identifies the listening process (`80`/`443` are implicit defaults). |
| **Path** (`/api/v1/departments/4/courses`) | Laravel Router | Identifies the **resource** and **version** (`/v1/`). |
| **Query String** (`?archived=false&page=2`) | Controller / Query Builder | Refines **how** a collection is filtered, sorted, or paginated. |

> **Design Rule (Path vs. Query String):**  
> If omitting a value makes the URI meaningless or targets a different entity (`departments/4`), it belongs in the **path**. If omitting it simply returns a broader or default view of the same collection (`?archived=false&page=2`), it belongs in the **query string**.

---

## 3. Anatomy of an HTTP Request & Response

### 3.1 The Four Parts of an HTTP Request

HTTP/1.1 is structured plain text over TCP (HTTP/2 uses binary framing with identical semantics):

```http
POST /api/v1/courses HTTP/1.1
Host: api.campus.edu
Accept: application/json
Content-Type: application/json
Authorization: Bearer 1|9xK2mQpL8vR4tW...
Idempotency-Key: 550e8400-e29b-41d4-a716-446655440000

{
  "department_id": 4,
  "code": "CS301",
  "title": "Database Systems",
  "credits": 3,
  "capacity": 40
}
```

1. **Request Line:** `METHOD /path?query HTTP/version`
2. **Headers:** Case-insensitive key–value metadata (`Content-Type` describes the *incoming* body; `Accept` negotiates the *desired* response format).
3. **Blank Line (`\r\n`):** Separates headers from the message body.
4. **Body:** Optional byte stream (JSON, `multipart/form-data`, etc.) used by `POST`, `PUT`, and `PATCH`.

> **Critical Rule:** Never rely on a body inside a `GET` request. RFC 9110 gives `GET` bodies no defined semantics—proxies, CDNs, and HTTP clients routinely strip or reject them.

### 3.2 HTTP Methods: Safety and Idempotency

| Method | Semantics | Body? | Safe? | Idempotent? | Campus API Example |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `GET` | Retrieve representation | No | Yes | Yes | `GET /api/v1/courses?department_id=4` |
| `POST` | Create subordinate resource / trigger action | Yes | No | **No** | `POST /api/v1/students` |
| `PUT` | Full replacement at target URI | Yes | No | Yes | `PUT /api/v1/departments/4` |
| `PATCH` | Partial modification | Yes | No | Depends* | `PATCH /api/v1/courses/12/teaching-info` |
| `DELETE` | Remove or archive resource | Optional (avoid) | No | Yes | `DELETE /api/v1/courses/12` |
| `OPTIONS` | Inspect CORS / allowed methods | No | Yes | Yes | Browser preflight request |

*\*Note on `PATCH`: Setting a field to an explicit value (`{"credits": 4}`) is idempotent; relative increments (`{"increment_capacity": 5}`) are not.*

- **Safe** means read-only: no observable state mutation on the server.
- **Idempotent** means executing the identical request 1 time or $N$ times results in the same server state. Because mobile networks drop connections after a server finishes processing but before the client receives the response, clients retry `GET`, `PUT`, and `DELETE` automatically. Retrying `POST` without unique database constraints or an `Idempotency-Key` creates duplicate enrollments or duplicate records.

### 3.3 The Three Parts of an HTTP Response & Status Code Boundaries

```http
HTTP/1.1 201 Created
Content-Type: application/json
Location: /api/v1/courses/15
X-Request-Id: req_01JDX9K2M8P4
Cache-Control: no-store

{
  "data": {
    "id": 15,
    "department_id": 4,
    "code": "CS301",
    "title": "Database Systems",
    "credits": 3,
    "capacity": 40
  }
}
```

| Family | Meaning | Actionable Responsibility |
| :---: | :--- | :--- |
| `1xx` | Informational / protocol upgrade (`101 Switching Protocols` for WebSockets) | Transport layer |
| `2xx` | Success (`200 OK`, `201 Created`, `204 No Content`) | Client proceeds |
| `3xx` | Redirection / cache validation (`301`, `302`, `304 Not Modified`) | Client follows/uses cache |
| `4xx` | Client error (`400`, `401`, `403`, `404`, `409`, `422`, `429`) | **Caller** sent bad auth, syntax, permissions, or state |
| `5xx` | Server error (`500`, `502 Bad Gateway`, `503 Service Unavailable`) | **Backend team** must investigate logs & fix failure |

**Essential Status Codes for REST APIs:**
- `200 OK` — Read succeeded or update returned representation.
- `201 Created` — `POST` created a new resource; include a `Location` header when a single resource URI exists.
- `204 No Content` — Action succeeded with intentionally empty body (common for `DELETE` or token revocation).
- `400 Bad Request` — Malformed JSON syntax or invalid HTTP structure before domain validation runs.
- `401 Unauthorized` — Unauthenticated: missing, malformed, revoked, or expired credentials.
- `403 Forbidden` — Authenticated, but caller's role or resource ownership policy forbids the operation.
- `404 Not Found` — Route or resource does not exist (or intentionally hidden for security).
- `409 Conflict` — Syntactically valid and well-typed request that violates current domain state (e.g., duplicate student enrollment or full course capacity).
- `422 Unprocessable Content` — Semantic field validation failed (`credits: -2`, missing `title`).
- `429 Too Many Requests` — Rate limiter exceeded (pair with `Retry-After` header).
- `500 Internal Server Error` — Unhandled server exception; never leak stack traces or SQL errors in production.

---

## 4. Standalone Example (Zero Framework)

To demystify how a framework receives HTTP, build a minimal, strict PHP 8.5 HTTP endpoint using only PHP's built-in development server (`php -S`) and inspect raw requests/responses.

### 4.1 File Structure & Commands

```text
standalone-http/
└── public/
    └── index.php
```

Create `standalone-http/public/index.php`:

```php
<?php

declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$accept = $_SERVER['HTTP_ACCEPT'] ?? '*/*';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!str_contains($accept, 'application/json') && !str_contains($accept, '*/*')) {
    http_response_code(406);
    echo json_encode(['error' => 'Only application/json responses are supported.'], JSON_THROW_ON_ERROR);
    exit;
}

if ($method === 'GET' && $path === '/api/v1/health') {
    http_response_code(200);
    echo json_encode([
        'status' => 'ok',
        'php'    => PHP_VERSION,
        'time'   => gmdate('c'),
    ], JSON_THROW_ON_ERROR);
    exit;
}

if ($method === 'POST' && $path === '/api/v1/echo') {
    $raw = file_get_contents('php://input');

    try {
        $payload = json_decode($raw ?: '{}', associative: true, flags: JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        http_response_code(400);
        echo json_encode(['error' => 'Malformed JSON request body.'], JSON_THROW_ON_ERROR);
        exit;
    }

    if (!isset($payload['code']) || !is_string($payload['code']) || trim($payload['code']) === '') {
        http_response_code(422);
        echo json_encode([
            'message' => 'Validation failed.',
            'errors'  => ['code' => ['The code field is required and must be a non-empty string.']],
        ], JSON_THROW_ON_ERROR);
        exit;
    }

    http_response_code(201);
    header('Location: /api/v1/courses/preview');
    echo json_encode(['data' => $payload], JSON_THROW_ON_ERROR);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'Endpoint not found.'], JSON_THROW_ON_ERROR);
```

Run the server:

```bash
php -S 127.0.0.1:8085 -t standalone-http/public
```

### 4.2 Verifying with cURL, Postman, and Insomnia

**cURL — Health Check (`200 OK`):**
```bash
curl -i -H "Accept: application/json" http://127.0.0.1:8085/api/v1/health
```

Expected output:
```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8
X-Content-Type-Options: nosniff

{"status":"ok","php":"8.5.12","time":"2026-11-29T17:40:00+00:00"}
```

**cURL — Malformed JSON (`400 Bad Request`) vs. Validation Error (`422`):**
```bash
# 400: Broken JSON syntax
curl -i -X POST http://127.0.0.1:8085/api/v1/echo \
  -H "Content-Type: application/json" \
  -d '{"code": '

# 422: Valid JSON syntax, invalid field rule
curl -i -X POST http://127.0.0.1:8085/api/v1/echo \
  -H "Content-Type: application/json" \
  -d '{"code": ""}'
```

**Postman / Insomnia:**
- Create an environment variable `base_url = http://127.0.0.1:8085`.
- Set default request headers `Accept: application/json` and `Content-Type: application/json`.
- Test `POST {{base_url}}/api/v1/echo` with `{"code":"CS301"}` and verify status `201`, `Location` header, and JSON body.

---

## 5. Applying It to the Campus Course Management System

An API is a formal contract across all four Campus actors. Notice how every operation maps cleanly to plural nouns, HTTP verbs, and exact status codes:

| Actor | Requirement | Endpoint | Success | Failure Codes |
| :--- | :--- | :--- | :---: | :--- |
| **Registration Office** | Register student | `POST /api/v1/students` | `201` | `401`, `403`, `422` |
| **Registration Office** | Update student info | `PATCH /api/v1/students/{student}` | `200` | `401`, `403`, `404`, `422` |
| **Registration Office** | Assign student to department | `PATCH /api/v1/students/{student}/department` | `200` | `401`, `403`, `404`, `422` |
| **Department** | Create course | `POST /api/v1/courses` | `201` | `401`, `403`, `422` |
| **Department** | Archive/delete course | `DELETE /api/v1/courses/{course}` | `204` | `401`, `403`, `404` |
| **Department** | Assign lecturer to course | `POST /api/v1/courses/{course}/lecturers` | `201` | `401`, `403`, `404`, `409`, `422` |
| **Lecturer** | Update teaching info | `PATCH /api/v1/courses/{course}/teaching-info` | `200` | `401`, `403`, `404`, `422` |
| **Lecturer** | Publish announcement | `POST /api/v1/courses/{course}/announcements` | `201` | `401`, `403`, `404`, `422` |
| **Student** | Authenticate | `POST /api/v1/auth/login` | `200` | `401`, `422`, `429` |
| **Student** | View available courses | `GET /api/v1/courses` | `200` | `401` |
| **Student** | Register for course | `POST /api/v1/student/registrations` | `201` | `401`, `403`, `409`, `422` |

### Step-by-Step Execution Trace

When a Student sends `POST /api/v1/student/registrations` with `{"course_id": 15}`:
1. Client resolves DNS, establishes TLS, and sends HTTP request with `Authorization: Bearer ...`, `Accept: application/json`, and `Content-Type: application/json`.
2. Nginx validates max body size and passes the request over FastCGI to a PHP-FPM worker.
3. Laravel boots `public/index.php`, runs global/API middleware (forcing JSON, checking rate limits `429`, authenticating Sanctum token `401`).
4. Router matches `POST /api/v1/student/registrations`; authorization checks confirm the user has the `Student` role (`403` otherwise).
5. Form Request validates `course_id` (`422` if missing/non-integer); domain transaction locks course row, checks capacity and duplicate registration (`409` if full or already registered), inserts into `course_student`, and returns `201 Created` with JSON body.
6. PHP-FPM flushes response bytes to Nginx and frees all request-scoped memory.

---

## 6. Connections to Laravel Features

| HTTP Concept | Laravel Feature That Controls It |
| :--- | :--- |
| URL Paths & Verbs | `routes/api.php` & Route Model Binding (Chapter 1.3) |
| Headers (`Accept`, `Origin`, Rate Limits) | Middleware Pipeline & `RateLimiter` (Chapter 1.4) |
| Request Body Parsing & Validation (`422`) | `Illuminate\Http\Request` & `FormRequest` (Chapters 1.6 & 1.8) |
| JSON Response Formatting & Headers | `JsonResource` & `Response` helpers (Chapters 1.6 & 1.13) |
| `401` vs. `403` Boundary | Laravel Sanctum & Gates/Policies (Chapter 1.14) |
| `409` / `500` Mapping & Safe Diagnostics | Exception Renderer in `bootstrap/app.php` (Chapter 1.8) |

---

## 7. Common Mistakes & Corrections

| Mistake | Architectural Impact | Correction |
| :--- | :--- | :--- |
| Returning `200 OK` with `{"ok": false, "error": "..."}` | Breaks HTTP monitoring, automated test assertions, CDN/cache rules, and client error interceptors. | Match status code to reality (`404`, `409`, `422`). |
| Confusing `400`, `422`, and `409` | Clients cannot distinguish broken JSON syntax from field validation errors or business-state conflicts. | `400` = unparseable syntax; `422` = field validation; `409` = domain state conflict. |
| Mutating state via `GET` (`/courses/5/archive`) | Prefetchers, crawlers, or browser back-navigation silently mutate database state. | Keep `GET` strictly read-only; use `PATCH` or `DELETE`. |
| Missing `Accept: application/json` | Laravel defaults to HTML/redirect responses (`302` to `/login`) on auth or validation errors. | Require `Accept: application/json` in clients and enforce JSON via API middleware. |
| Leaving `APP_DEBUG=true` in production | `500` errors leak file paths, SQL queries, environment keys, and stack traces. | Always deploy with `APP_DEBUG=false` and log details server-side. |

---

## 8. Best Practices & Security

- **TLS Everywhere:** Bearer tokens and JSON credentials travel as plain text over raw HTTP; enforce HTTPS at the reverse proxy/load balancer in staging and production.
- **Treat Every Header as Untrusted Input:** Clients can forge `User-Agent`, `Origin`, or `X-Forwarded-For`; trust proxy headers only from configured trusted proxy IPs.
- **Consistent Error Envelope:** Standardize error responses (`message`, `code`, `errors`) so every client handles failures uniformly.
- **No Sensitive Data in URLs:** Query strings are recorded in Nginx access logs, browser histories, and proxy logs—never pass tokens, passwords, or national IDs in query parameters.

---

## 9. Exercises

1. **Raw Wire Inspection:** Run `standalone-http/public/index.php` and execute `curl -v` against `/api/v1/health`, `/api/v1/echo` (valid, `422`, and `400`), and `/missing` (`404`). Document the exact request and response headers observed.
2. **Idempotency Analysis:** For the Campus Course Management System, classify every endpoint in Section 5 as safe/unsafe and idempotent/non-idempotent. Explain how a PostgreSQL unique constraint on `(course_id, student_id)` protects against duplicate `POST /api/v1/student/registrations` retries.
3. **Lab Assignment:** Complete [Lab 01 — Tracing HTTP & Designing Campus Endpoints](../06-laboratory-exercises/lab-01-backend-fundamentals-http-trace.md).

---

## 10. Assessment Questions & Answers

**Q1. Trace what happens between Nginx and PHP-FPM when a client calls `POST /api/v1/courses`. Why does `Address already in use` happen locally?**  
> **Answer:** Nginx accepts the TCP/TLS connection, validates request size limits, and forwards the parsed request over a FastCGI socket to an idle PHP-FPM worker. The worker executes `public/index.php`, returns the HTTP response, and frees all memory. Locally, `Address already in use` occurs when another process is already bound to the same `(IP, port)` socket.

**Q2. Distinguish `400 Bad Request`, `422 Unprocessable Content`, and `409 Conflict` with Campus API examples.**  
> **Answer:** `400` = syntactically broken HTTP/JSON (e.g., unclosed brace `{ "code":`). `422` = valid JSON syntax that fails schema/field validation (e.g., `credits: -3`). `409` = valid syntax and valid field types that conflict with current database/domain state (e.g., enrolling in a full course or duplicate course code).

**Q3. Why must `GET` endpoints never mutate server state?**  
> **Answer:** HTTP defines `GET` as safe and idempotent. Browsers, proxies, load balancers, and link scanners prefetch and automatically retry `GET` requests—if `GET` modifies data, automated retries silently corrupt state.

**Q4. Explain the exact difference between `401 Unauthorized` and `403 Forbidden`.**  
> **Answer:** `401` means authentication failed or is missing (unknown caller). `403` means the caller is authenticated, but lacks authorization/ownership to perform the action (e.g., a Student trying to call `POST /api/v1/courses`).

**Q5. Why should sensitive tokens never be placed in query strings (`?token=...`)?**  
> **Answer:** Query strings are logged verbatim in web server access logs, load balancer logs, monitoring dashboards, and `Referer` headers, exposing credentials to anyone with log access.

---

## Official References

- [IETF RFC 9110 — HTTP Semantics](https://httpwg.org/specs/rfc9110.html)
- [MDN Web Docs — HTTP Overview & Status Codes](https://developer.mozilla.org/en-US/docs/Web/HTTP)
- [PHP Manual — Built-in Web Server & FastCGI Process Manager (FPM)](https://www.php.net/manual/en/install.fpm.php)
- [Laravel 13.x Documentation — Request Lifecycle](https://laravel.com/docs/13.x/lifecycle)

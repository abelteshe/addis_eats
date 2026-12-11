# Chapter 2.3 — Testing APIs with cURL, Insomnia, Postman, and Newman

> **Module:** `02-intermediate` | **Prerequisites:** [02-intermediate/02-api-documentation-with-openapi-and-scribe.md](./02-api-documentation-with-openapi-and-scribe.md)  
> **Tools:** `curl` · Insomnia · Postman · Newman CLI

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Contrast **Pest feature tests** (white-box code verification with fakes/DB rollback) against **Postman/Newman/cURL** (black-box real HTTP integration verification).
2. Execute and script complex authenticated API requests cleanly using **cURL**, **Insomnia**, and **Postman**.
3. Build repeatable Postman Collections with environment variables, **post-response token capture**, **chained request IDs**, and `pm.test` status/schema assertions.
4. Run exported collections headlessly in CI using **Newman CLI** (`newman run`).

---

## 1. Two Tools, Two Different Questions

| Dimension | Pest Feature Test | Postman / Insomnia / Newman |
| :--- | :--- | :--- |
| **Transport** | In-process Laravel HTTP Kernel (`$this->postJson(...)`) | **Real TCP/HTTP** through Nginx / PHP-FPM / `artisan serve` |
| **Can inspect internals?** | Yes (`Queue::fake()`, `assertDatabaseHas()`, `Mail::fake()`) | No—sees only status codes, headers, and JSON bodies |
| **Proves** | Business logic, authorization edge cases, DB state, jobs | Live routing, Nginx body limits, CORS, real TLS, client contract |
| **Use** | **Both**, never either alone! | |

---

## 2. cURL & Insomnia Workflows

### 2.1 Essential `curl` Flags for Backend Engineers

```bash
# Authenticate and capture token using jq (Linux/macOS/WSL) or inspect raw JSON
TOKEN=$(curl -s -X POST http://127.0.0.1:8000/api/v1/auth/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"dept@campus.edu","password":"Password#2026"}' | jq -r '.data.token')

# Use Bearer token + -i (headers) + -w (timing)
curl -i -w "\nHTTP %{http_code} in %{time_total}s\n" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer ${TOKEN}" \
  http://127.0.0.1:8000/api/v1/courses
```

### 2.2 Insomnia Environment & Chained Variables

In **Insomnia**:
- Define a Base Environment JSON (`{"base_url": "http://127.0.0.1:8000/api/v1", "dept_token": ""}`).
- Use **Response -> Body Attribute** template tags (`{% response 'body', 'req_login', 'b64::JC5kYXRhLnRva2Vu::46b' %}`) to inject the live login token automatically into subsequent requests' `Bearer Token` auth tab without manual copy-paste.

---

## 3. Production-Grade Postman Collections & Newman CLI

### 3.1 Folder Architecture & Secret Hygiene

Organize the Campus Postman collection (`postman/campus-api.postman_collection.json`) cleanly by actor and setup:

```text
Campus Course Management API/
├── 00 Setup & Auth (Login Registrar, Dept, Lecturer, Student)
├── 01 Registration Office (Students & Department Assignment)
├── 02 Department (Courses, Archiving, Lecturer Assignment)
├── 03 Lecturer (Assigned Courses, Rosters, Teaching Info, Announcements)
├── 04 Student (Profile, Available Courses, Enroll, Registered Courses)
└── 05 Negative & Security Matrix (401, 403 BOLA, 409 Full/Duplicate, 422)
```

> **Rule:** Never commit real passwords or tokens inside exported Postman environment files (`postman/local.postman_environment.json`). Keep `"value": ""` for secrets in Git and pass secrets via environment overrides or CI secrets.

### 3.2 Chaining Tokens, Dynamic IDs, and Repeatable Runs

A collection that passes once after `migrate:fresh` and fails on the second run due to `422 email already taken` is **not** a repeatable test suite. Generate unique suffixes in a pre-request script:

**Pre-request script (`00 Setup — Register Student`):**
```javascript
const stamp = Date.now();
pm.environment.set('run_student_email', `student.${stamp}@campus.edu`);
pm.environment.set('run_student_number', `STU-${stamp}`);
```

**Post-response (`Tests`) script (`Login` & `Create Course`):**
```javascript
// Capture Bearer token on login
pm.test('200 OK with Bearer token', () => {
    pm.response.to.have.status(200);
    const json = pm.response.json();
    pm.expect(json.data.token).to.be.a('string').and.not.empty;
    pm.environment.set('student_token', json.data.token);
});

// Capture created course ID for downstream requests
pm.test('201 Created with Location header', () => {
    pm.response.to.have.status(201);
    pm.response.to.have.header('Location');
    pm.environment.set('course_id', pm.response.json().data.id);
});
```

### 3.3 Running Headlessly with Newman CLI

```bash
npm install -g newman
php artisan migrate:fresh --seed
newman run postman/campus-api.postman_collection.json \
  -e postman/local.postman_environment.json \
  --bail
```

Run it **twice in a row** (`newman run ... && newman run ...`)—passing twice proves full repeatability!

---

## 4. Exercises & Assessment Q&A

**Exercise:** Build a 5-request Postman flow (Login Department -> Create Course -> Login Student -> Register Student for Course -> Register Again & Assert `409 Conflict`) and run it twice consecutively via `newman run`.

**Q1. Name two things a Pest feature test can assert that Newman/Postman cannot, and two things Postman proves that Pest does not.**  
> **Answer:** Pest can inspect database tables directly (`assertDatabaseHas`) and assert queued jobs/emails (`Queue::fake()`). Postman/Newman proves the real web server stack (`Nginx`/`PHP-FPM`/CORS/JSON headers) works end-to-end over real HTTP sockets.

**Q2. Why does a Postman collection often pass once and fail on the second consecutive run?**  
> **Answer:** Hardcoded emails, student numbers, or course codes collide with `UNIQUE` constraints on run #2 unless generated dynamically (`Date.now()`) or reset via `migrate:fresh --seed`.

---

## Official References

- [Postman Learning Center — Writing Scripts & Tests](https://learning.postman.com/docs/tests-and-scripts/write-scripts/intro-to-scripts/)
- [Newman CLI Documentation](https://learning.postman.com/docs/collections/using-newman-cli/command-line-integration-with-newman/)

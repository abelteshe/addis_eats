# Chapter 0.3 — PostgreSQL Internals & Relational Data Modeling

> **Module:** `00-foundations` | **Prerequisites:** [00-foundations/01-backend-fundamentals.md](./01-backend-fundamentals.md), [00-foundations/02-php85-fundamentals-and-oop.md](./02-php85-fundamentals-and-oop.md)  
> **Target Database:** PostgreSQL 16+

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain PostgreSQL's internal architecture—**MVCC**, **WAL**, connection-per-process model, and **B-Tree/GIN** indexing.
2. Design normalized schemas (**1NF**, **2NF**, **3NF**) and model **1:1**, **1:N**, and **M:N** relationships with proper foreign-key delete rules.
3. Leverage PostgreSQL-specific integrity features (`TIMESTAMPTZ`, `CHECK` constraints, **partial unique indexes**, `ILIKE`, `JSONB`) that prevent corrupt data even if application validation has a bug.
4. Explain **ACID** properties, transaction isolation levels, and row-level locks (`FOR UPDATE`) to prevent race conditions.
5. Author and verify the complete 7-table **Campus Course Management System** relational schema in PostgreSQL.

---

## 1. PostgreSQL & Why Relational Modeling Matters

### 1.1 What It Is and the Problem It Solves

**PostgreSQL** is an open-source, ACID-compliant object-relational database management system (ORDBMS). In a backend system, application code is ephemeral—multiple PHP-FPM workers and queue processes execute concurrently and restart frequently. The database is the **permanent, concurrent arbiter of truth**.

Relying solely on PHP validation rules (`FormRequest` or `if` checks) fails under concurrency: two students clicking "Register" at the exact same millisecond can both pass an application-level `"is seat available?"` or `"is student already enrolled?"` check. Relational constraints (`UNIQUE`, `FOREIGN KEY`, `CHECK`) and ACID transactions solve concurrency and referential integrity at the storage engine layer.

### 1.2 How PostgreSQL Works Internally

1. **Process-per-Connection & Connection Pooling:** A master `postmaster` process forks one OS backend process per client TCP connection. Because each connection consumes memory (~5–10 MB+) and fork overhead, high-traffic PHP-FPM deployments sit behind a pooler such as **PgBouncer** (`transaction` pooling mode) so 500 PHP workers can multiplex onto 30 PostgreSQL connections.
2. **MVCC (Multi-Version Concurrency Control):** PostgreSQL never overwrites a row in place during an `UPDATE`. Instead, it writes a new row tuple version tagged with transaction IDs (`xmin`/`xmax`). Every transaction sees a consistent snapshot of the database: **readers never block writers, and writers never block readers**. (`VACUUM` / autovacuum later reclaims dead tuple versions.)
3. **WAL (Write-Ahead Logging):** Before modifying data pages on disk, PostgreSQL appends every change sequentially to the **WAL** (`pg_wal`). If power fails mid-transaction, PostgreSQL replays committed WAL entries on restart—guaranteeing **Durability** without forcing random disk flushes on every commit.
4. **Query Planner & Indexes:** When a query arrives, PostgreSQL parses SQL, rewrites views, evaluates statistics (`pg_statistic`), and chooses between a **Sequential Scan** (reading the whole table) and an **Index Scan** (traversing a balanced **B-Tree** for `=`, `<`, `>`, `BETWEEN`, `ORDER BY`, or a **GIN** index for `JSONB` / full-text `tsvector`).

```mermaid
flowchart LR
    PHP["PHP-FPM Workers"] -->|TCP / PgBouncer| PM["PostgreSQL Postmaster"]
    PM --> BE["Backend Process (Query Planner)"]
    BE -->|1. Append Record| WAL["Write-Ahead Log (WAL)"]
    BE -->|2. Snapshot Read/Write| MVCC["Shared Buffers & MVCC Heap"]
    BE -->|3. Fast Lookup| IDX["B-Tree / Partial / GIN Indexes"]
    AV["Autovacuum Daemon"] -.->|Reclaim Dead Tuples| MVCC
```

### 1.3 Real-World Analogy

Think of PostgreSQL as the **University Registrar's Master Ledger**:
- **MVCC** means when the Registration Office updates a student's department, anyone currently printing the semester roster continues reading the clean snapshot from before the edit until the edit is officially signed (`COMMIT`).
- **WAL** is the carbon-copy receipt book written *before* filing ledger pages—if the lights go out, the registrar reconstructs every signed transaction from the receipt book.
- **Constraints (`FOREIGN KEY`, `UNIQUE`, `CHECK`)** are physical ledger rules: you cannot record a registration for a nonexistent course ID, enroll the same student twice in the same course, or enter `-3` credits.

---

## 2. Normalization & Relationship Patterns

### 2.1 Normal Forms (1NF -> 3NF)

| Normal Form | Rule | Violation Example | Relational Fix |
| :--- | :--- | :--- | :--- |
| **1NF** | Atomic values; no repeating groups/CSV lists | `courses.lecturer_ids = '2,5,9'` | Extract into `course_lecturer` pivot table. |
| **2NF** | In 1NF + every non-key attribute depends on the *whole* primary key | Storing `course_title` inside `course_student(course_id, student_id)` | Keep `title` on `courses`; reference via `course_id`. |
| **3NF** | In 2NF + no transitive dependencies between non-key columns | Storing `department_name` directly on `students` alongside `department_id` | Store `department_name` on `departments`; join via `department_id`. |

> **When to Denormalize Intentionally:** Only after measuring real read bottlenecks—for example, caching a read-heavy `enrolled_count` column or materialized view, updated transactionally or via Redis/events. Never denormalize out of convenience before 3NF.

### 2.2 Relationship Cardinalities

1. **One-to-One (`1:1`):** `users` <-> `students` (or `users` <-> `lecturers`). Implemented by placing a **`UNIQUE` foreign key** (`user_id BIGINT NOT NULL UNIQUE REFERENCES users(id)`) on the profile table (`students` / `lecturers`).
2. **One-to-Many (`1:N`):** `departments` -> `courses`. The foreign key (`department_id`) always lives on the **"many"** side (`courses`).
3. **Many-to-Many (`M:N`):** `courses` <-> `lecturers` and `courses` <-> `students`. Implemented with a **junction (pivot) table** (`course_lecturer`, `course_student`) containing two foreign keys and a **composite unique constraint** (`UNIQUE (course_id, student_id)`), plus pivot metadata (`is_primary`, `registered_at`).

### 2.3 Foreign Key `ON DELETE` Semantics

Choosing the wrong `ON DELETE` rule silently destroys audit history or breaks endpoints:

| Strategy | Behavior | When to Use in Campus System |
| :--- | :--- | :--- |
| `ON DELETE RESTRICT` | Blocks deletion if child rows exist (SQLSTATE `23503`) | Deleting a `department` that still has `courses` or `students`. |
| `ON DELETE CASCADE` | Automatically deletes child rows | Deleting a `course` clears its `course_lecturer` / `course_student` pivot rows (only if hard-deleted; prefer archiving via `archived_at`). |
| `ON DELETE SET NULL` | Keeps child row, sets FK to `NULL` | Removing a nullable `department_id` if a student is temporarily unassigned. |

---

## 3. PostgreSQL Nuances Every Laravel Engineer Must Know

| Feature | PostgreSQL Behavior | Common Pitfall (Coming from MySQL/SQLite) |
| :--- | :--- | :--- |
| **Auto-increment Keys** | `BIGINT GENERATED ALWAYS AS IDENTITY` (or `BIGSERIAL` used by Laravel `$table->id()`) | PostgreSQL uses **sequences**; manually inserting explicit `id`s in seeds requires advancing the sequence (`setval`), whereas omitting `id` works automatically. |
| **Case Sensitivity** | `LIKE` is **case-sensitive** (`'CS301' LIKE 'cs%'` is `false`); use `ILIKE` for case-insensitive search | Writing `WHERE code LIKE '%cs%'` works in MySQL but misses lowercase queries in PostgreSQL. |
| **Timestamps** | Always prefer `TIMESTAMPTZ` (`timestampTz` in Laravel) | Plain `TIMESTAMP` drops timezone offset; `TIMESTAMPTZ` stores UTC instants and formats per session timezone. |
| **Partial Unique Indexes** | `CREATE UNIQUE INDEX ... ON courses (code) WHERE archived_at IS NULL;` | Allows reusing a course code if an older version was archived/soft-deleted—impossible with a plain table-level `UNIQUE` in MySQL. |
| **Strict `GROUP BY`** | Every non-aggregated `SELECT` column must appear in `GROUP BY` | Queries that "accidentally worked" in non-strict MySQL fail immediately in PostgreSQL. |

---

## 4. ACID, Isolation Levels, and Row Locking

- **Atomicity:** All statements inside `BEGIN ... COMMIT` succeed together or `ROLLBACK` completely.
- **Consistency:** Every committed state satisfies all `CHECK`, `UNIQUE`, and `FOREIGN KEY` constraints.
- **Isolation:** Concurrent transactions do not corrupt each other. PostgreSQL defaults to **`READ COMMITTED`** (each statement sees committed data as of statement start).
- **Durability:** Committed changes survive crashes via WAL.

> **Concurrency Preview (Preventing Over-Enrollment):**  
> Under `READ COMMITTED`, two concurrent `POST /api/v1/student/registrations` requests can both count `39 < 40` seats and both insert row #40 and #41. Wrapping the check in a transaction with `SELECT capacity FROM courses WHERE id = $1 FOR UPDATE` acquires an **exclusive row lock** on that course, serializing enrollment checks for that specific course without locking other courses! *(Covered in depth in Chapter 4.4.)*

---

## 5. Standalone PostgreSQL Example (`psql` & SQL)

### 5.1 CLI Commands & Setup

Verify PostgreSQL locally and create the practice database:

```bash
psql --version
createdb campus_foundations
psql -d campus_foundations
```

### 5.2 Complete Standalone Schema (`campus_schema.sql`)

```sql
-- campus_schema.sql
CREATE TABLE users (
    id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name       VARCHAR(150) NOT NULL,
    email      VARCHAR(255) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    role       VARCHAR(30)  NOT NULL CHECK (role IN ('registration_office', 'department', 'lecturer', 'student')),
    created_at TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE departments (
    id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code        VARCHAR(16)  NOT NULL UNIQUE,
    name        VARCHAR(150) NOT NULL,
    description TEXT,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE students (
    id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id        BIGINT      NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
    department_id  BIGINT      REFERENCES departments(id) ON DELETE RESTRICT,
    student_number VARCHAR(32) NOT NULL UNIQUE,
    admission_year SMALLINT    NOT NULL CHECK (admission_year BETWEEN 1990 AND 2100),
    created_at     TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at     TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE lecturers (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id       BIGINT      NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
    department_id BIGINT      NOT NULL REFERENCES departments(id) ON DELETE RESTRICT,
    staff_number  VARCHAR(32) NOT NULL UNIQUE,
    title         VARCHAR(64) NOT NULL DEFAULT 'Lecturer',
    created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE courses (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    department_id BIGINT       NOT NULL REFERENCES departments(id) ON DELETE RESTRICT,
    code          VARCHAR(20)  NOT NULL,
    title         VARCHAR(200) NOT NULL,
    credits       SMALLINT     NOT NULL CHECK (credits BETWEEN 1 AND 12),
    capacity      INTEGER      NOT NULL CHECK (capacity > 0),
    teaching_info TEXT,
    archived_at   TIMESTAMPTZ,
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at    TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- Active courses must have unique codes; archived courses can release their code if needed
CREATE UNIQUE INDEX courses_active_code_unique
    ON courses (code)
    WHERE archived_at IS NULL;

CREATE INDEX courses_department_active_idx
    ON courses (department_id)
    WHERE archived_at IS NULL;

CREATE TABLE course_lecturer (
    id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    course_id   BIGINT      NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
    lecturer_id BIGINT      NOT NULL REFERENCES lecturers(id) ON DELETE RESTRICT,
    is_primary  BOOLEAN     NOT NULL DEFAULT FALSE,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT course_lecturer_unique UNIQUE (course_id, lecturer_id)
);

CREATE TABLE course_student (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    course_id     BIGINT      NOT NULL REFERENCES courses(id) ON DELETE RESTRICT,
    student_id    BIGINT      NOT NULL REFERENCES students(id) ON DELETE RESTRICT,
    registered_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT course_student_unique UNIQUE (course_id, student_id)
);
```

Run the SQL file and inspect query plans:

```bash
psql -d campus_foundations -f campus_schema.sql
psql -d campus_foundations -c "EXPLAIN ANALYZE SELECT id, code, title FROM courses WHERE department_id = 1 AND archived_at IS NULL;"
```

---

## 6. Applying It to the Campus Course Management System

```mermaid
erDiagram
    users ||--o| students : "user_id (UNIQUE FK)"
    users ||--o| lecturers : "user_id (UNIQUE FK)"
    departments ||--o{ students : "department_id (nullable)"
    departments ||--o{ lecturers : "department_id"
    departments ||--o{ courses : "department_id"
    courses ||--o{ course_lecturer : "course_id"
    lecturers ||--o{ course_lecturer : "lecturer_id"
    courses ||--o{ course_student : "course_id"
    students ||--o{ course_student : "student_id"
```

### Step-by-Step Execution Trace (Registering a Student into a Course)

1. `BEGIN;` starts an atomic PostgreSQL transaction.
2. `SELECT capacity, archived_at FROM courses WHERE id = 15 FOR UPDATE;` locks row `15` and verifies the course exists and is not archived (`archived_at IS NULL`).
3. `SELECT COUNT(*) FROM course_student WHERE course_id = 15;` counts active enrollments against `capacity`.
4. `INSERT INTO course_student (course_id, student_id, registered_at) VALUES (15, 42, NOW());` enforces `course_student_unique` (`UNIQUE (course_id, student_id)`)—if student `42` is already enrolled, PostgreSQL throws `SQLSTATE 23505` (`unique_violation`), which Laravel maps to `409 Conflict`.
5. `COMMIT;` persists the row to the WAL and releases the row lock so the next waiting student transaction proceeds cleanly.

---

## 7. Connections to Laravel Features

- **Migrations (`database/migrations/`):** Translate every column, `CHECK`, foreign key, and partial index above into version-controlled PHP schema definitions (Chapter 1.9).
- **Eloquent Relationships (`hasOne`, `hasMany`, `belongsToMany`):** Map directly onto the `1:1`, `1:N`, and `M:N` foreign keys defined here (Chapter 1.11).
- **Query Builder & Performance Optimization:** `ILIKE`, parameterized bindings, eager loading, and `EXPLAIN ANALYZE` eliminate SQL injection and N+1 queries (Chapters 1.10 & 4.7).
- **Database Transactions (`DB::transaction` & `lockForUpdate()`):** Implement race-safe enrollment in Laravel (Chapter 4.4).

---

## 8. Common Mistakes & Corrections

| Mistake | Why It Fails | Correction |
| :--- | :--- | :--- |
| Relying only on PHP validation for uniqueness | Two concurrent requests can both pass `Rule::unique()` before either commits. | Always pair Laravel validation with a PostgreSQL `UNIQUE` index/constraint. |
| Missing indexes on foreign keys | PostgreSQL does **not** automatically index `FOREIGN KEY` columns (unlike primary keys). Joins and `DELETE` checks on parent tables trigger sequential scans. | Explicitly index foreign keys (`department_id`, `student_id`, `lecturer_id`). |
| Using `LIKE` for case-insensitive search in PostgreSQL | `LIKE` is case-sensitive in PostgreSQL (`'cs'` won't match `'CS301'`). | Use `ILIKE` (or normalized uppercase storage + B-Tree index). |
| Using `ON DELETE CASCADE` on core business entities | Deleting a department or student silently erases historical course enrollments. | Use `ON DELETE RESTRICT` + explicit `archived_at` soft-archiving. |
| Opening a new DB connection per script loop without pooling | Exhausts `max_connections` (default `100`) under PHP-FPM traffic spikes. | Reuse Laravel's single per-request PDO connection and use PgBouncer in production. |

---

## 9. Best Practices & Security

- **Always parameterize queries:** Never concatenate user input into SQL strings—Eloquent and Query Builder bind parameters via PDO prepared statements automatically.
- **Enforce least-privilege database roles:** The Laravel app role should have `SELECT, INSERT, UPDATE, DELETE` on application tables, not `SUPERUSER` privileges in production.
- **Store timestamps in UTC (`TIMESTAMPTZ`)** and set `APP_TIMEZONE=UTC` in Laravel `.env`.
- **Keep `CHECK` constraints close to the data** (`credits BETWEEN 1 AND 12`, `capacity > 0`) so Artisan scripts, tinker sessions, and migrations cannot corrupt invariants.

---

## 10. Exercises

1. **DDL Verification:** Execute `campus_schema.sql` inside a local PostgreSQL database (`campus_foundations`), insert 1 department, 2 users (1 lecturer, 1 student), and 1 course, and test violating the `CHECK (credits BETWEEN 1 AND 12)` constraint.
2. **Partial Unique Index Test:** Insert a course `CS301`, set `archived_at = NOW()`, and prove PostgreSQL allows inserting a new active `CS301` row while rejecting a second active `CS301`.
3. **Lab Assignment:** Complete [Lab 03 — PostgreSQL Schema & Constraint Verification](../06-laboratory-exercises/lab-03-postgresql-campus-schema.md).

---

## 11. Assessment Questions & Answers

**Q1. Why does PostgreSQL require connection pooling (e.g., PgBouncer) under PHP-FPM traffic more urgently than Go or Node.js?**  
> **Answer:** Each PHP-FPM worker is an isolated OS process that opens its own persistent or per-request TCP connection to PostgreSQL, and PostgreSQL spawns one OS backend process per connection. Hundreds of PHP-FPM workers can quickly exceed PostgreSQL's `max_connections` and RAM budget unless PgBouncer multiplexes them onto a smaller pool of database backends.

**Q2. Explain how MVCC prevents readers from blocking writers in PostgreSQL.**  
> **Answer:** Updates write new row versions tagged with transaction IDs rather than overwriting existing tuples in place. Concurrent `SELECT` queries read the committed tuple snapshot valid when their transaction/statement began, so reads never wait for uncommitted writes and writes never wait for readers.

**Q3. Why does PostgreSQL not automatically create an index on a `FOREIGN KEY` column, and what happens if you forget to add one?**  
> **Answer:** PostgreSQL requires a unique/primary index on the *referenced* parent key, not the referencing child FK. Without an index on the child FK (such as `courses.department_id`), joining departments to courses or checking `ON DELETE RESTRICT` when deleting a department forces a slow sequential scan of the entire child table.

**Q4. When is a PostgreSQL partial unique index (`WHERE archived_at IS NULL`) superior to a standard `UNIQUE` constraint?**  
> **Answer:** When entities are soft-archived rather than hard-deleted. A standard `UNIQUE(code)` prevents ever creating a new `CS301` after archiving an old `CS301` syllabus, whereas a partial unique index enforces uniqueness only among active (`archived_at IS NULL`) rows.

**Q5. Why must course capacity checks use `SELECT ... FOR UPDATE` inside a transaction rather than a plain `SELECT COUNT(*)` check in PHP?**  
> **Answer:** Under PostgreSQL's default `READ COMMITTED` isolation level, two concurrent transactions see the same pre-commit enrollment count and can both insert past `capacity`. `SELECT ... FOR UPDATE` locks the target course row until `COMMIT` or `ROLLBACK`, serializing enrollment decisions per course.

---

## Official References

- [PostgreSQL 16+ Documentation — MVCC & Concurrency Control](https://www.postgresql.org/docs/current/mvcc.html)
- [PostgreSQL Documentation — Constraints & Partial Indexes](https://www.postgresql.org/docs/current/indexes-partial.html)
- [PostgreSQL Documentation — Write-Ahead Logging (WAL)](https://www.postgresql.org/docs/current/wal-intro.html)
- [Laravel 13.x Documentation — Database: Getting Started (PostgreSQL)](https://laravel.com/docs/13.x/database)

# Chapter 1.9 — Migrations, Seeding, and Factories

> **Module:** `01-beginner` | **Prerequisites:** [00-foundations/03-postgresql-and-relational-modeling.md](../00-foundations/03-postgresql-and-relational-modeling.md), [01-beginner/08-validation-error-handling-and-logging.md](./08-validation-error-handling-and-logging.md)  
> **Laravel Topics Covered:** Migrations, Seeding, Factories  
> **Campus Stages:** [Stage 3 — Student Registration](../05-campus-project/stage-03-student-registration.md) & [Stage 4 — Lecturer Management](../05-campus-project/stage-04-lecturer-management.md)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain how Laravel tracks schema state internally via the `migrations` table, batches, and PostgreSQL transactional DDL.
2. Author reversible migrations with `Schema::create`, PostgreSQL-native types (`timestampsTz`, `foreignId()->constrained()`, `restrictOnDelete()`, partial unique indexes, and `CHECK` constraints).
3. Build idempotent **Seeders** (`firstOrCreate`, `upsert`, `DatabaseSeeder`) safe to re-run without duplicating data.
4. Design expressive **Model Factories** with **custom states**, **sequences**, and relationship wiring (`for()`, `has()`) for repeatable tests and local environments.

---

## 1. Migrations

### 1.1 What It Is & Why It Exists

**Migrations** are version-controlled PHP scripts (`database/migrations/`) describing incremental database schema changes (`CREATE TABLE`, `ALTER TABLE`, indexes, foreign keys).

They solve **"schema drift"**: instead of developers manually running ad-hoc SQL queries in `psql` or sharing SQL dumps over chat, every teammate, CI runner, and production deployment executes the exact same ordered migrations deterministically.

### 1.2 How It Works Internally

1. **Tracking Table (`migrations`):** Laravel stores every executed migration filename alongside an integer `batch` number.
2. **PostgreSQL Transactional DDL:** Unlike MySQL (where `CREATE TABLE` / `ALTER TABLE` implicitly commits), **PostgreSQL supports transactional DDL**. If the 3rd statement inside a migration fails, PostgreSQL rolls back the entire migration cleanly instead of leaving a half-altered table!
3. **Anonymous Migration Classes:** Modern Laravel migrations return `new class extends Migration { ... };`, preventing class-name collisions across migrations.
4. **Migration Squashing (`php artisan schema:dump`):** When a mature project accumulates hundreds of migration files, `schema:dump` exports a single `database/schema/pgsql-schema.sql` snapshot so fresh clones boot in milliseconds.

### 1.3 Real-World Analogy

Think of migrations like **git commits for your database blueprint**:
- `up()` applies the forward blueprint change; `down()` reverts it.
- `batch` numbers work like release tags so `php artisan migrate:rollback` cleanly reverses the last deployment step.

---

## 2. Seeding & Model Factories

### 2.1 Seeders (`database/seeders/`)

Seeders populate initial reference data (departments, system accounts, roles) and local development datasets:
- **Production vs. Development Separation:** Keep `DatabaseSeeder` clean and deterministic so a fresh clone runs `php artisan migrate:fresh --seed` without errors.
- **Idempotency:** Use `firstOrCreate()` or `updateOrCreate()` for core reference records (`Department::firstOrCreate(['code' => 'CS'], [...])`) so running a seeder twice never crashes with a `23505` unique violation.

### 2.2 Factories (`database/factories/`)

Factories generate realistic fake Eloquent models powered by **Faker** (`fake()`). Instead of manually typing 15 attributes in every test, factories encapsulate valid defaults *plus* named **state methods** (`->unassigned()`, `->archived()`, `->asDepartment()`).

> **PostgreSQL Sequence Trap:** If you ever seed or insert rows with explicit hardcoded `'id' => 1` in PostgreSQL, PostgreSQL's `IDENTITY`/`SERIAL` sequence stays at `1`—causing the next `POST` auto-increment insert to fail with `duplicate key value violates unique constraint "*_pkey"`. Let PostgreSQL assign IDs automatically, or call `DB::statement("SELECT setval(pg_get_serial_sequence('departments', 'id'), COALESCE(MAX(id), 1)) FROM departments");`.

---

## 3. File Structure & Artisan Commands

```bash
# Generate Model + Migration + Factory + Seeder in one command
php artisan make:model Course -mfs

# Run pending migrations
php artisan migrate

# Inspect applied/pending migrations
php artisan migrate:status

# Roll back last batch
php artisan migrate:rollback

# Wipe DB, rerun all migrations, and run DatabaseSeeder (DEV/TEST ONLY!)
php artisan migrate:fresh --seed
```

---

## 4. Standalone Example: Custom State Factory & Idempotent Seeder

Suppose we model an academic `Term` table independently to practice migrations, factories with states, and idempotent seeding:

**Migration (`database/migrations/2026_01_01_000001_create_academic_terms_table.php`):**
```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_terms', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(false)->index();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_terms');
    }
};
```

**Factory (`database/factories/AcademicTermFactory.php`):**
```php
<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicTerm>
 */
final class AcademicTermFactory extends Factory
{
    public function definition(): array
    {
        $year = fake()->numberBetween(2024, 2028);
        $season = fake()->randomElement(['SPRING', 'FALL']);

        return [
            'code' => "{$year}-{$season}-" . fake()->unique()->numberBetween(10, 99),
            'name' => "{$season} {$year}",
            'is_active' => false,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => true,
        ]);
    }
}
```

**Idempotent Seeder (`database/seeders/AcademicTermSeeder.php`):**
```php
<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AcademicTerm;
use Illuminate\Database\Seeder;

final class AcademicTermSeeder extends Seeder
{
    public function run(): void
    {
        AcademicTerm::query()->firstOrCreate(
            ['code' => '2026-FALL'],
            ['name' => 'Fall 2026', 'is_active' => true],
        );
    }
}
```

---

## 5. Applying It to the Campus Course Management System

For **Stages 3 & 4**, we migrate `students` and `lecturers` in PostgreSQL with explicit foreign-key indexes, `restrictOnDelete()`, and `CHECK` constraints:

```php
// database/migrations/xxxx_create_students_table.php
Schema::create('students', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
    $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
    $table->string('student_number', 32)->unique();
    $table->smallInteger('admission_year');
    $table->timestampsTz();

    $table->index('department_id');
});
```

And a clean `StudentFactory` with an `unassigned()` state:

```php
public function definition(): array
{
    return [
        'user_id' => User::factory()->student(),
        'department_id' => Department::factory(),
        'student_number' => 'STU-' . fake()->unique()->numerify('2026-####'),
        'admission_year' => fake()->numberBetween(2022, 2026),
    ];
}

public function unassigned(): static
{
    return $this->state(fn (): array => ['department_id' => null]);
}
```

---

## 6. Connections to Other Laravel Features

- **PostgreSQL Modeling (Chapter 0.3):** Migrations translate our 7-table Campus ERD directly into PostgreSQL DDL, including partial unique indexes via `DB::statement(...)` when `Blueprint` doesn't cover `WHERE archived_at IS NULL`.
- **Testing with Pest (Chapter 4.6):** Tests run `RefreshDatabase` (wrapping each test inside a PostgreSQL transaction rolled back automatically) and use Factories (`Student::factory()->unassigned()->create()`) instead of brittle raw arrays.
- **Zero-Downtime Deployment (Chapter 4.9):** Production migrations must be backward-compatible (`expand-and-contract`: add nullable column first, backfill, then enforce constraints).

---

## 7. Common Mistakes & Corrections

| Mistake | Why It Breaks | Correction |
| :--- | :--- | :--- |
| Editing an already-merged migration file | Team/production `migrations` table sees the filename as already run and **skips** your edits! | Create a **new** migration (`make:migration add_foo_to_courses_table`) to alter existing tables. |
| Running `migrate:fresh` in production | Drops **every table and all user data** irreversibly! | Only run `php artisan migrate --force` in production; restrict `migrate:fresh` to local/CI. |
| Calling `User::factory()->count(500)->create()` inside tests unnecessarily | Slows down test suite with 500 `bcrypt` hash operations. | Create only the minimal records needed (`count(3)`), or set `Hash::fake()` / low test rounds (`BCRYPT_ROUNDS=4` in `phpunit.xml`). |
| Omitting `down()` logic in migrations | Prevents `migrate:rollback` from cleanly reversing a bad deploy. | Always implement matching `down()` (`dropIfExists`, `dropColumn`, `dropForeign`). |

---

## 8. Best Practices & Security

- **Always index foreign keys** explicitly (`$table->index('department_id')`) in PostgreSQL migrations.
- **Never commit real user credentials in seeders**—use clearly marked local demo passwords (`password` or `CampusDemo#2026`) only inside `local`/`testing` seeders (`if (! app()->isProduction())`).
- **Protect destructive Artisan commands:** Laravel automatically prompts for confirmation in `APP_ENV=production`; never pass `--force` casually to `migrate:fresh` or `db:wipe`.

---

## 9. Exercises

1. **Rollback Drill:** Create a migration adding a `notes` text column to `departments`, run `php artisan migrate`, inspect `\d departments` in `psql`, run `php artisan migrate:rollback`, and verify `notes` was cleanly removed.
2. **Idempotency Drill:** Write `DepartmentSeeder` using `firstOrCreate()` for 3 departments (`CS`, `MATH`, `PHYS`), run `php artisan db:seed --class=DepartmentSeeder` **twice**, and verify count remains `3`.
3. **Factory State Drill:** Create `StudentFactory` with `->unassigned()` and `->admittedIn(int $year)` states and generate 5 students in Tinker.

---

## 10. Assessment Questions & Answers

**Q1. Why must you never edit an existing migration file after teammates or staging/production have already run it?**  
> **Answer:** Laravel tracks applied migrations by filename in the `migrations` table. Once recorded, Laravel will never re-execute that file—new columns added to it won't exist in teammates' or production databases. Always generate a new migration file instead.

**Q2. What advantage does PostgreSQL give Laravel migrations compared to MySQL when a migration throws an exception halfway through `up()`?**  
> **Answer:** PostgreSQL supports **transactional DDL**. If a migration creates a table and then fails on a bad foreign key or index in the same `up()`, PostgreSQL rolls back the entire migration atomically rather than leaving a partial schema.

**Q3. Why should `User::factory()` use `BCRYPT_ROUNDS=4` in `phpunit.xml`?**  
> **Answer:** Production `bcrypt` cost (12+) deliberately takes ~200–300ms per hash to slow brute-force attacks. Creating dozens of users across 100 Pest tests at cost 12 wastes tens of seconds of test runtime, whereas cost 4 runs in ~1ms while still testing real hashing.

**Q4. How do you make a Seeder safe to execute repeatedly without causing `SQLSTATE 23505` duplicate key errors?**  
> **Answer:** Use idempotent Eloquent methods such as `firstOrCreate(['code' => 'CS'], [...])`, `updateOrCreate(...)`, or `upsert(...)` keyed by unique business columns.

**Q5. What happens in PostgreSQL if a seeder inserts explicit primary key `id` values (`['id' => 1, ...]`) without resetting the sequence?**  
> **Answer:** PostgreSQL's auto-increment sequence remains behind the max `id`, so the next normal `Model::create()` omitting `id` attempts to use `id = 1` and crashes with a primary-key `unique_violation`.

---

## Official References

- [Laravel 13.x Documentation — Migrations](https://laravel.com/docs/13.x/migrations)
- [Laravel 13.x Documentation — Seeding](https://laravel.com/docs/13.x/seeding)
- [Laravel 13.x Documentation — Eloquent Factories](https://laravel.com/docs/13.x/eloquent-factories)

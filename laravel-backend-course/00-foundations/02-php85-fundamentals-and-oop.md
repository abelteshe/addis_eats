# Chapter 0.2 — PHP 8.5+ Internals, Strict Type System, OOP, and Composer Architecture

> **Module:** `00-foundations` | **Prerequisites:** [00-foundations/01-backend-fundamentals.md](./01-backend-fundamentals.md)  
> **Target Runtime:** PHP 8.5+ · Composer 2.x · PSR-4 / PSR-12

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Explain how PHP 8.5 executes code internally (**OPcache**, **zval Copy-on-Write** vs. object handles, and **ordered hash tables**).
2. Enforce strict runtime contracts with `declare(strict_types=1);`, union/nullable types, `match`, and strict comparisons.
3. Model immutable and stateful domain objects using PHP 8.5+ features: constructor property promotion, `readonly` properties, **asymmetric visibility (`public private(set)`)**, **property hooks**, `#[\Override]`, interfaces, traits, and backed enums.
4. Explain how **Composer PSR-4 autoloading** resolves class names to disk paths and why **`\LogicException` vs. `\RuntimeException`** matters for Laravel error handling.

---

## 1. How PHP 8.5+ Works Internally

### 1.1 Execution Pipeline & OPcache

Every PHP file goes through four compilation stages: **Lexing** (tokens) -> **Parsing** (AST) -> **Compilation** (Zend Opcodes) -> **Execution** (Zend VM). In production, re-parsing hundreds of Laravel framework files on every HTTP request would be prohibitively slow. **OPcache** stores compiled opcode arrays in shared memory across PHP-FPM workers, eliminating disk reads and compilation overhead on subsequent requests.

### 1.2 Memory Semantics: Arrays (Copy-on-Write) vs. Objects (Handles)

Understanding how PHP stores values in `zval` containers prevents subtle mutation bugs:

- **Arrays are value types with Copy-on-Write (CoW):** Assigning `$copy = $courses;` does *not* duplicate memory immediately; both variables point to the same refcounted hash table. The moment you mutate `$copy[] = 'CS401';`, PHP copies the array so `$courses` remains untouched.
- **Objects are passed by handle:** Assigning `$b = $course;` copies the **object handle** (pointer/ID in the object store), *not* the object itself. Mutating `$b->enrollStudent()` mutates `$course` too.

### 1.3 Why PHP Arrays Are Ordered Hash Tables

PHP has a single `array` type implemented internally as an **ordered hash table** (`HashTable` + `Bucket` array):
- When keys are dense `0, 1, 2...`, `json_encode()` emits a JSON **array** (`[...]`).
- The moment a key is skipped or a string key exists (e.g., after `array_filter()` removes index `1`, leaving `[0 => ..., 2 => ...]`), `json_encode()` emits a JSON **object** (`{"0":...,"2":...}`).
- **Always normalize filtered lists** with `array_values(...)` (or `->values()` on Laravel Collections) before returning JSON.

---

## 2. Strict Type System, Operators, and Control Flow

### 2.1 `declare(strict_types=1);` & Type Declarations

By default, PHP performs weak scalar coercion at function boundaries (`'3'` becomes `3`, `3.9` silently truncates to `3`). Placing `declare(strict_types=1);` as the **very first statement** in every file disables caller-side scalar coercion and throws `\TypeError` immediately on mismatch:

```php
<?php

declare(strict_types=1);

function calculateTotalCredits(int $coreCredits, int $electiveCredits = 0, ?string $track = null): int
{
    return $coreCredits + $electiveCredits;
}

calculateTotalCredits(coreCredits: 12, track: 'Systems'); // Named arguments: readable & order-independent
// calculateTotalCredits('12');                           // Throws \TypeError
```

### 2.2 Precision, Comparisons, and Truthiness

1. **Numeric precision:** Never use IEEE 754 `float` for exact financial totals or unit arithmetic (`0.1 + 0.2 === 0.3` is `false`). Store money in integer minor units (cents) and credits/capacities as `int`.
2. **Strict operators:** Always use `===`, `!==`, and `in_array($val, $list, true)`. Use `??` / `??=` for absent/null defaults, `?->` for safe null chaining (`$student->department?->code`), and `<=>` for comparators inside `usort`.
3. **Truthiness trap:** `0`, `0.0`, `''`, `'0'`, `[]`, `false`, and `null` are all falsy. Never write `if ($seats)` when `0` is a valid meaningful state—write `if ($seats !== null && $seats > 0)`.
4. **PHP 8.5 array helpers:** `array_first($items)` and `array_last($items)` return the first or last element (or `null` if empty) cleanly without relying on index `0` existing.

### 2.3 `match` Over `switch`

Prefer `match` because it is an **expression**, enforces **strict `===` comparison**, has **no fall-through bugs**, and throws **`UnhandledMatchError`** if an arm is missing:

```php
$statusLabel = match ($status) {
    'open'     => 'Open for Registration',
    'full'     => 'Capacity Reached',
    'archived' => 'Archived',
    default    => throw new \InvalidArgumentException("Unsupported status: {$status}"),
};
```

---

## 3. Functions, Closures, and First-Class Callables

Laravel APIs—routing, middleware, collections, validation, and queues—rely heavily on PHP's four callable forms:

| Form | Syntax | Scope Capture | Typical Laravel Use |
| :--- | :--- | :--- | :--- |
| **Arrow Function** | `fn (Course $c): bool => $c->credits >= 3` | Automatic (by value) | Collection `filter()`, `map()`, `sortBy()` |
| **Closure** | `function (Course $c) use ($deptId): bool { ... }` | Explicit `use (...)` | Multi-line callbacks, route groups, transactions |
| **First-Class Callable** | `$normalizer->clean(...)` | Bound object/method | Passing methods as callbacks (`array_map($fn(...), $list)`) |
| **Invokable Class** | `public function __invoke(Request $req): Response` | DI Constructor dependencies | Single-action controllers & custom validation rules |

---

## 4. Modern PHP 8.5+ OOP & Domain Architecture

### 4.1 Property Promotion, `readonly`, Asymmetric Visibility, and Property Hooks

Modern PHP removes boilerplate while protecting object invariants:

```php
<?php

declare(strict_types=1);

namespace Campus\Domain;

final class CourseOffering
{
    public string $code {
        set => strtoupper(trim($value)); // Property hook normalizes on write
    }

    public function __construct(
        string $code,
        public readonly string $title,
        public readonly int $capacity,
        public private(set) int $enrolledCount = 0, // Publicly readable, privately mutable
    ) {
        $this->code = $code;
    }

    public function incrementEnrollment(): void
    {
        $this->enrolledCount++;
    }
}
```

- **`readonly`** locks a property after constructor initialization (immutable DTOs, value objects, custom exceptions).
- **Asymmetric visibility (`public private(set)`)** lets external callers inspect `$course->enrolledCount` directly without writing getter boilerplate while forbidding `$course->enrolledCount = 999` from outside the class.
- **`#[\Override]`** asks the PHP engine at compile time to verify that a child method actually overrides a parent/interface method—catching silent signature typos during refactoring.

### 4.2 Interfaces vs. Abstract Classes vs. Traits vs. Backed Enums

```mermaid
classDiagram
    class EnrollmentPolicy {
        <<interface>>
        +assertCanEnroll(CourseOffering $course) void
    }
    class CapacityPolicy {
        +assertCanEnroll(CourseOffering $course) void
    }
    class FormatsIdentifiers {
        <<trait>>
        +normalizeCode(string $value) string
    }
    class UserRole {
        <<enumeration>>
        RegistrationOffice
        Department
        Lecturer
        Student
        +label() string
    }
    EnrollmentPolicy <|.. CapacityPolicy
    CapacityPolicy ..> FormatsIdentifiers : uses
```

| Construct | Can Be Type-Hinted? | Holds State? | Primary Architectural Role |
| :--- | :---: | :---: | :--- |
| **Interface** | Yes | No | Defines behavioral contracts for Dependency Injection & Service Container bindings. |
| **Abstract Class** | Yes | Yes | Shares base logic/state across closely related subtypes (use sparingly—prefer composition). |
| **Trait** | **No** | Yes (copied) | Horizontal method reuse across unrelated classes (e.g., Laravel's `HasFactory`, `SoftDeletes`). |
| **Backed Enum** | Yes | Case constants | Fixed, exhaustive domain sets (`UserRole: string`) backed by DB strings/ints. |

> **Connection to Laravel's Service Container:** PHP's `ReflectionClass` inspects constructor parameter types at runtime. When a controller declares `public function __construct(private EnrollmentPolicy $policy)`, Laravel reads the type hint via Reflection and resolves the concrete implementation bound in `AppServiceProvider`.

---

## 5. Namespaces, PSR-4 Autoloading, and Exception Taxonomy

### 5.1 PSR-4 Autoloading & Composer Optimization

Composer maps namespace prefixes in `composer.json` (`"App\\": "app/"`) to folders. `App\Domain\CourseOffering` resolves deterministically to `app/Domain/CourseOffering.php`.
- **Production tip:** Run `composer dump-autoload --optimize` (`-o`) in Docker builds to precompute a static classmap (`vendor/composer/autoload_classmap.php`), avoiding `file_exists()` filesystem stats on every class load.
- **Linux case-sensitivity:** Always match exact PascalCase file names (`CourseOffering.php` != `courseoffering.php`).

### 5.2 SPL Exception Hierarchy (`LogicException` vs. `RuntimeException`)

PHP separates bugs in code from recoverable runtime/domain failures:

- **`\LogicException`** (e.g., `\InvalidArgumentException`): Programmer error or invalid API misuse—fix the calling code.
- **`\RuntimeException` / `\DomainException`**: Valid code encountering a broken runtime condition or business invariant (e.g., `CourseFullException`, `DuplicateEnrollmentException`).
- **Rules:** Catch the narrowest exception type possible, never swallow exceptions silently, carry structured `readonly` metadata on custom exceptions, and use `finally` to release locks or file handles.

---

## 6. Standalone Example (Runnable PHP 8.5+ Demo)

### 6.1 File Structure & Commands

```text
campus-php-demo/
├── composer.json
├── run.php
└── src/
    ├── Contracts/
    │   └── EnrollmentPolicy.php
    ├── Domain/
    │   ├── CourseOffering.php
    │   └── UserRole.php
    ├── Exceptions/
    │   └── CourseFullException.php
    └── Policies/
        └── CapacityEnrollmentPolicy.php
```

**`composer.json`**:
```json
{
    "name": "campus/php-demo",
    "require": {
        "php": "^8.5"
    },
    "autoload": {
        "psr-4": {
            "Campus\\": "src/"
        }
    }
}
```

**`src/Domain/UserRole.php`**:
```php
<?php

declare(strict_types=1);

namespace Campus\Domain;

enum UserRole: string
{
    case RegistrationOffice = 'registration_office';
    case Department         = 'department';
    case Lecturer           = 'lecturer';
    case Student            = 'student';

    public function label(): string
    {
        return match ($this) {
            self::RegistrationOffice => 'Registration Office',
            self::Department         => 'Department',
            self::Lecturer           => 'Lecturer',
            self::Student            => 'Student',
        };
    }
}
```

**`src/Exceptions/CourseFullException.php`**:
```php
<?php

declare(strict_types=1);

namespace Campus\Exceptions;

final class CourseFullException extends \DomainException
{
    public function __construct(
        public readonly string $courseCode,
        public readonly int $capacity,
    ) {
        parent::__construct("Course {$courseCode} is full (capacity: {$capacity}).");
    }
}
```

**`src/Contracts/EnrollmentPolicy.php` & `src/Policies/CapacityEnrollmentPolicy.php`**:
```php
<?php

declare(strict_types=1);

namespace Campus\Contracts;

use Campus\Domain\CourseOffering;

interface EnrollmentPolicy
{
    public function assertCanEnroll(CourseOffering $course): void;
}
```

```php
<?php

declare(strict_types=1);

namespace Campus\Policies;

use Campus\Contracts\EnrollmentPolicy;
use Campus\Domain\CourseOffering;
use Campus\Exceptions\CourseFullException;

final class CapacityEnrollmentPolicy implements EnrollmentPolicy
{
    #[\Override]
    public function assertCanEnroll(CourseOffering $course): void
    {
        if ($course->enrolledCount >= $course->capacity) {
            throw new CourseFullException($course->code, $course->capacity);
        }
    }
}
```

**`run.php`**:
```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Campus\Domain\CourseOffering;
use Campus\Domain\UserRole;
use Campus\Exceptions\CourseFullException;
use Campus\Policies\CapacityEnrollmentPolicy;

$policy = new CapacityEnrollmentPolicy();
$course = new CourseOffering(' cs301 ', 'Database Systems', capacity: 1);
$actor  = UserRole::from('student');

try {
    $policy->assertCanEnroll($course);
    $course->incrementEnrollment();
    echo "[{$actor->label()}] Enrolled in {$course->code} ({$course->enrolledCount}/{$course->capacity})" . PHP_EOL;

    // Second attempt exceeds capacity
    $policy->assertCanEnroll($course);
} catch (CourseFullException $e) {
    echo "409 Conflict [{$e->courseCode}]: {$e->getMessage()}" . PHP_EOL;
}
```

Run:
```bash
cd campus-php-demo
composer dump-autoload -o
php run.php
```

Expected output:
```text
[Student] Enrolled in CS301 (1/1)
409 Conflict [CS301]: Course CS301 is full (capacity: 1).
```

---

## 7. Step-by-Step Execution Trace & Laravel Connection

1. `vendor/autoload.php` registers Composer's PSR-4 map (`Campus\` -> `src/`).
2. `new CourseOffering(' cs301 ', ...)` triggers the `set` property hook, normalizing `' cs301 '` -> `'CS301'`, while `enrolledCount` stays externally read-only (`public private(set)`).
3. `UserRole::from('student')` validates input against enum cases before business logic runs.
4. `CapacityEnrollmentPolicy::assertCanEnroll($course)` verifies `enrolledCount < capacity`. On the second call, it throws `CourseFullException`, carrying `$e->courseCode` and `$e->capacity` cleanly without string parsing.

**Connection to Laravel:**
- `UserRole` maps directly to Eloquent `$casts = ['role' => UserRole::class]`.
- `EnrollmentPolicy` maps to Laravel's **Service Container** interface bindings (`$this->app->bind(...)`).
- `CourseFullException` maps directly to a `render()` callback in `bootstrap/app.php` returning HTTP `409 Conflict` JSON.

---

## 8. Common Mistakes & Corrections

| Mistake | Why It Fails | Correction |
| :--- | :--- | :--- |
| Omitting `declare(strict_types=1);` | `"3"` silently coerces to `3`, hiding type bugs until production. | Add `declare(strict_types=1);` to every PHP file. |
| Returning `array_filter()` directly to JSON | Sparse integer keys serialize as a JSON object `{}` instead of array `[]`. | Wrap with `array_values(...)` or Collection `->values()`. |
| Using `if ($seats)` for numeric checks | `0` is falsy, treating zero remaining seats identically to `null` or `false`. | Use explicit `$seats !== null && $seats > 0`. |
| Type-hinting against a `Trait` | Traits are compile-time copy-paste, not runtime types—PHP throws `TypeError`. | Type-hint against an `interface`. |
| Catching `\Throwable` silently | Hides `TypeError`s, DB failures, and bugs. | Catch narrow `\DomainException` subclasses; let unexpected errors bubble to the logger. |

---

## 9. Best Practices & Security

- Use `===` and strict `in_array(..., true)` everywhere to prevent PHP type-juggling bugs.
- Prefer `readonly` and `public private(set)` to enforce domain invariants at the language level.
- Validate enum values with `UserRole::tryFrom($input)` on untrusted input to handle invalid values gracefully (`422`) instead of crashing with `\ValueError` (`500`).
- Always deploy Composer autoloaders with `--optimize-autoloader --no-dev` in production builds.

---

## 10. Exercises

1. **CoW & Handle Proof:** Write a short PHP 8.5 script proving that modifying a copied array leaves the original unchanged, while modifying a copied object mutates the original instance.
2. **Enum Safety:** Update `run.php` to accept `$argv[1] ?? 'student'` using `UserRole::tryFrom(...)` and print a clean error if an unknown role is passed.
3. **Lab Assignment:** Complete [Lab 02 — Modelling the Campus Domain in Strict PHP 8.5+](../06-laboratory-exercises/lab-02-php85-domain-modeling.md).

---

## 11. Assessment Questions & Answers

**Q1. Why does `OPcache` matter so much for Laravel under PHP-FPM, and what happens during `array_filter()` -> `json_encode()`?**  
> **Answer:** OPcache keeps compiled Zend opcodes in shared memory across requests so PHP-FPM does not re-parse hundreds of Laravel files per HTTP request. Meanwhile, `array_filter()` preserves original hash-table keys; if gaps exist (`[0, 2]`), `json_encode()` serializes the array as a JSON object `{"0":...,"2":...}` unless re-indexed with `array_values()`.

**Q2. Compare `public readonly int $enrolled` vs. `public private(set) int $enrolled` in PHP 8.5.**  
> **Answer:** `readonly` can be initialized only once (typically in `__construct`) and never changed afterward. `public private(set)` allows external code to read `$obj->enrolled` directly while allowing internal methods of the class to update `$this->enrolled++`.

**Q3. Why should Laravel dependencies type-hint an `interface` rather than a `trait`?**  
> **Answer:** Traits are compile-time horizontal code reuse and are not valid runtime types; PHP cannot type-hint a trait, and Laravel's Service Container cannot bind an implementation to a trait via Reflection.

**Q4. Distinguish `\LogicException` from `\DomainException` in backend design.**  
> **Answer:** `\LogicException` indicates a bug or programmer misuse in code (fix the caller), whereas `\DomainException` (a `\RuntimeException` subtype) represents a valid call that violates a runtime business rule (e.g., `CourseFullException`), which an API maps to a client-facing `409`/`422` response.

**Q5. How does Composer resolve `App\Domain\CourseOffering` in production when `-o` (`--optimize-autoloader`) is used?**  
> **Answer:** Instead of probing directories via PSR-4 on disk for every class, `composer dump-autoload -o` pre-generates a flat `autoload_classmap.php` associative array mapping every fully qualified class name directly to its exact file path.

---

## Official References

- [PHP 8.5 Release & Language Reference](https://www.php.net/manual/en/langref.php)
- [PHP Manual — Property Hooks & Asymmetric Visibility](https://www.php.net/manual/en/language.oop5.visibility.php)
- [PHP Manual — SPL Exceptions](https://www.php.net/manual/en/spl.exceptions.php)
- [Composer Documentation — Autoloader Optimization](https://getcomposer.org/doc/articles/autoloader-optimization.md)

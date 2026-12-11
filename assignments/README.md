# Addis Eats API — 10 Progressive Laravel Assignments

A structured set of **10 hands-on backend assignments** built directly around the **`addis-eats-api`** codebase (`Dish`, `Restaurant`, `Order`, `OrderStatus`, `AreasController`, and `routes/api.php`).

Assignments progress from **Beginner → Intermediate → Advanced → Expert** (stopping cleanly at Expert-level Laravel API mastery—without distributed/senior system design).

## Assignment Roadmap

| # | Level | File | Core Focus |
| --- | --- | --- | --- |
| 01 | Beginner | [01-beginner-clean-dishes-pagination.md](./01-beginner-clean-dishes-pagination.md) | Clean `DishController`, strip sensitive logs/debug `echo`, add bounded pagination & safe sorting |
| 02 | Beginner | [02-beginner-restaurant-relations-crud.md](./02-beginner-restaurant-relations-crud.md) | Link `dishes.restaurant_id` FK, enable `HasMany`/`BelongsTo`, build `Restaurant` CRUD |
| 03 | Beginner | [03-beginner-validation-and-error-responses.md](./03-beginner-validation-and-error-responses.md) | `UpdateDishRequest`, `prepareForValidation()`, `204` no-content fix, centralized JSON `404`/`422` |
| 04 | Intermediate | [04-intermediate-model-scopes-for-index.md](./04-intermediate-model-scopes-for-index.md) | Refactor inline `->when(...)` index filters into `Dish` Model Scopes + `IndexDishRequest` |
| 05 | Intermediate | [05-intermediate-thin-controllers-queries-actions.md](./05-intermediate-thin-controllers-queries-actions.md) | Slim `DishController` & `OrderController` using `Queries/` and `Actions/` classes |
| 06 | Intermediate | [06-intermediate-auth-roles-and-policies.md](./06-intermediate-auth-roles-and-policies.md) | Unify Sanctum auth, `UserRole` enum, `DishPolicy`/`OrderPolicy`, and `scopeVisibleTo()` |
| 07 | Advanced | [07-advanced-atomic-orders-and-state-machine.md](./07-advanced-atomic-orders-and-state-machine.md) | Transactional order placement (`lockForUpdate()`), server-side pricing, `OrderStatus` state rules |
| 08 | Advanced | [08-advanced-events-queues-and-webhooks.md](./08-advanced-events-queues-and-webhooks.md) | `ShouldDispatchAfterCommit` events, queued listeners, and idempotent payment webhook handling |
| 09 | Expert | [09-expert-n-plus-one-cache-and-observability.md](./09-expert-n-plus-one-cache-and-observability.md) | `preventLazyLoading()`, SQL query budgets, `Cache::flexible()` + Observer, `X-Request-Id` context |
| 10 | Expert | [10-expert-testing-architecture-and-openapi.md](./10-expert-testing-architecture-and-openapi.md) | Full Pest Feature + Architecture tests, Laravel Pint formatting, live OpenAPI docs (`l5-swagger` / `scramble`) |

## Recommended Workflow per Assignment

1. Read the **Current Gaps in the Repo** section and inspect the linked source files before editing.
2. Complete each **Step-by-Step Task** cleanly using `php artisan make:*` generators and PHP 8.5 explicit types.
3. Run the **Verification** commands (`php artisan test`, `vendor/bin/pint`, `curl`) before moving to the next assignment.

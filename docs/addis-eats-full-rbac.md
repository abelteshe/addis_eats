# Addis Eats --- Enterprise Role-Based Access Control (RBAC)

> **Document type:** Architecture and implementation specification\
> **System:** Addis Eats (`addis-eats-api`)\
> **Backend:** PHP 8.5 (`^8.5`) + Laravel 13 (`^13.17`) + Sanctum (`^4.0`) + Pest (`^5.3`)\
> **Status:** Aligned with current `addis-eats-api` repository baseline (pending Phase 0–1 code migrations)\
> **Audience:** Backend engineers, frontend engineers, QA, DevOps,
> security reviewers\
> **Scope:** Sanctum authentication consolidation, roles, permissions,
> restaurant and branch scope, policies, `ApiResponse` error contract,
> administration, audit, testing, and production operations

------------------------------------------------------------------------

## 1. Purpose

This document defines the complete authorization architecture for Addis
Eats. It is intended to guide implementation of a centralized, testable,
multi-restaurant authorization subsystem.

The system must answer four separate questions:

1.  **Identity:** Who is making the request?
2.  **Capability:** What actions is the user permitted to perform?
3.  **Scope:** Which platform, restaurant, branch, customer, order, or
    other records may the user access?
4.  **Governance:** Who may grant, revoke, review, and audit access?

These concerns must not be collapsed into a single role check.

### 1.1 Goals

-   Support platform-wide and restaurant-specific roles.
-   Allow one user to hold different roles in different restaurants.
-   Support multiple branches per restaurant and branch-restricted
    staff.
-   Enforce authorization on every protected backend operation.
-   Prevent cross-restaurant and cross-branch data access.
-   Prevent privilege escalation through role assignment.
-   Provide auditable access changes and sensitive actions.
-   Keep authorization rules centralized and testable.
-   Support web, mobile, and API clients consistently.
-   Allow future growth without scattering role-name checks throughout
    the codebase.

### 1.2 Non-goals

RBAC does not replace:

-   Authentication.
-   Business workflow validation.
-   Ownership and tenant scoping.
-   Payment-provider verification.
-   Fraud detection.
-   Approval workflows.
-   Database integrity constraints.
-   Rate limiting or abuse prevention.

A user having a permission does not mean every business operation is
valid. For example, `orders.cancel` does not override order-state rules,
payment settlement rules, or cancellation deadlines.

------------------------------------------------------------------------

## 2. Architecture decisions

  -----------------------------------------------------------------------
  Concern                             Decision
  ----------------------------------- -----------------------------------
  Framework                           Laravel 13 (`^13.17`) on PHP 8.5

  Authentication                      Consolidate on `laravel/sanctum`
                                      (`auth:sanctum`) and remove orphaned
                                      JWT configuration

  RBAC package                        `spatie/laravel-permission` (to be
                                      installed after Phase 0 checks)

  Permission checks                   Laravel Gate / `can()` and Spatie
                                      permission APIs

  Record authorization                Laravel Policies (`DishPolicy`,
                                      `OrderPolicy`, `RestaurantPolicy`,
                                      etc.)

  Restaurant roles                    Spatie Teams scoped to `restaurant_id`

  Branch authorization                Explicit branch memberships and
                                      Policies (Phase 2+)

  Middleware & exceptions             Laravel 13 `bootstrap/app.php`
                                      (`withMiddleware`, `withExceptions`)

  Tenant data isolation               Tenant-scoped queries, policies,
                                      and database constraints

  Audit                               Append-only security and business
                                      audit records

  Tests                               Pest v5 (`^5.3`) feature, policy,
                                      architecture, and concurrency tests

  API contract                        `/api/v1/*` routes returning
                                      `App\Http\Responses\ApiResponse`
                                      with consistent `401`, `403`, `404`,
                                      `409`, and `422` JSON behavior

  Frontend authorization              UI hints only; never a security
                                      boundary
  -----------------------------------------------------------------------

### 2.1 Core rule

Use roles to bundle permissions. Use permissions to express
capabilities. Use policies and scoped queries to enforce access to
particular records.

Prefer:

``` php
$user->can('orders.update_status');
```

Avoid:

``` php
$user->hasRole('restaurant_manager');
```

Role checks are appropriate only for narrowly defined platform
governance decisions, such as identifying a global `super_admin`.
Business authorization should generally use permissions and policies.

### 2.2 Package and Laravel version compatibility

Before installation, inspect the actual Laravel and PHP versions in the
project and select a compatible Spatie package release. Do not blindly
install a version from this document. Check the package's official
compatibility matrix and documentation.

Official documentation:

-   https://spatie.be/docs/laravel-permission
-   https://spatie.be/docs/laravel-permission/advanced-usage/teams-permissions
-   https://laravel.com/docs/authorization
-   https://laravel.com/docs/sanctum

### 2.3 Current `addis-eats-api` codebase compatibility findings

Reviewing this specification against the current repository surfaced the following concrete mismatches that must be addressed before or during Phase 1:

1. **Orphaned JWT vs. Sanctum split:** `composer.json` installs `laravel/sanctum` (`^4.0`) and does **not** install `php-open-source-saver/jwt-auth`, yet `config/auth.php` configures `'api' => ['driver' => 'jwt']`, `app/Models/User.php` implements `JWTSubject`, `app/Http/Controllers/Api/JwtAuthController.php` uses `auth('api')` / `JWTException`, and `routes/api.php` mixes `auth:sanctum`, `auth:api`, and unprotected `Route::apiResource('dishes', DishController::class)`. Standardize API authentication on **`auth:sanctum`** and align `config/auth.php` + `config/sanctum.php` (`'guard' => ['web']`).
2. **Legacy `users.role`, mass-assignment exposure, and wrong Enum import:** `0001_01_01_000000_create_users_table.php` defines `users.role` (`default('Customer')`), and `app/Models/User.php` exposes `'role'` inside `#[Fillable(['name', 'email', 'password', 'role'])]`. Meanwhile, `app/Providers/AppServiceProvider.php` imports `Laravel\Mcp\Enums\Role` (`$user->role === Role::Manager`) for `Gate::define('manage-menu', ...)` and references `App\Models\Order` in `Gate::define('cancel-order', ...)`. Remove `'role'` from `#[Fillable]` immediately, remove the `Laravel\Mcp\Enums\Role` import, and migrate existing `users.role` values into Spatie roles before removing the legacy column.
3. **Middleware & exception handler conflicts in `bootstrap/app.php`:** `bootstrap/app.php` registers **two** chained `->withExceptions(...)` closures, and the second catches `Throwable $e` directly into a `500 server_error` JSON response via `ApiResponse::error(...)`. Unless `AuthenticationException` (`401`), `AuthorizationException` / `AccessDeniedHttpException` (`403`), and `HttpExceptionInterface` are rendered explicitly **before** the fallback `Throwable` handler, RBAC denials return `500` instead of `401`/`403`.
4. **Domain model alignment (`Dish` vs. `MenuItem` & unbuilt tables):** Currently only `User`, `Restaurant` (`id`, `name`, `phone`), `Dish` (`name`, `restaurant` string, `price`, `is_fasting`, `area` — no `restaurant_id` FK yet), and `App\Enum\OrderStatus` (`Placed`, `Preparing`, `OnTheWay`, `Delivered`) exist. `Order` (`database/factories/OrderFactory.php` exists without `App\Models\Order` or migration), `Branch`, `RestaurantMembership`, `BranchMembership`, `Payment`, and `Delivery` must be created in migrations/models before referencing them in policies or team scopes.
5. **Versioned routes and `ApiResponse` envelope:** Existing API routes live under `Route::prefix('v1')->name('v1.')` in `routes/api.php`, and controllers return `App\Http\Responses\ApiResponse` (`data`/`meta` or `error: {code, msg, meta}`). All RBAC endpoints and responses in this specification use `/api/v1/*` and `ApiResponse`.
6. **Missing RBAC dependency:** `spatie/laravel-permission` is not yet installed in `composer.json` and must be resolved against PHP `^8.5` and Laravel `^13.17`.

------------------------------------------------------------------------

## 3. Authorization domains

Addis Eats has three principal authorization domains.

### 3.1 Platform domain

Platform users administer the overall marketplace and platform
operations. Their roles are global and must not depend on a currently
selected restaurant.

Examples:

-   Platform administration.
-   Restaurant onboarding and approval.
-   Platform-wide support.
-   Delivery operations.
-   Platform finance and commissions.
-   Content and promotion governance.
-   Compliance and audit.

### 3.2 Restaurant domain

Restaurant users operate one or more restaurants. Their roles are scoped
to a specific restaurant.

Examples:

-   Restaurant owner.
-   Restaurant manager.
-   Branch manager.
-   Cashier.
-   Kitchen manager.
-   Kitchen staff.
-   Menu manager.
-   Inventory manager.

The same person may be a manager in Restaurant A and a cashier in
Restaurant B.

### 3.3 Customer domain

Customers access their own customer-facing resources. Customer ownership
must be enforced through policies and query scopes, not merely through a
`customer` role.

A customer may also have a restaurant membership. Do not create
duplicate user accounts just because a person has multiple relationships
with the platform.

### 3.4 Delivery domain

Delivery operations may be platform-managed or partner-managed. The
design must distinguish:

-   Platform delivery manager.
-   Dispatcher.
-   Fleet manager.
-   Rider.
-   Delivery partner administrator, if supported.

A rider should normally access only assigned deliveries and the minimum
customer/order information needed to complete them.

------------------------------------------------------------------------

## 4. Role catalog

Roles are templates for grouping permissions. The role catalog below is
a recommended starting point; confirm actual business responsibilities
before seeding production roles.

### 4.1 Global platform roles

  -----------------------------------------------------------------------
  Role key                            Purpose
  ----------------------------------- -----------------------------------
  `super_admin`                       Break-glass, highly restricted
                                      platform-wide administration

  `platform_admin`                    Routine platform administration
                                      within granted permissions

  `operations_manager`                Marketplace and restaurant
                                      operations

  `restaurant_onboarding_agent`       Restaurant application review and
                                      onboarding

  `support_agent`                     Customer and restaurant support

  `finance_manager`                   Platform finance and settlement
                                      operations

  `delivery_operations_manager`       Platform delivery oversight

  `content_manager`                   Platform content and campaign
                                      management

  `compliance_officer`                Compliance reviews and controlled
                                      account actions

  `auditor`                           Read-only access to approved audit
                                      and reporting data
  -----------------------------------------------------------------------

### 4.2 Restaurant roles

  Role key                  Purpose
  ------------------------- --------------------------------------------------------
  `restaurant_owner`        Owns and governs a restaurant account
  `restaurant_manager`      Runs restaurant-wide operations
  `branch_manager`          Manages assigned branch or branches
  `restaurant_supervisor`   Supervises assigned operational activities
  `cashier`                 Handles permitted order and payment-counter operations
  `kitchen_manager`         Manages kitchen workflow and kitchen staff
  `kitchen_staff`           Processes assigned kitchen work
  `menu_manager`            Maintains menu, availability, and food information
  `inventory_manager`       Manages stock and inventory operations

### 4.3 Delivery roles

  Role key             Purpose
  -------------------- --------------------------------------------
  `delivery_manager`   Manages an authorized delivery operation
  `dispatcher`         Assigns and monitors deliveries
  `fleet_manager`      Manages vehicles and fleet records
  `delivery_rider`     Completes deliveries assigned to the rider

### 4.4 Customer roles

  -----------------------------------------------------------------------
  Role key                            Purpose
  ----------------------------------- -----------------------------------
  `customer`                          Customer-facing capabilities

  `corporate_customer_admin`          Manages an approved corporate
                                      customer account

  `corporate_customer_member`         Places orders within corporate
                                      policy
  -----------------------------------------------------------------------

### 4.5 System roles versus custom roles

-   System roles are seeded and protected from accidental deletion.
-   Custom roles may be created by authorized administrators within
    their scope.
-   Custom roles cannot grant permissions beyond the creator's delegated
    authority.
-   System role keys are stable identifiers; display names and
    descriptions may be localized.
-   Never rely on display names for authorization.

------------------------------------------------------------------------

## 5. Permission model

### 5.1 Naming convention

Use lowercase `module.action` permission names.

Examples:

``` text
dashboard.view
orders.view
orders.create
orders.update
orders.cancel
orders.update_status
orders.refund
```

Permission names should describe a business capability, not a UI page or
job title.

Avoid broad permissions such as:

``` text
admin.all
everything.manage
orders.access_everything
```

### 5.2 Permission catalog

The following is a baseline catalog. Add or remove permissions after
reviewing the actual Addis Eats modules and workflows.

#### Dashboard

``` text
dashboard.view
dashboard.view_platform
dashboard.view_restaurant
dashboard.view_branch
```

#### Users and access administration

``` text
users.view
users.view_platform
users.view_restaurant
users.create
users.update
users.deactivate
users.invite
users.assign_roles
users.revoke_roles
users.view_effective_permissions
access.roles.view
access.roles.create
access.roles.update
access.roles.delete
access.roles.assign_permissions
access.permissions.view
access.memberships.view
access.memberships.manage
access.branch_memberships.manage
```

#### Restaurants

``` text
restaurants.view
restaurants.view_all
restaurants.create
restaurants.update
restaurants.submit
restaurants.approve
restaurants.reject
restaurants.suspend
restaurants.reactivate
restaurants.archive
restaurants.manage_ownership
```

#### Branches

``` text
branches.view
branches.create
branches.update
branches.activate
branches.deactivate
branches.archive
```

#### Menu, dishes, and catalog

In the current codebase, menu items are modeled as `App\Models\Dish` (`dishes` table). Align `dishes.*` permissions with `DishController` / `DishPolicy`, and reserve `categories.*` or `products.*` only if introduced later:

``` text
dishes.view
dishes.create
dishes.update
dishes.delete
dishes.publish
dishes.manage_availability
dishes.manage_prices
dishes.manage_images
menu.view
menu.create
menu.update
menu.delete
menu.publish
menu.unpublish
categories.view
categories.create
categories.update
categories.delete
```

#### Orders

``` text
orders.view
orders.view_all
orders.view_assigned
orders.create
orders.update
orders.update_status
orders.accept
orders.reject
orders.cancel
orders.assign
orders.export
```

#### Kitchen

``` text
kitchen.view
kitchen.manage
kitchen.view_queue
kitchen.accept_item
kitchen.start_preparation
kitchen.mark_ready
kitchen.update_notes
```

#### Delivery

``` text
delivery.view
delivery.view_all
delivery.view_assigned
delivery.assign
delivery.reassign
delivery.track
delivery.update_status
delivery.cancel
delivery.manage_zones
delivery.manage_fees
```

#### Riders and fleet

``` text
riders.view
riders.create
riders.update
riders.activate
riders.suspend
riders.assign
fleet.view
fleet.create
fleet.update
fleet.delete
fleet.assign_vehicle
```

#### Customers and support

``` text
customers.view
customers.update
customers.suspend
customers.reactivate
support.view
support.create_case
support.update_case
support.resolve_case
support.issue_credit
```

#### Payments and finance

``` text
payments.view
payments.verify
payments.refund
payments.export
finance.view
finance.view_platform
finance.view_restaurant
finance.manage_transactions
finance.manage_commissions
finance.manage_settlements
finance.approve_settlements
finance.export
```

#### Inventory

``` text
inventory.view
inventory.create
inventory.update
inventory.delete
inventory.adjust_stock
inventory.transfer_stock
inventory.manage_suppliers
inventory.view_reports
```

#### Promotions and reviews

``` text
promotions.view
promotions.create
promotions.update
promotions.delete
promotions.approve
promotions.publish
reviews.view
reviews.moderate
reviews.hide
reviews.respond
```

#### Reports and settings

``` text
reports.view
reports.view_platform
reports.view_restaurant
reports.view_branch
reports.export
settings.view
settings.update
settings.manage_integrations
audit_logs.view
audit_logs.export
```

### 5.3 Permission granularity rules

-   Separate read and write capabilities.
-   Separate approval from creation or editing.
-   Separate refunds from payment viewing.
-   Separate assignment from status updates.
-   Separate platform-wide access from restaurant-scoped access.
-   Avoid giving delete permissions when archive/deactivate is
    sufficient.
-   Do not use a wildcard permission as a substitute for a reviewed
    permission catalog.
-   Avoid direct user permissions except for documented, time-bound
    exceptions.

------------------------------------------------------------------------

## 6. Role-permission matrix

This matrix is a policy baseline, not a substitute for the exact
permission catalog. Final assignments must be implemented as explicit
permission lists.

Legend:

-   **Full:** all approved capabilities in the module.
-   **Limited:** only selected operational capabilities.
-   **Read:** read-only access.
-   **---:** no default access.

  -----------------------------------------------------------------------------------------------
  Module           Platform   Ops       Owner        Restaurant   Branch     Cashier   Kitchen
                   admin      manager                manager      manager              staff
  ---------------- ---------- --------- ------------ ------------ ---------- --------- ----------
  Platform         Full       Full      ---          ---          ---        ---       ---
  dashboard                                                                            

  Restaurant       ---        Read      Full         Full         Limited    Limited   Limited
  dashboard                                                                            

  User             Full       Limited   Limited      Limited      Limited    ---       ---
  administration                                                                       

  Restaurants      Full       Full      Own          Own read     Assigned   ---       ---
                                                                  read                 

  Branches         Full       Read      Full         Limited      Assigned   ---       ---

  Menu             Full       Read      Full         Full         Limited    Read      Read

  Orders           Full       Full      Full         Full         Limited    Limited   Assigned

  Kitchen          Full       Limited   Full         Full         Limited    ---       Limited

  Delivery         Full       Full      Read         Limited      Limited    ---       ---

  Payments         Full       Limited   Limited      Limited      Limited    Limited   ---

  Finance          Full       Read      Limited      Read         ---        ---       ---

  Inventory        Full       Read      Full         Full         Limited    ---       Limited

  Reports          Full       Full      Full         Limited      Limited    ---       ---

  Settings         Full       Limited   Full         Limited      ---        ---       ---

  Audit logs       Full       Limited   Own          Limited      ---        ---       ---
                                        restaurant                                     
  -----------------------------------------------------------------------------------------------

### 6.1 Important restrictions

-   A restaurant owner does not automatically receive platform
    permissions.
-   A restaurant manager does not automatically receive owner or
    ownership-transfer permissions.
-   A branch manager is restricted to assigned branches.
-   A cashier does not receive refund permission by default.
-   Kitchen staff do not receive payment, finance, or user-management
    permissions.
-   A rider does not receive unrestricted order or customer browsing.
-   Platform administrators receive only the capabilities assigned to
    their platform role, except the deliberately controlled break-glass
    Super Admin path.

------------------------------------------------------------------------

## 7. Data model

### 7.1 Identity & legacy column migration

Use the central `users` table (`0001_01_01_000000_create_users_table.php`). Because the current `users` migration already defines a legacy string column `role` (`default('Customer')`):

-   Immediately remove `'role'` from `#[Fillable(...)]` on `App\Models\User` so users cannot self-assign privileged roles during registration or profile updates.
-   During Phase 1–2 seeding/migration, map existing non-null `users.role` values (for example `'Customer'` -> `customer`) into Spatie `model_has_roles`.
-   Do not add new authorization checks against the legacy `users.role` column; drop it cleanly in a follow-up migration once all Gates, Policies, and tests run on Spatie permissions.

### 7.1a Existing core tables prerequisites (`restaurants`, `dishes`, `orders`)

Before enforcing restaurant-scoped RBAC:

-   Expand `restaurants` (currently only `id`, `name`, `phone`) with `status`, `is_active`, and audit/ownership timestamps as needed.
-   Migrate `dishes` to reference `restaurant_id` (`foreignId()->constrained()->nullOnDelete()` or `cascadeOnDelete()`) instead of relying solely on the legacy nullable `restaurant` string column.
-   Create `orders` (using `App\Enum\OrderStatus`) and `order_items` tables plus `App\Models\Order` (currently only `database/factories/OrderFactory.php` exists).
-   Add `branches` only when multi-branch rollout begins.

### 7.2 Restaurant membership

A membership represents a user's relationship with a restaurant. It is
not itself a role.

Suggested columns:

  -----------------------------------------------------------------------
  Column                  Type                    Notes
  ----------------------- ----------------------- -----------------------
  `id`                    bigint                  Primary key

  `restaurant_id`         FK                      Restaurant

  `user_id`               FK                      User

  `status`                string/enum             invited, pending,
                                                  active, suspended,
                                                  revoked

  `invited_by`            nullable FK             Inviting user

  `joined_at`             nullable timestamp      Activation time

  `revoked_at`            nullable timestamp      Revocation time

  `created_at`,           timestamps              Standard
  `updated_at`                                    
  -----------------------------------------------------------------------

Recommended uniqueness: `(restaurant_id, user_id)` if a user can have
only one current membership record per restaurant. If membership history
must be retained as separate records, use a separate history table and
enforce one active membership with an appropriate database constraint.

### 7.3 Branch membership

A branch membership associates a restaurant membership with a branch.

Suggested columns:

-   `id`
-   `branch_id`
-   `restaurant_membership_id`
-   `status`
-   `assigned_by`
-   `created_at`
-   `updated_at`

Enforce that the branch and restaurant membership belong to the same
restaurant. Use a composite foreign key where supported, or enforce the
invariant transactionally and with database constraints/triggers where
appropriate.

### 7.4 Spatie tables

Spatie Laravel Permission creates and manages its standard tables,
including:

-   `roles`
-   `permissions`
-   `model_has_roles`
-   `model_has_permissions`
-   `role_has_permissions`

With Teams enabled, the configured team foreign key is included in the
relevant pivots. For Addis Eats, the team dimension is the
**restaurant**, not the branch.

Do not create duplicate role and permission tables.

### 7.5 Audit data

Use a dedicated audit/event store or a carefully configured activity-log
solution. Audit records should include:

-   Actor user ID.
-   Action/event name.
-   Subject type and ID.
-   Restaurant ID, where applicable.
-   Branch ID, where applicable.
-   Request/correlation ID.
-   Timestamp.
-   Outcome (success/denied/failure).
-   Before/after diff for access changes, with sensitive values
    excluded.
-   Source metadata needed for investigations, subject to privacy and
    retention policy.

Do not log passwords, bearer tokens, secrets, full payment credentials,
or unnecessary personal data.

------------------------------------------------------------------------

## 8. Spatie Teams configuration

### 8.1 Installation

Inspect the project first:

``` bash
php artisan --version
php -v
composer show laravel/framework
composer show laravel/sanctum
```

Current project baseline: PHP `8.5.x`, Laravel `13.x`, and Sanctum `4.x` (`spatie/laravel-permission` is not yet installed). Install a release of `spatie/laravel-permission` whose constraints explicitly support PHP `8.5` and Laravel `13`:

``` bash
composer require spatie/laravel-permission --no-interaction
```

Publish configuration and migrations using the current package
documentation:

``` bash
php artisan vendor:publish \
  --provider="Spatie\Permission\PermissionServiceProvider"
```

Enable Teams in `config/permission.php`:

``` php
'teams' => true,

'team_foreign_key' => 'restaurant_id',
```

If the package has already been installed and its migration already
executed, follow the official Teams upgrade procedure. Do not run an
upgrade command blindly on production. Back up the database, inspect the
generated migration, test it in staging, and verify existing role
assignments.

### 8.2 User model

Keep the project's PHP 8.5 attribute conventions (`#[Fillable]`, `#[Hidden]`), Sanctum `HasApiTokens`, `HasFactory`, and `Notifiable` traits, remove the legacy `'role'` fillable attribute and orphaned `JWTSubject` interface (once API auth is consolidated on Sanctum), and add `HasRoles`:

``` php
<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    // Matches config/sanctum.php ('guard' => ['web']).
    protected string $guard_name = 'web';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function restaurantMemberships(): HasMany
    {
        return $this->hasMany(RestaurantMembership::class);
    }
}
```

`config/sanctum.php` already configures `'guard' => ['web']`. Sanctum authenticates API bearer tokens seamlessly against the `'web'` guard name without requiring a separate `'sanctum'` permission guard. Also align `config/auth.php` (`guards.api`) so it does not point at an uninstalled `'jwt'` driver.

### 8.3 Team context

The active restaurant context must be established from a trusted,
validated route/resource context and an active membership. Never trust a
client-supplied team ID by itself.

Register a request-scoped binding in `App\Providers\AppServiceProvider`:

``` php
interface RestaurantContext
{
    public function id(): ?int;

    public function set(?int $restaurantId): void;

    public function clear(): void;
}
```

Use Laravel's `$this->app->scoped(RestaurantContext::class, ...)` container binding rather than mutable static state so concurrent requests or Octane/queue workers never leak context. Spatie exposes `getPermissionsTeamId()` and `setPermissionsTeamId()`; always restore the previous value and call `$user->unsetRelation('roles')->unsetRelation('permissions')` when switching context. Review the exact API for the installed package version.

### 8.4 Middleware order (Laravel 13 `bootstrap/app.php`)

In Laravel 13, middleware aliases and execution priority live in `bootstrap/app.php` inside `->withMiddleware(function (Middleware $middleware): void { ... })` (there is no `app/Http/Kernel.php`):

``` php
$middleware->alias([
    'addis'              => \App\Http\Middleware\AddisMiddleware::class,
    'restaurant.context' => \App\Http\Middleware\ResolveRestaurantContext::class,
    'role'               => \Spatie\Permission\Middleware\RoleMiddleware::class,
    'permission'         => \Spatie\Permission\Middleware\PermissionMiddleware::class,
    'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
]);
```

The safe execution order for restaurant-scoped API routes is:

1.  Authenticate the user (`auth:sanctum`).
2.  Resolve and validate the route-bound `{restaurant}` model (`SubstituteBindings`).
3.  Verify active membership and set the Spatie team context (`restaurant.context`).
4.  Run `permission:...` middleware and Laravel Policies (`can:...` / `Gate::authorize()`).
5.  Execute the controller.
6.  Clear/restore context in a `finally` block.

Ensure `ResolveRestaurantContext` runs **after** `SubstituteBindings` (so `$request->route('restaurant')` is resolved) and **before** `Authorize` / `permission` middleware (using `$middleware->prependToPriorityList(...)` / `$middleware->priority(...)` in `bootstrap/app.php`).

### 8.5 Long-running workers

For Octane, RoadRunner, Swoole, queue workers, and other long-lived
processes:

-   Never allow a team ID to persist into another request/job.
-   Set context explicitly for every job that needs it.
-   Clear context in `finally`.
-   Clear loaded role and permission relations when switching users or
    teams.
-   Add tests that simulate consecutive requests/jobs for different
    restaurants.
-   Do not assume PHP process termination will clean up state between
    requests.

------------------------------------------------------------------------

## 9. Restaurant and branch access

### 9.1 Restaurant membership middleware

The middleware must:

-   Require an authenticated user.
-   Resolve the restaurant from a trusted route-bound model.
-   Confirm the restaurant is active and available.
-   Find an active membership for the authenticated user.
-   Deny suspended, revoked, expired, or pending memberships.
-   Set the Spatie team context.
-   Clear/restore context after the request.

Conceptual pseudocode:

``` php
public function handle($request, Closure $next)
{
    $user = $request->user();
    abort_unless($user, 401);

    $restaurant = $request->route('restaurant');
    abort_unless($restaurant instanceof Restaurant, 404);

    $membership = $user->restaurantMemberships()
        ->where('restaurant_id', $restaurant->id)
        ->where('status', 'active')
        ->whereNull('revoked_at')
        ->first();

    abort_unless($membership, 403);

    $previousTeamId = getPermissionsTeamId();

    try {
        setPermissionsTeamId($restaurant->id);

        $user->unsetRelation('roles')
            ->unsetRelation('permissions');

        return $next($request);
    } finally {
        setPermissionsTeamId($previousTeamId);

        $user->unsetRelation('roles')
            ->unsetRelation('permissions');
    }
}
```

This is illustrative, not a drop-in universal implementation. Adapt it
to the installed Spatie version, route binding, dependency injection,
and long-running runtime. Prefer a dedicated context service and scoped
lifecycle management.

### 9.2 Branch authorization

Spatie Teams is configured at restaurant scope. It does not
automatically enforce branch-level access.

Branch access must be checked independently:

-   The branch belongs to the active restaurant.
-   The user's restaurant membership is active.
-   The user has an active branch membership, unless their restaurant
    role explicitly grants restaurant-wide access.
-   The requested action is permitted.
-   The record belongs to the authorized branch.

Do not infer branch access from the existence of a restaurant role
alone.

### 9.3 Data scoping

Always scope database queries before returning records:

``` php
Order::query()
    ->where('restaurant_id', $restaurant->id)
    ->where('branch_id', $branch->id);
```

Use dedicated query scopes, repositories, or tenant-aware services to
make this consistent.

Policies are an additional layer; they do not replace tenant-scoped
queries.

------------------------------------------------------------------------

## 10. Policies and Gates

Remove the temporary `Gate::define('manage-menu', ...)` (which currently uses `Laravel\Mcp\Enums\Role::Manager`) and `Gate::define('cancel-order', ...)` definitions from `app/Providers/AppServiceProvider.php`, and replace them with dedicated Model Policies once each backing model and migration exist:

``` bash
# Immediate / Phase 1–2 models (after Order model/migration is added):
php artisan make:policy RestaurantPolicy --model=Restaurant --no-interaction
php artisan make:policy DishPolicy --model=Dish --no-interaction
php artisan make:policy OrderPolicy --model=Order --no-interaction

# Phase 2+ expansion models (create migrations/models first):
php artisan make:policy BranchPolicy --model=Branch --no-interaction
php artisan make:policy PaymentPolicy --model=Payment --no-interaction
php artisan make:policy DeliveryPolicy --model=Delivery --no-interaction
```

### 10.1 Example OrderPolicy (aligned with `App\Enum\OrderStatus`)

``` php
<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\RestaurantContext;
use App\Enum\OrderStatus;
use App\Models\Order;
use App\Models\User;

final class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        if ($order->user_id === $user->id) {
            return true;
        }

        return $user->can('orders.view')
            && $this->belongsToActiveRestaurant($order);
    }

    public function updateStatus(User $user, Order $order, OrderStatus $nextStatus): bool
    {
        return $user->can('orders.update_status')
            && $this->belongsToActiveRestaurant($order)
            && $order->status->canTransitionTo($nextStatus);
    }

    public function cancel(User $user, Order $order): bool
    {
        return $order->status === OrderStatus::Placed
            && (
                $order->user_id === $user->id
                || ($user->can('orders.cancel') && $this->belongsToActiveRestaurant($order))
            );
    }

    private function belongsToActiveRestaurant(Order $order): bool
    {
        return $order->restaurant_id === app(RestaurantContext::class)->id();
    }
}
```

Implement `canTransitionTo(self $next): bool` directly on `App\Enum\OrderStatus` (`Placed -> Preparing -> OnTheWay -> Delivered`) so status transition rules stay explicit and testable.

### 10.2 Policy responsibilities

Policies should check:

-   Required permission.
-   Restaurant ownership.
-   Branch membership or restaurant-wide scope.
-   Resource assignment (for example, rider-to-delivery).
-   Resource state and allowed transitions.
-   Any additional domain-level restriction.

### 10.3 Gates

Use Gates for application-wide abilities that do not map naturally to a
model, such as platform-level dashboard access. Use policies for
model/resource operations.

### 10.4 Super Admin bypass

A global `Gate::before` bypass is powerful and can accidentally override
policies. If used:

-   Check only a genuine global Super Admin assignment.
-   Do not treat a restaurant-scoped role named `super_admin` as global.
-   Keep the number of Super Admin accounts minimal.
-   Require strong authentication and MFA where available.
-   Audit every privileged action.
-   Do not bypass critical domain invariants, tenant integrity, payment
    verification, or safety checks.
-   Test policy behavior with and without the bypass.

A safer design is to centralize platform-wide privileges in a dedicated,
explicitly reviewed global-role service.

------------------------------------------------------------------------

## 11. Role assignment and privilege-escalation prevention

Never expose unrestricted `assignRole()`, `syncRoles()`,
`givePermissionTo()`, or `syncPermissions()` through user-controlled
request payloads.

Implement a `RoleAssignmentService` that:

1.  Authenticates the acting user.
2.  Checks the appropriate role-assignment permission.
3.  Confirms the target user is in the same authorized scope.
4.  Confirms the target role is available in that scope.
5.  Confirms the acting user may delegate every permission contained in
    the role.
6.  Prevents assignment of protected system roles.
7.  Confirms membership is active or follows the approved invitation
    workflow.
8.  Performs the change in a database transaction.
9.  Writes an audit event.
10. Invalidates relevant permission caches and loaded relations.

### 11.1 Delegation rule

A manager must not be able to assign a role that grants capabilities
they are not authorized to delegate.

At minimum:

``` text
permissions(target_role)
    must be a subset of
permissions(actor may delegate in current scope)
```

For especially sensitive permissions, require a separate approval or
reserve assignment to platform governance.

### 11.2 Ownership

Restaurant ownership transfer is a business-critical workflow, not a
normal role assignment. It should require:

-   Explicit transfer request.
-   Verification of current owner authority.
-   Verification/acceptance by the new owner.
-   Transactional ownership update.
-   Revocation or adjustment of prior access.
-   Audit record and notifications.
-   Additional platform review if required by policy.

------------------------------------------------------------------------

## 12. API design

All routes below live inside `routes/api.php` under the project's existing `Route::prefix('v1')->name('v1.')` group (`auth:sanctum`) and return JSON formatted by `App\Http\Responses\ApiResponse`.

### 12.1 Platform authorization endpoints

``` text
GET    /api/v1/platform/roles
POST   /api/v1/platform/roles
GET    /api/v1/platform/roles/{role}
PUT    /api/v1/platform/roles/{role}
DELETE /api/v1/platform/roles/{role}

GET    /api/v1/platform/permissions
GET    /api/v1/platform/users/{user}/effective-permissions
GET    /api/v1/platform/audit-logs
```

### 12.2 Restaurant authorization endpoints

``` text
GET    /api/v1/restaurants/{restaurant}/members
POST   /api/v1/restaurants/{restaurant}/members/invitations
PATCH  /api/v1/restaurants/{restaurant}/members/{membership}

GET    /api/v1/restaurants/{restaurant}/roles
POST   /api/v1/restaurants/{restaurant}/roles
PUT    /api/v1/restaurants/{restaurant}/roles/{role}
DELETE /api/v1/restaurants/{restaurant}/roles/{role}

PUT    /api/v1/restaurants/{restaurant}/members/{membership}/roles
DELETE /api/v1/restaurants/{restaurant}/members/{membership}/roles/{role}

GET    /api/v1/restaurants/{restaurant}/branches/{branch}/members
PUT    /api/v1/restaurants/{restaurant}/branches/{branch}/members/{membership}
```

### 12.3 Effective permissions endpoint

A frontend may need to know the current user's capabilities:

``` text
GET /api/v1/me/authorization
```

Example response wrapped via `ApiResponse::ok(...)`:

``` json
{
  "data": {
    "user_id": 123,
    "scope": {
      "type": "restaurant",
      "restaurant_id": 101,
      "branch_ids": [1001, 1002]
    },
    "roles": ["restaurant_manager"],
    "permissions": [
      "dashboard.view",
      "orders.view",
      "orders.update_status",
      "dishes.view",
      "dishes.update"
    ]
  }
}
```

Return only the current authenticated user's effective permissions and
scope. Do not expose other users' permission details without an explicit
administrative authorization.

### 12.4 HTTP status behavior & `bootstrap/app.php` exception alignment

  Status   `ApiResponse::error` code    Meaning
  -------- ---------------------------- -----------------------------------------------
  401      `unauthenticated`            Not authenticated
  403      `forbidden`                  Authenticated but not authorized
  404      `not_found`                  Resource does not exist or is concealed
  409      `conflict`                   Incompatible membership, role, or order state
  422      `validation_failed`          Validation failure (`errors` in `meta`)

Merge the two `->withExceptions(...)` blocks currently in `bootstrap/app.php` into one closure, and render `AuthenticationException` (`401`) and `AuthorizationException` / `AccessDeniedHttpException` (`403`) **before** the fallback `Throwable` `500` handler so RBAC denials are never converted into `500 server_error`:

``` php
$exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
    return ApiResponse::error('unauthenticated', 'Authentication is required.', 401);
});

$exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, Request $request) {
    return ApiResponse::error('forbidden', $e->getMessage() ?: 'This action is unauthorized.', 403);
});
```

Choose and document a consistent policy for hiding cross-tenant resource
existence. Do not leak whether another restaurant's record exists.

------------------------------------------------------------------------

## 13. Frontend integration

The frontend may use the authorization response to:

-   Hide unavailable navigation items.
-   Hide action buttons.
-   Disable controls.
-   Display the active restaurant and branch context.
-   Display the user's roles and access scope.
-   Show a clear access-denied state.

Example conceptual helper:

``` ts
function can(
  permissions: string[],
  permission: string
): boolean {
  return permissions.includes(permission);
}
```

Usage:

``` ts
if (can(auth.permissions, 'orders.update_status')) {
  // Render the status action.
}
```

Important:

-   Frontend checks are usability features only.
-   Every API request must be authorized by the backend.
-   Never trust role names or permission arrays sent by the browser.
-   Refresh authorization state after role changes, membership changes,
    or restaurant switching.
-   Do not cache authorization indefinitely.
-   Treat a 403 response as authoritative even if the UI displayed the
    action.

------------------------------------------------------------------------

## 14. Administration UI requirements

Build a centralized Authorization Management area for platform
administrators and a restricted access-management area for restaurant
administrators.

### 14.1 Screens

  Screen                  Capabilities
  ----------------------- -------------------------------------------------
  Role list               Search, filter, scope, system/custom status
  Role details            Name, description, scope, assigned users
  Role editor             Create and update custom roles
  Permission matrix       Assign permissions grouped by module
  User access             View roles and effective permissions
  Membership management   Invite, activate, suspend, revoke
  Branch assignments      Assign staff to authorized branches
  Access review           Identify stale or excessive access
  Audit history           Search role, permission, and membership changes

### 14.2 Permission matrix behavior

-   Group permissions by module.
-   Show descriptions for sensitive permissions.
-   Support individual selection and module-level selection.
-   Clearly distinguish platform and restaurant scope.
-   Identify protected system roles.
-   Prevent selecting permissions the acting administrator cannot
    delegate.
-   Require confirmation for sensitive changes.
-   Show the resulting effective permission set before saving.
-   Record who changed the role and when.

### 14.3 Role lifecycle

Recommended lifecycle:

``` text
Draft -> Active -> Deprecated -> Archived
```

A role in use must not be hard-deleted. Prefer deprecation and
controlled migration to a replacement role.

------------------------------------------------------------------------

## 15. Audit, monitoring, and access review

### 15.1 Events to audit

-   Role created, updated, deprecated, or archived.
-   Permission added to or removed from a role.
-   Role assigned or revoked.
-   Membership invited, activated, suspended, or revoked.
-   Branch membership granted or revoked.
-   Ownership transfer initiated or completed.
-   Privileged action attempted or denied.
-   Refund, settlement, commission, and other sensitive financial
    actions.
-   Super Admin access and actions.
-   Failed privilege-escalation attempts.

### 15.2 Audit design

Use append-only audit records with:

-   Actor.
-   Subject.
-   Action.
-   Scope.
-   Timestamp.
-   Outcome.
-   Request ID.
-   Before/after changes where appropriate.
-   Reason or ticket/reference for sensitive administrative changes.

Restrict audit-log modification and deletion. Define retention and
privacy rules appropriate to the business and applicable law.

### 15.3 Monitoring alerts

Consider alerts for:

-   New Super Admin assignment.
-   Platform administrator role changes.
-   Repeated denied privileged requests.
-   Repeated cross-tenant access attempts.
-   Unusual refund or settlement activity.
-   Bulk membership changes.
-   Permission catalog changes.
-   Ownership transfer.

------------------------------------------------------------------------

## 16. Security requirements

  -----------------------------------------------------------------------
  Risk                                Required control
  ----------------------------------- -----------------------------------
  Cross-restaurant data access        Tenant-scoped queries and policies

  Cross-branch data access            Branch membership enforcement

  Privilege escalation                Delegation service and
                                      permission-subset validation

  Stale access                        Membership status checks and
                                      revocation

  Role spoofing                       Server-side role lookup only

  Permission cache staleness          Explicit invalidation and tests

  Context leakage                     Request/job scoped context and
                                      cleanup

  Insecure direct object reference    Policy plus scoped resource lookup

  Unauthorized refund                 Separate permission and business
                                      approval rules

  Unauthorized ownership transfer     Dedicated verified workflow

  Super Admin compromise              Minimal accounts, strong
                                      authentication, audit

  API token misuse                    Sanctum token abilities where
                                      suitable, expiry/revocation, TLS

  Audit tampering                     Restricted append-only audit
                                      storage

  Frontend-only authorization         Backend enforcement on every
                                      operation
  -----------------------------------------------------------------------

### 16.1 Database-level protection

Where supported and operationally appropriate, consider PostgreSQL
row-level security as defense in depth for high-risk tenant data. It
must be designed carefully with connection pooling, transaction-local
context, background jobs, migrations, and privileged database roles. RLS
is not a substitute for application authorization.

### 16.2 Sensitive actions

For refunds, ownership changes, settlement approvals, payout account
changes, and account suspension:

-   Require a dedicated permission.
-   Validate business state.
-   Consider reauthentication or MFA.
-   Use approval workflows where appropriate.
-   Use idempotency for financial operations.
-   Audit both success and denial.
-   Do not rely on a generic `update` permission.

------------------------------------------------------------------------

## 17. Testing strategy

Use Pest and test the actual HTTP routes, middleware, policies,
services, and database behavior.

### 17.1 Test suites

``` text
tests/Feature/Authorization/
├── AuthenticationAuthorizationTest.php
├── PlatformRoleTest.php
├── RestaurantRoleTest.php
├── BranchAccessTest.php
├── PermissionEnforcementTest.php
├── RoleAssignmentTest.php
├── PrivilegeEscalationTest.php
├── TenantIsolationTest.php
├── MembershipLifecycleTest.php
├── SuperAdminTest.php
├── AuditLoggingTest.php
└── PermissionContextIsolationTest.php
```

### 17.2 Required scenarios

  -----------------------------------------------------------------------
  Scenario                            Expected
  ----------------------------------- -----------------------------------
  Unauthenticated user accesses       401
  protected endpoint                  

  User lacks required permission      403

  Restaurant A member requests        Denied
  Restaurant B resource               

  Restaurant owner accesses own       Allowed within permissions
  restaurant                          

  Restaurant manager accesses         Denied
  unauthorized branch                 

  Kitchen staff requests finance      Denied
  report                              

  Cashier attempts refund without     Denied
  permission                          

  Rider requests unassigned delivery  Denied

  Suspended membership accesses       Denied
  restaurant                          

  Revoked membership accesses         Denied
  restaurant                          

  User assigns role outside           Denied
  delegation authority                

  User assigns protected platform     Denied
  role                                

  Revoked permission is used          Denied

  Same user has different roles in    Correct scope-specific result
  two restaurants                     

  Context switches between requests   No leakage

  Context switches between queue jobs No leakage

  Cross-tenant record ID is guessed   Denied or concealed consistently

  Unauthorized user tries to view     Denied
  audit logs                          

  Role change is performed            Audit event created
  -----------------------------------------------------------------------

### 17.3 Example Pest test pattern

The following is illustrative. Factories, middleware, route names, and
permission setup must match the actual project.

``` php
<?php

declare(strict_types=1);

use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('denies a restaurant member access to another restaurant', function (): void {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $user = User::factory()->create();

    RestaurantMembership::factory()->create([
        'restaurant_id' => $restaurantA->id,
        'user_id' => $user->id,
        'status' => 'active',
    ]);

    Sanctum::actingAs($user);

    $this->getJson("/api/v1/restaurants/{$restaurantB->id}/orders")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
});
```

Do not rely only on unit tests for permission helpers. Test real route
execution and tenant-scoped database queries.

------------------------------------------------------------------------

## 18. Implementation roadmap

### Phase 0 --- Existing-codebase assessment & cleanup (Immediate Actions)

-   Consolidate `routes/api.php`, `config/auth.php`, `User.php`, and `JwtAuthController.php` onto `laravel/sanctum` (`auth:sanctum`) and remove uninstalled `JWTSubject` / `jwt` references.
-   Remove `'role'` from `User` `#[Fillable(...)]`, remove `Laravel\Mcp\Enums\Role` + stale Gates from `AppServiceProvider.php`, and wrap unprotected `/api/v1/dishes` mutation routes behind `auth:sanctum`.
-   Merge the duplicate `->withExceptions(...)` blocks in `bootstrap/app.php` and map `401` and `403` cleanly before the `Throwable` `500` handler.
-   Add missing core schema links (`dishes.restaurant_id` FK, `restaurants` status/owner fields, `orders` / `order_items` models & migrations matching `App\Enum\OrderStatus` and `OrderFactory`).

**Deliverable:** Clean Sanctum auth, fixed `401`/`403` `ApiResponse` handling, and complete core entity schema.
 
### Phase 1 --- Authorization foundation

-   Install compatible Spatie package version.
-   Configure Teams for restaurant scope.
-   Configure guard consistently.
-   Add or normalize restaurant memberships.
-   Implement request-scoped restaurant context.
-   Add branch membership model and constraints.

**Deliverable:** Reliable identity, membership, and context foundation.

### Phase 2 --- Permission catalog and roles

-   Define permission catalog.
-   Define global platform roles.
-   Define restaurant role templates.
-   Define delivery roles.
-   Seed roles and permissions idempotently.
-   Protect system roles.

**Deliverable:** Version-controlled authorization catalog.

### Phase 3 --- Enforcement

-   Implement middleware.
-   Implement policies.
-   Scope queries.
-   Protect all API routes.
-   Protect service-layer operations.
-   Implement role delegation rules.

**Deliverable:** Backend-enforced access control.

### Phase 4 --- Administration

-   Role management.
-   Permission matrix.
-   Membership management.
-   Branch assignment.
-   Effective permission inspection.
-   Controlled role assignment.

**Deliverable:** Administrative workflows.

### Phase 5 --- Audit and operations

-   Add access audit events.
-   Add privileged-action audit events.
-   Add monitoring and alerts.
-   Add cache invalidation.
-   Test workers and concurrent request isolation.

**Deliverable:** Governable and observable authorization.

### Phase 6 --- Security validation and release

-   Run full Pest suite.
-   Run tenant-isolation tests.
-   Run privilege-escalation tests.
-   Review every route and policy.
-   Test staging with realistic multi-restaurant data.
-   Review migrations and rollback strategy.
-   Deploy behind a controlled release plan.

**Deliverable:** Production-ready RBAC release with evidence.

------------------------------------------------------------------------

## 19. Production deployment checklist

### Before deployment

-   [ ] Database backup completed.
-   [ ] Package version compatibility verified.
-   [ ] Teams migration reviewed.
-   [ ] Existing role assignments mapped.
-   [ ] Permission catalog reviewed and approved.
-   [ ] System roles protected.
-   [ ] Tenant and branch constraints verified.
-   [ ] Route and policy coverage reviewed.
-   [ ] Audit retention policy approved.
-   [ ] Staging migration tested.
-   [ ] Rollback/recovery procedure documented.

### After deployment

-   [ ] Verify platform administrator access.
-   [ ] Verify restaurant owner access.
-   [ ] Verify restaurant-to-restaurant isolation.
-   [ ] Verify branch isolation.
-   [ ] Verify suspended/revoked membership behavior.
-   [ ] Verify role assignment restrictions.
-   [ ] Verify permission cache invalidation.
-   [ ] Verify queue/worker context cleanup.
-   [ ] Verify audit events.
-   [ ] Monitor authorization denials and errors.

------------------------------------------------------------------------

## 20. Definition of done

RBAC is not complete merely because roles and permissions can be
created.

The implementation is complete only when:

1.  Every protected API endpoint has an explicit authorization strategy.
2.  Every tenant-owned query is scoped to the authorized restaurant.
3.  Branch-restricted resources enforce branch membership.
4.  Policies enforce record ownership and business constraints.
5.  Role assignment cannot escalate privileges.
6.  Global and restaurant role scopes cannot be confused.
7.  Membership suspension and revocation take effect reliably.
8.  Permission changes invalidate relevant caches and loaded relations.
9.  Long-running workers cannot leak authorization context.
10. Sensitive access changes and operations are audited.
11. Automated tests cover allowed and denied cases.
12. Frontend checks are treated only as presentation logic.
13. Production deployment and recovery procedures are documented.

------------------------------------------------------------------------

## 21. Final architecture summary

The Addis Eats authorization model is:

``` text
Authenticated User
    |
    +-- Global Platform Roles
    |      |
    |      +-- Platform Permissions
    |
    +-- Restaurant Memberships
           |
           +-- Restaurant A
           |      |
           |      +-- Restaurant-scoped Roles
           |      +-- Restaurant Permissions
           |      +-- Branch Memberships
           |             |
           |             +-- Branch-level Policy Checks
           |
           +-- Restaurant B
                  |
                  +-- Different Restaurant-scoped Roles
                  +-- Different Effective Permissions

Every protected operation
    |
    +-- Authentication
    +-- Permission check
    +-- Tenant/branch scope check
    +-- Policy and business-rule check
    +-- Audit where required
```

**Final recommendation:** Implement centralized permission-based RBAC
with Spatie Teams at restaurant scope, explicit branch memberships,
Laravel Policies for record-level authorization, tenant-scoped queries,
controlled role delegation, and auditable administrative workflows.

Do not begin by creating the role-management UI. First assess the
existing Addis Eats codebase, confirm its data model and authentication
architecture, then implement the security foundation and enforce it
across the backend. This sequence reduces the risk of building a
polished administration interface on top of an insecure authorization
model.

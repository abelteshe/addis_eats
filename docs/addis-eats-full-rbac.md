# Addis Eats --- Enterprise Role-Based Access Control (RBAC)

> **Document type:** Live RBAC architecture specification & hands-on exercise guide\
> **System:** Addis Eats (`addis-eats-api`)\
> **Backend:** PHP `^8.5` + Laravel `^13.17` (`13.48.0`) + Sanctum `^4.0` (`4.5.0`) + Spatie Permission `8.6.5` + Pest `^5.3` (`5.4.0`)\
> **Status:** Core RBAC, middleware, policies, CRUD endpoints, and Pest verification **implemented** — ready for team use and future feature exercises\
> **Audience:** Backend engineers, learners practicing RBAC exercises, QA, security reviewers\
> **Scope:** Implemented Sanctum + Spatie Teams RBAC baseline, real `/api/v1` endpoints, policy & middleware patterns, and hands-on future RBAC exercises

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
  Concern                             Decision & Actual Implementation
  ----------------------------------- -----------------------------------
  Framework                           Laravel `13.48` on PHP `8.5`

  Authentication                      `laravel/sanctum` (`auth:sanctum`)
                                      via `App\Http\Controllers\Api\V1\AuthController`

  RBAC package                        `spatie/laravel-permission` `8.6.5`
                                      (`teams => true`, `team_foreign_key => 'restaurant_id'`)

  Permission checks                   Laravel `Gate::authorize()`, `permission:...`
                                      middleware, and `ChecksScopedPermissions` trait

  Record authorization                `UserPolicy`, `RestaurantPolicy`,
                                      `DishPolicy`, `OrderPolicy`, `AuditLogPolicy`

  Global vs. restaurant team IDs      Team `0` for global platform/customer
                                      roles; `restaurant_id > 0` for
                                      restaurant roles; `null` for role templates

  Middleware integration              `EnsureGlobalTeamContext` + `ResolveRestaurantContext`
                                      + Spatie middleware ordered in `bootstrap/app.php`

  Tenant data isolation               `ResolveRestaurantContext` child binding
                                      checks + `.scopeBindings()` + `Order::scopeVisibleTo()`

  Audit                               Append-only `audit_logs` via `App\Support\AuditLogger`

  Tests                               Pest v5 (`AuthAndUsersRbacTest`,
                                      `RestaurantAndMembershipRbacTest`,
                                      `DishAndOrderCrudRbacTest`)

  API contract                        `/api/v1/*` routes + `ApiResponse`
                                      JSON errors (`401`, `403`, `404`, `409`, `422`, `429`)

  Branch / Delivery / Payments        Planned expansion modules (see Section 18 exercises)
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

### 2.3 Implemented `addis-eats-api` RBAC baseline (Real Repo Map)

All core foundation items are implemented in the repository today:

| Layer | Implemented Files |
| --- | --- |
| **Package & Config** | `spatie/laravel-permission` `8.6.5`, `config/permission.php` (`teams => true`, `team_foreign_key => 'restaurant_id'`), `config/sanctum.php` (`guard => ['web']`) |
| **Middleware & Exceptions** | `bootstrap/app.php` (priority-ordered `EnsureGlobalTeamContext`, `ResolveRestaurantContext` [`restaurant`], `permission`, `role`, `role_or_permission`; JSON rendering for `401`/`403`/`404`/`409`/`422`/`429`), `app/Http/Middleware/EnsureGlobalTeamContext.php`, `app/Http/Middleware/ResolveRestaurantContext.php` |
| **Context & Exceptions** | `app/Contracts/RestaurantContext.php`, `app/Services/ScopedRestaurantContext.php` (scoped binding in `AppServiceProvider`), `app/Exceptions/DomainConflictException.php` |
| **Models & Migrations** | `app/Models/User.php` (`HasRoles`, `$guard_name = 'web'`, `'role'` removed from `#[Fillable]`, `isSuperAdmin()`, `isPlatformAdmin()`, `hasGlobalRole()`), `app/Models/Restaurant.php`, `app/Models/RestaurantMembership.php`, `app/Models/Dish.php`, `app/Models/Order.php` (`scopeVisibleTo`), `app/Models/OrderItem.php`, `app/Models/AuditLog.php` |
| **Policies** | `app/Policies/Concerns/ChecksScopedPermissions.php`, `UserPolicy`, `RestaurantPolicy`, `DishPolicy`, `OrderPolicy`, `AuditLogPolicy` (`Gate::before` restricted to global team-0 `super_admin` in `AppServiceProvider.php`) |
| **Seeders** | `database/seeders/RbacSeeder.php` (28 permissions + 8 system roles), `database/seeders/DatabaseSeeder.php` |
| **V1 API Controllers** | `AuthController`, `UserController`, `RestaurantController`, `RestaurantMembershipController`, `DishController`, `RestaurantDishController`, `OrderController`, `OrderStatusController`, `RestaurantOrderController`, `AuditLogController` |
| **Feature Tests** | `tests/Feature/AuthAndUsersRbacTest.php`, `tests/Feature/RestaurantAndMembershipRbacTest.php`, `tests/Feature/DishAndOrderCrudRbacTest.php` |

> **Important Spatie Teams rule verified in this repo:** `2026_12_16_171803_create_permission_tables.php` creates `model_has_roles.restaurant_id` as an **`unsignedBigInteger` primary key column (NOT NULL)**. Always set `setPermissionsTeamId(0)` for global platform/customer roles, `setPermissionsTeamId($restaurant->id)` for restaurant-scoped roles, and `setPermissionsTeamId(null)` only when seeding shared role templates in `roles` (`RbacSeeder`).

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

### 7.1 Implemented data model (`addis-eats-api`)

All baseline RBAC tables exist in `database/migrations/`:

-   **`users`** (`0001_01_01_000000_create_users_table.php`): `'role'` has been removed from `App\Models\User` `#[Fillable]`; `User::hasGlobalRole()` / `User::restaurantMemberships()` read Spatie tables instead of the legacy column. (Future exercise: drop the unused `users.role` column in a cleanup migration.)
-   **`restaurants`** (`2026_11_10_121356` + `2026_12_16_175327`): `id`, `name`, `phone`, `area`, `is_active`.
-   **`dishes`** (`2026_11_12_124808` + `2026_12_16_175328`): `id`, `restaurant_id` (FK), `name`, `restaurant`, `price`, `cost_price`, `is_fasting`, `area`.
-   **`restaurant_memberships`** (`2026_12_16_175329`): `id`, `restaurant_id` (FK), `user_id` (FK), `status`, `invited_by`, `joined_at`, `revoked_at`, unique `['restaurant_id', 'user_id']`.
-   **`orders` & `order_items`** (`2026_12_11_171002` + `2026_12_16_175330`): `orders` (`user_id`, `restaurant_id`, `status`, `delivery_area`, `total_amount`, `notes`) + `order_items` (`order_id`, `dish_id`, `quantity`, `unit_price`, `line_total`).
-   **`audit_logs`** (`2026_12_16_175331`): `actor_id`, `action`, `subject_type`, `subject_id`, `restaurant_id`, `outcome`, `request_id`, `changes`, `created_at`.

### 7.2 Restaurant membership (`App\Models\RestaurantMembership`)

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

## 8. Spatie Teams configuration (Implemented in `addis-eats-api`)

### 8.1 Installed setup & migration behavior

`spatie/laravel-permission` `8.6.5` is installed and migrated (`2026_12_16_171803_create_permission_tables.php`) with `config/permission.php` configured as:

``` php
'teams' => true,

'column_names' => [
    'team_foreign_key' => 'restaurant_id',
],
```

To verify or seed locally/staging:

``` bash
php artisan db:seed --class=RbacSeeder
```

### 8.2 User model (`app/Models/User.php`)

`App\Models\User` keeps PHP 8.5 `#[Fillable]` / `#[Hidden]` attributes, Sanctum `HasApiTokens`, Spatie `HasRoles`, `$guard_name = 'web'`, `restaurantMemberships()`, `orders()`, `isSuperAdmin()`, `isPlatformAdmin()`, `isStaff()`, and `hasGlobalRole()`:

``` php
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected string $guard_name = 'web';

    public function hasGlobalRole(string|array $roles): bool
    {
        $previousTeamId = getPermissionsTeamId();

        try {
            setPermissionsTeamId(0);
            $this->unsetRelation('roles')->unsetRelation('permissions');

            return $this->hasAnyRole($roles);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $this->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
```

### 8.3 Team context (`RestaurantContext` + `ScopedRestaurantContext`)

`AppServiceProvider::register()` binds `$this->app->scoped(RestaurantContext::class, ScopedRestaurantContext::class)`.

-   Global platform/customer requests run with `setPermissionsTeamId(0)` via `EnsureGlobalTeamContext` (appended to `api` middleware).
-   Restaurant-scoped requests run through `ResolveRestaurantContext` (`'restaurant'` alias), which sets `RestaurantContext::set($restaurant->id)` and switches Spatie team context to `$restaurant->id` for restaurant members (while keeping team `0` for `platform_admin` / `super_admin` without explicit membership). Both are always restored in `finally`.

### 8.4 Middleware order (Implemented in `bootstrap/app.php`)

``` php
$middleware->alias([
    'addis' => AddisMiddleware::class,
    'global.team' => EnsureGlobalTeamContext::class,
    'restaurant' => ResolveRestaurantContext::class,
    'role' => RoleMiddleware::class,
    'permission' => PermissionMiddleware::class,
    'role_or_permission' => RoleOrPermissionMiddleware::class,
]);

$middleware->api(append: [
    EnsureGlobalTeamContext::class,
    AddisMiddleware::class,
]);

$middleware->prependToPriorityList(
    \Illuminate\Auth\Middleware\Authorize::class,
    ResolveRestaurantContext::class,
);
$middleware->appendToPriorityList(ResolveRestaurantContext::class, PermissionMiddleware::class);
$middleware->appendToPriorityList(ResolveRestaurantContext::class, RoleMiddleware::class);
$middleware->appendToPriorityList(ResolveRestaurantContext::class, RoleOrPermissionMiddleware::class);
```

This guarantees exact runtime order:
1. `auth:sanctum` authenticates the bearer token (`401`).
2. `SubstituteBindings` binds `{restaurant}` (and scoped `{dish}`, `{order}`, `{membership}`).
3. `ResolveRestaurantContext` (`restaurant`) checks restaurant active status, membership, and cross-tenant child IDs (`403`/`404`), then switches Spatie team context.
4. `permission:...` / `role:...` / Policies evaluate against the active team.
5. Nested controller executes (`RestaurantDishController`, `RestaurantOrderController`, `RestaurantMembershipController`, `RestaurantController`).
6. `finally` restores previous team context and clears cached `roles`/`permissions` relations.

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

### 9.1 Restaurant membership middleware (`App\Http\Middleware\ResolveRestaurantContext`)

`ResolveRestaurantContext` is implemented and registered under the `'restaurant'` alias in `bootstrap/app.php`. It:

-   Requires an authenticated user (`401`).
-   Resolves the `{restaurant}` route model (`404` if missing).
-   Confirms the restaurant `is_active` (unless actor is global `platform_admin`/`super_admin`, `403`).
-   Finds an active `RestaurantMembership` (`status = 'active'`, `revoked_at IS NULL`, `403` otherwise — unless actor is global platform admin).
-   Validates that any bound child route parameter (`dish`, `order`, `membership`) belongs to `$restaurant->id` (`404` concealment otherwise).
-   Updates `RestaurantContext` + Spatie team ID (team `$restaurant->id` for members, team `0` for platform admins without membership) and restores both plus clears cached `roles`/`permissions` relations in `finally`.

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

Temporary `Gate::define('manage-menu', ...)` / `cancel-order` closures were replaced by dedicated Model Policies in `app/Policies/` sharing `App\Policies\Concerns\ChecksScopedPermissions`:

-   **Implemented:** `UserPolicy`, `RestaurantPolicy`, `DishPolicy`, `OrderPolicy`, `AuditLogPolicy` (registered in `AppServiceProvider::boot()`).
-   **Future expansion exercises (Section 18):** `BranchPolicy`, `PaymentPolicy`, `DeliveryPolicy`.

### 10.1 Actual `OrderPolicy` & `OrderStatus` boundary

`app/Policies/OrderPolicy.php` verifies both customer ownership and restaurant-scoped Spatie permissions via `ChecksScopedPermissions::hasRestaurantPermission(...)`, while `TransitionOrderStatusAction` enforces valid `App\Enum\OrderStatus::canTransitionTo(...)` transitions (`Placed -> Preparing -> OnTheWay -> Delivered`, throwing `DomainConflictException` `409` on invalid jumps):

``` php
public function view(User $user, Order $order): bool
{
    if ($order->user_id === $user->id) {
        return true;
    }

    return $this->hasRestaurantPermission($user, (int) $order->restaurant_id, 'orders.view');
}

public function updateStatus(User $user, Order $order): bool
{
    return $this->hasRestaurantPermission($user, (int) $order->restaurant_id, 'orders.update_status');
}
```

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

## 12. API design (Implemented `/api/v1` Surface & Planned Extensions)

All active endpoints are registered in `routes/api.php` under `Route::prefix('v1')->name('v1.')` (`40` routes) and return JSON formatted by `App\Http\Responses\ApiResponse` or Laravel API Resources.

### 12.1 Implemented endpoints today

``` text
# Public auth & catalog
POST   /api/v1/auth/register
POST   /api/v1/auth/login
GET    /api/v1/restaurants
GET    /api/v1/restaurants/{restaurant}
GET    /api/v1/restaurants/{restaurant}/dishes
GET    /api/v1/dishes
GET    /api/v1/dishes/{dish}

# Authenticated (auth:sanctum) — global team 0
POST   /api/v1/auth/logout
GET    /api/v1/me
GET    /api/v1/me/authorization                      (optional ?restaurant_id={id})
GET    /api/v1/users                                 (UserPolicy / users.view)
POST   /api/v1/users                                 (UserPolicy / users.create)
GET    /api/v1/users/{user}
PATCH  /api/v1/users/{user}
DELETE /api/v1/users/{user}
PUT    /api/v1/users/{user}/roles                    (permission:users.assign_roles)
POST   /api/v1/restaurants                           (permission:restaurants.create)
POST|PATCH|DELETE /api/v1/dishes[/{dish}]            (DishPolicy scoped to dish restaurant_id)
GET|POST /api/v1/orders                              (Order::scopeVisibleTo / OrderPolicy)
GET|PATCH|DELETE /api/v1/orders/{order}
PATCH  /api/v1/orders/{order}/status                 (OrderStatus state machine)
GET    /api/v1/platform/audit-logs                   (permission:audit_logs.view)

# Authenticated + ResolveRestaurantContext ('restaurant') + .scopeBindings()
PUT|PATCH|DELETE /api/v1/restaurants/{restaurant}    (permission:restaurants.update / archive)
GET|POST         /api/v1/restaurants/{restaurant}/members
PUT|PATCH|DELETE /api/v1/restaurants/{restaurant}/members/{membership}
POST|PATCH|DELETE /api/v1/restaurants/{restaurant}/dishes[/{dish}]
GET              /api/v1/restaurants/{restaurant}/orders[/{order}]
PATCH            /api/v1/restaurants/{restaurant}/orders/{order}/status
```

### 12.2 Planned RBAC management extensions (Future Exercises)

``` text
GET|POST|PUT|DELETE /api/v1/platform/roles[/{role}]
GET                 /api/v1/platform/permissions
GET                 /api/v1/platform/users/{user}/effective-permissions
GET|POST|PUT|DELETE /api/v1/restaurants/{restaurant}/roles[/{role}]
GET|PUT             /api/v1/restaurants/{restaurant}/branches/{branch}/members
```

### 12.3 Effective permissions endpoint

`GET /api/v1/me/authorization` (with optional `?restaurant_id=101`) is implemented in `AuthController::authorization()`:

``` json
{
  "data": {
    "user_id": 123,
    "scope": {
      "type": "restaurant",
      "restaurant_id": 101
    },
    "roles": ["restaurant_manager"],
    "permissions": [
      "restaurants.view",
      "restaurants.update",
      "dishes.view",
      "dishes.create",
      "orders.view",
      "orders.update_status"
    ]
  }
}
```

### 12.4 HTTP status behavior (Implemented in `bootstrap/app.php`)

  Status   `ApiResponse::error` code    Meaning
  -------- ---------------------------- -----------------------------------------------
  401      `unauthenticated`            Missing/invalid Bearer token (`AuthenticationException`)
  403      `forbidden`                  Missing permission, role, or active membership (`403`)
  404      `not_found`                  Missing record or cross-tenant route binding mismatch
  409      custom `$e->errorCode`       `DomainConflictException` (e.g. `invalid_status_transition`, `forbidden_role_escalation`)
  422      `validation_failed`          FormRequest validation failure (`meta` contains field errors)
  429      `rate_limited`               Throttled endpoint limit exceeded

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

**Implemented baseline suites (`php artisan test --compact`):**
``` text
tests/Feature/
├── AuthAndUsersRbacTest.php
├── RestaurantAndMembershipRbacTest.php
└── DishAndOrderCrudRbacTest.php
```

**Planned expansion suites (for Section 18 future RBAC exercises):**
``` text
tests/Feature/Authorization/
├── CustomRoleDelegationTest.php
├── RestaurantOwnershipTransferTest.php
├── BranchAccessTest.php
├── RiderDeliveryIsolationTest.php
└── PaymentRefundAuditTest.php
tests/Architecture/
└── RbacArchitectureTest.php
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

## 18. Implemented Baseline & Future RBAC Exercises

Because the core RBAC foundation (`RbacSeeder`, `EnsureGlobalTeamContext`, `ResolveRestaurantContext`, `ScopedRestaurantContext`, 5 Policies, `AuditLogger`, `/api/v1/*` CRUD, and 11 Pest feature tests) is already complete, use the progressive exercises below to practice extending RBAC cleanly on this codebase without breaking tenant isolation or middleware guarantees.

### Implemented Foundation (Completed)

-   Sanctum API auth (`AuthController`) + team-`0` global roles + restaurant-scoped Spatie Teams (`restaurant_id`).
-   Middleware stack in `bootstrap/app.php` (`EnsureGlobalTeamContext`, `ResolveRestaurantContext` [`restaurant`], `permission`, `role`, `role_or_permission`) + JSON error handlers (`401`, `403`, `404`, `409`, `422`, `429`).
-   Full CRUD + Policies for `User`, `Restaurant`, `RestaurantMembership`, `Dish`, `Order` (+ `OrderStatus` state machine), and `AuditLog`.
-   Verification commands: `php artisan test --compact` and `vendor/bin/pint --dirty`.

### Exercise 1 (Beginner) — Legacy Column Removal & Customer Profile Guard

-   **Goal:** Remove the obsolete `users.role` string column safely and add dedicated profile/password-update endpoints.
-   **Files to modify:** New migration dropping `users.role`, `app/Http/Controllers/Api/V1/AuthController.php`, `routes/api.php`, `tests/Feature/AuthAndUsersRbacTest.php`.
-   **Requirements:**
    1. Create a migration removing `users.role` (`Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'))`).
    2. Add `PATCH /api/v1/me/password` (requires `current_password` validation rule, revokes other Sanctum tokens, logs `auth.password_changed` in `audit_logs`).
    3. Verify `php artisan test --compact` passes with zero references to legacy `$user->role`.

### Exercise 2 (Beginner) — Role-Aware Resource Fields & Permissions Matrix Check

-   **Goal:** Practice permission-gated JSON fields inside API Resources and add an endpoint returning all permissions grouped by module.
-   **Files to modify:** `app/Http/Resources/DishResource.php`, `app/Http/Resources/OrderResource.php`, `app/Http/Controllers/Api/V1/PermissionCatalogController.php` (new).
-   **Requirements:**
    1. Change `DishResource` so `cost_price` is shown only when the user actually holds `'dishes.update'` or `'restaurants.update'` in that dish's restaurant context (using `ChecksScopedPermissions` / `can()`), not merely any active membership (e.g., hide `cost_price` from `kitchen_staff`).
    2. Expose `GET /api/v1/platform/permissions` protected by `permission:access.roles.view` returning permissions from `RbacSeeder::PERMISSIONS`.
    3. Write Pest tests proving `kitchen_staff` sees `null`/omitted `cost_price` while `menu_manager` sees it.

### Exercise 3 (Intermediate) — Delegable Custom Restaurant Roles (`RoleController`)

-   **Goal:** Allow `restaurant_owner` and `platform_admin` to create/edit custom roles scoped to `{restaurant}` while mathematically blocking privilege escalation (Section 11.1).
-   **Files to create/modify:** `app/Http/Controllers/Api/V1/RestaurantRoleController.php`, `app/Actions/Restaurants/ManageRestaurantRoleAction.php`, `app/Http/Requests/StoreRestaurantRoleRequest.php`, `routes/api.php`.
-   **Requirements:**
    1. Seed `access.roles.view`, `create`, `update`, `delete`, `assign_permissions` permissions into `restaurant_owner` and `platform_admin` in `RbacSeeder`.
    2. Expose `/api/v1/restaurants/{restaurant}/roles` (`index`, `store`, `update`, `destroy`) behind `middleware(['auth:sanctum', 'restaurant'])`.
    3. Enforce the delegation subset rule: the actor may only grant permissions they themselves hold in that restaurant (`array_diff($requestedPermissions, $actorPermissions)` must be empty -> else throw `DomainConflictException` `409`), and protect system role templates (`restaurant_id === null`) from modification or deletion (`409`).
    4. Record every role create/update/delete in `audit_logs` and clear Spatie cache (`PermissionRegistrar::forgetCachedPermissions()`).

### Exercise 4 (Intermediate) — Restaurant Ownership Transfer Workflow

-   **Goal:** Implement a secure two-step restaurant ownership transfer rather than using `PATCH /members/{membership}` to change ownership casually (Section 11.2).
-   **Files to create:** `app/Actions/Restaurants/TransferRestaurantOwnershipAction.php`, `app/Http/Controllers/Api/V1/RestaurantOwnershipController.php`, `tests/Feature/RestaurantOwnershipTransferTest.php`.
-   **Requirements:**
    1. Add `POST /api/v1/restaurants/{restaurant}/ownership/transfer` requiring active `restaurant_owner` role (or `platform_admin`) plus password re-confirmation (`current_password`).
    2. Verify target user already has an active `RestaurantMembership` in `{restaurant}`.
    3. Inside `DB::transaction`, switch target user to `restaurant_owner`, downgrade prior owner to `restaurant_manager`, verify at least one `restaurant_owner` remains, and log `restaurants.ownership_transferred` in `audit_logs`.

### Exercise 5 (Advanced) — Multi-Branch Scoping & `ResolveBranchContext` Middleware

-   **Goal:** Implement Section 7.3 & Section 9.2 cleanly on top of Spatie Teams (`restaurant_id`), proving that team-scoped roles and branch-level access compose without breaking each other.
-   **Files to create/modify:** Migrations for `branches` and `branch_memberships` (with composite integrity check matching `restaurant_id`), `app/Models/Branch.php`, `app/Models/BranchMembership.php`, `app/Http/Middleware/ResolveBranchContext.php`, `app/Policies/BranchPolicy.php`.
-   **Requirements:**
    1. Add `branches` (`restaurant_id`, `name`, `area`, `is_active`) and `branch_memberships` (`branch_id`, `restaurant_membership_id`, `status`).
    2. Add `ResolveBranchContext` (`branch`) verifying `{branch}` belongs to `{restaurant}` (`404` otherwise), and checking active `BranchMembership` unless user holds a restaurant-wide role (`restaurant_owner`, `restaurant_manager`).
    3. Add nullable `branch_id` to `orders`, protect `/api/v1/restaurants/{restaurant}/branches/{branch}/orders`, and test that a `branch_manager` assigned to Bole Branch gets `403` on Piassa Branch orders.

### Exercise 6 (Advanced) — Delivery Domain & Rider-Assigned Order Policy

-   **Goal:** Add `deliveries` and rider assignment RBAC (`delivery_manager`, `dispatcher`, `delivery_rider`) cleanly.
-   **Files to create/modify:** `deliveries` migration & model (`order_id`, `restaurant_id`, `rider_id`, `status`), `app/Policies/DeliveryPolicy.php`, `app/Http/Controllers/Api/V1/DeliveryController.php`, `database/seeders/RbacSeeder.php`.
-   **Requirements:**
    1. Seed `delivery.*` permissions and `dispatcher` / `delivery_rider` roles in `RbacSeeder`.
    2. Allow `dispatcher` to assign orders (`POST /api/v1/orders/{order}/assign-rider`), while `delivery_rider` can only view and update status on deliveries where `$delivery->rider_id === $user->id` (`GET /api/v1/rider/deliveries`).
    3. Test that Rider A receives `403` (or `404` via scoped query) when requesting Rider B's active delivery, and customer phone/notes remain masked once `OrderStatus::Delivered` completes.

### Exercise 7 (Expert) — Payment Verification, Refunds & Idempotent Audit Trail

-   **Goal:** Protect financial capabilities (`payments.view`, `payments.verify`, `payments.refund`) with separation of duties and idempotency (Section 16.2).
-   **Files to create/modify:** `payments` migration (`order_id`, `reference` unique, `amount`, `status`, `refunded_by`), `app/Policies/PaymentPolicy.php`, `app/Actions/Payments/RefundPaymentAction.php`.
-   **Requirements:**
    1. Ensure `cashier` has `orders.view` & `orders.update_status` but **NOT** `payments.refund`. Only `restaurant_owner` or `platform_admin` (with `payments.refund`) may refund.
    2. Require a `reason` string (`min:10`), `DB::transaction` with `lockForUpdate()`, prevent refunding twice (`409 Conflict`), and log both approved refunds (`outcome = success`) and denied refund attempts in `audit_logs`.

### Exercise 8 (Expert) — Architecture Tests, Query Budgets & Consecutive-Request Isolation Tests

-   **Goal:** Lock down RBAC invariants mechanically across the whole repository.
-   **Files to create:** `tests/Architecture/RbacArchitectureTest.php`, `tests/Feature/RbacIsolationAndPerformanceTest.php`.
-   **Requirements:**
    1. Add a Pest `arch()` test verifying `App\Policies\*` use `ChecksScopedPermissions`, `App\Http\Controllers\Api\V1\*` never call `DB::` or `$user->hasRole(...)` directly (always using `Gate::authorize()`, policies, or `permission:` middleware), and `User` never adds `'role'` back into `$fillable`.
    2. Write a multi-request isolation test running 3 consecutive HTTP requests in one test (`Restaurant A owner` -> `Restaurant B cashier` -> `Customer`) verifying `getPermissionsTeamId()` and `app(RestaurantContext::class)->id()` always reset cleanly between requests with zero permission leakage.
    3. Assert `GET /api/v1/restaurants/{restaurant}/orders` stays within `<= 6` SQL queries using `DB::enableQueryLog()` and `Model::preventLazyLoading()`.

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

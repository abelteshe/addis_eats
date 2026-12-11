# Assignment 08 — Events, Queued Listeners & Idempotent Payment Webhooks

- **Level:** Advanced
- **Target Files:**
  - `app/Actions/Orders/PlaceOrderAction.php`
  - `app/Events/` (new)
  - `app/Listeners/` (new)
  - `app/Actions/Payments/ConfirmPaymentAction.php` (new)
  - `routes/api.php`

## Objective

Offload side effects cleanly to queued background workers after database commits and protect payment callbacks against duplicate webhook deliveries.

## Current Gaps in the Repo

- `DishController.php` previously logged payment gateway hints (`telebirr`, `payment.retry`) inline in synchronous controller code.
- Order placement and status updates have no asynchronous event pipeline or idempotent payment confirmation mechanism.

## Step-by-Step Tasks

1. **Create Domain Events & Queued Listeners:**
   ```bash
   php artisan make:event OrderPlaced --no-interaction
   php artisan make:listener SendOrderConfirmationNotification --event=OrderPlaced --no-interaction
   ```
   - Dispatch `OrderPlaced::dispatch($order)` inside `DB::afterCommit(...)` in `PlaceOrderAction` (or mark the listener/event with `ShouldDispatchAfterCommit`) so queue workers never read uncommitted transactions.
   - Implement `ShouldQueue` on the listener with `$tries = 3` and `$backoff = [10, 60]`.
2. **Add an `idempotency_key` & payment record migration:**
   - Create a `payment_transactions` table with `order_id` (FK), `gateway` (`telebirr`), `reference` (**unique index**), `amount` (unsigned integer santim), `status` (`pending`, `paid`, `failed`), and `processed_at`.
3. **Build `ConfirmPaymentAction` & Webhook Controller:**
   - Verify signature/shared webhook secret via dedicated middleware (`VerifyPaymentWebhookSignature`).
   - Inside `DB::transaction(...)`, lock the order/payment row (`lockForUpdate()`).
   - If `reference` already exists with status `paid`, return early idempotently (`200 OK`, no duplicate status transition or duplicate event dispatch).
   - Verify `amount === $order->total_amount` before marking payment `paid` and dispatching `PaymentConfirmed`.
4. **Verify failure handling:**
   - Implement `failed(OrderPlaced $event, Throwable $exception)` on queued listeners to log structured context (`order_id`, `exception` message) without leaking customer credentials.

## Acceptance Criteria & Verification

- Testing `POST /api/v1/orders` with `Queue::fake()` / `Event::fake()` asserts `OrderPlaced` dispatches once after commit.
- Sending the exact same webhook `reference` payload twice runs `ConfirmPaymentAction` side effects only **once** (second call returns `200` without duplicating DB rows or events).
- Mismatched webhook amount (`amount < order.total_amount`) is rejected with `409` or `422` and does not mark the order paid.

# Slice 3 — POS / on-site ordering, kitchen display, salesperson panel, state machine, payments

> Status: **UNVERIFIED-LIVE**. PHP/Composer are not installed in this VM, so
> nothing here has been run. Run `composer run dev` + `vendor/bin/pest`
> on the target machine before treating anything as confirmed.

## What this slice adds

| Area | Entry points |
|---|---|
| Order state machine | `App\Services\OrderStateMachine`, `App\Events\OrderStatusChanged`, listeners `LogOrderStatusChange` + `NotifyCustomerOfStatusChange` |
| Payments | `App\Contracts\PaymentGateway`, `App\Services\Payments\{CodGateway, CashOnDeliveryGateway, StripeGateway, JazzCashGateway, EasypaisaGateway, PaymentGatewayFactory, PaymentResult}`, `App\Http\Controllers\PaymentWebhookController` |
| POS | `routes/pos.php` (`/pos`, `/pos/kiosk`, `/table/{qr_token}`, `/kitchen`), `App\Livewire\Pos\{CounterPos, TableOrder, KioskView}`, `App\Services\PosService`, `App\Services\ShiftService`, `App\Services\ReceiptService` |
| Kitchen | `App\Livewire\Kitchen\KitchenDisplay`, `App\Http\Controllers\KitchenController` |
| Salesperson panel | `routes/sales.php` (`/sales`), `App\Livewire\Sales\{SalesDashboard, MyOrders, PhoneOrderEntry, CustomerLookup, DailyClose}`, `App\Services\CommissionService` |
| Policies | `App\Policies\OrderPolicy` (extended), `App\Policies\ShiftPolicy` |
| Offline | `resources/js/pos-offline.js`, `POST /pos/sync` (`App\Http\Controllers\PosSyncController`) |

## Registration (already wired in this slice)

`bootstrap/app.php` loads `routes/pos.php` + `routes/sales.php` in the
`withRouting(..., then: ...)` callback and registers
`App\Providers\EventServiceProvider` via `->withProviders([...])`. The
provider maps `OrderStatusChanged` to its two listeners and registers the
`Order` / `Shift` policies with `Gate::policy()`.

## State machine

Online/phone channels (`online`, `phone`):
`pending_payment → received → accepted → preparing → ready → out_for_delivery → delivered → refunded`.
Cancellation is only allowed from `received` / `accepted` — never once
`preparing` is reached (enforced by the transition map, not by convention).

On-site channels (`dine_in`, `counter`, `takeaway`):
`open → sent_to_kitchen → preparing → ready → served → paid → closed`,
with `voided` reachable from any non-terminal on-site status. A served
order that is fully paid moves `served → paid` automatically (POS payment
recording and kitchen bump both do this).

`OrderStateMachine::transition()` locks the order row, validates against
the map, throws `InvalidOrderTransitionException` (alias:
`InvalidTransitionException`) on an illegal move, writes one
`order_status_history` row in the same transaction, stamps
`accepted_at` / `ready_at` / `delivered_at` / `cancelled_at`, and
dispatches `OrderStatusChanged` via `DB::afterCommit` so Reverb never
broadcasts a status the database does not have yet. The event broadcasts
on `branch.{id}.orders` and `order.{id}` (private channels, Reverb) with
no cost prices and no customer PII beyond the order number/token.

## Money

Integer minor units (paisa) everywhere. Prices are re-read from the
database and recomputed server-side by `PosService` (via the Slice 2
`PricingService`) — the browser never sends a total. `unit_price_minor`
on an order line already includes add-ons.

## Payments

`PaymentGateway::charge(Order, Payment, options)` / `refund(Payment,
amountMinor, reason)` / `verifyWebhook(Request)` /
`parseWebhook(Request)`. Resolved by `PaymentGatewayFactory` from
`config/payment.php`.

- **Stripe** — real REST calls (`api.stripe.com/v1/payment_intents`,
  `/v1/refunds`) with basic auth + idempotency key. Webhook verification
  is the standard `Stripe-Signature` v1 HMAC with a 300s tolerance
  (`payment.gateways.stripe.webhook_tolerance_seconds`).
- **JazzCash** — redirect form (`MPAY`, `pp_Version 1.1`). Secure hash:
  sort `pp_` fields, join values with `&`, prefix the integrity salt
  with `&`, HMAC-SHA256 with the salt as key, uppercased. Same
  computation verifies the callback. `pp_Amount` is paisa.
- **Easypaisa** — `initiate-transaction` API: fetch a token, then POST
  the transaction (amount in PKR major units, converted only at the API
  boundary). Callback verified by `X-Easypaisa-Signature` HMAC-SHA256
  of the raw body under the hash key.
- **COD / cash** — no external call; charge returns `pending`, refund is
  a cash hand-back recorded at the counter.

**Before going live, confirm against each merchant portal:** the
JazzCash hash field order for your account, and the Easypaisa token
endpoint + signature header name. Both are called out in the gateway
docblocks; the code implements the documented flows, not a guessed
variant. JazzCash/Easypaisa refunds are portal-processed (no self-serve
refund API on these flows) — the gateway returns `pending` with that
message and the admin marks the refund settled.

**Webhooks** — `POST /webhooks/payments/{stripe|jazzcash|easypaisa}`:
signature first, then dedupe by provider event id (24h cache), then
apply once (already-paid/refunded payments are not re-applied). Success
moves `pending_payment → received`. Unknown references are logged and
acked 200 so the provider stops retrying.

## POS rules

- Hold/resume/merge/split are tab operations on `open` orders.
  Resuming a tab voids the held order (audited) and pulls its lines back
  into the working cart, so a tab can never be charged twice.
- Discount above `predictchain.max_discount_percent_without_pin` (default
  10%) requires a manager PIN, verified by `ShiftService::verifyManagerPin`
  against admins at the branch (hashed `pin_hash`, never logged).
- Void requires a reason + manager PIN. Paid payments are not deleted:
  a pending `Refund` row is created for each so admin can settle them.
- Counter orders get a daily token number (`001`, `002`, … per branch).
- Cash sales attach a signed `CashMovement` to the cashier's open shift.
- Thermal receipt: 80mm HTML (`orders.receipt-thermal`, `?autoprint=1`
  prints on load) and 80mm DomPDF PDF (`?format=pdf`). Kitchen ticket
  (`orders.kitchen-ticket`) has no prices, large type, removed
  ingredients / notes in red.
- Kitchen station is derived from the item's category (no `station`
  column exists in Slice 1): burgers/wraps/pizza → grill,
  broast/fried/fries → fryer, drinks/shakes → drinks, desserts →
  dessert. Late = older than `pos.kitchen_late_minutes` (default 15).

## Offline tolerance — sync endpoint

`POST /pos/sync` (auth + `pos.use`, throttle 60/min). Body:

```json
{ "queued": [ { "client_uuid": "…", "channel": "counter",
  "fulfillment": "dine_in", "table_id": 4, "customer_name": "…",
  "lines": [{ "item_id": 12, "qty": 2, "addon_ids": [3] }] } ] }
```

Each entry is created through `PosService` with `client_uuid` as the
`idempotency_key`, so replays are safe. Response is per-entry:
`{ "results": [{ "client_uuid": "…", "status": "created",
"order_number": "FB-…" }] }` or `{ "status": "failed", "reason": "…" }`.
One bad entry never fails the batch. The browser side
(`resources/js/pos-offline.js`, loaded by `layouts/staff`) queues in
`localStorage` (`predictchain-pos-queue-v1`), syncs on `online` / every 30s
/ on tab focus, and keeps rejected entries in a `failed` list for the
cashier. **Limitation:** this is basic offline tolerance, not full
offline POS — menu data is not cached offline, and queued orders are
priced at sync time (an item that went unavailable while offline fails
that entry with a clear reason).

## Salesperson panel — what staff cannot see

`OrderPolicy` / `ShiftPolicy` / `CommissionService` enforce: a
salesperson sees only their own orders (plus the shared *unassigned*
incoming online queue), only their own shift, only their own
commission, and never cost prices (`viewCostPrice` is admin-only),
staff management, or system settings. Commission rate: the user's own
`commission_rate` when set, else `sales.commission_rate` (default 2%).

## New environment variables

```env
JAZZCASH_MODE=sandbox            # sandbox | live
EASYPAISA_MODE=sandbox           # sandbox | live
STRIPE_WEBHOOK_TOLERANCE_SECONDS=300
POS_KITCHEN_LATE_MINUTES=15
POS_KIOSK_IDLE_SECONDS=90
POS_KITCHEN_POLL_SECONDS=10
POS_CASH_DRAWER_ENABLED=true
PREDICTCHAIN_MAX_DISCOUNT_NO_PIN=10
SALES_COMMISSION_RATE=2.0
SALES_MONTHLY_TARGET_MINOR=0
```

## Still to verify on the target machine

- `composer require` resolution (see `COMPATIBILITY.md`); `vendor/bin/pest`
  for `tests/Feature/Pos/*` and `tests/Feature/Payments/*`.
- Stripe/JazzCash/Easypaisa sandbox credentials + webhook secrets;
  register the webhook URL `https://<host>/webhooks/payments/{gateway}`
  with each provider and confirm the JazzCash/Easypaisa hash details
  above against the merchant portal.
- Reverb: the event broadcasts on private channels — add the channel
  authorisation callbacks in `routes/channels.php` (auth slice):
  `branch.{id}.orders` for staff of that branch, `order.{id}` for the
  order's customer/staff. The kitchen board polls as a fallback today.
- `resources/js/pos-offline.js` must be built/copied to `public/js/`
  (add it to the Vite build or the asset pipeline) — `layouts/staff`
  references `asset('js/pos-offline.js')`.

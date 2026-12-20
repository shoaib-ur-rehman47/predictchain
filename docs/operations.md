# PredictChain — Operations Guide

Day-to-day running of the restaurant on PredictChain: opening, selling,
closing, and fixing the things that go wrong. If you are setting the
system up for the first time, read [`deployment.md`](deployment.md) and
the README first.

## 1. Opening the day

1. Sign in as the admin or the opening salesperson.
2. Check the branch is **open** in Admin → Branches (opening hours +
   holidays). An order placed while the branch is closed is rejected at
   checkout with "This branch is closed right now" — customers can still
   schedule for later.
3. Open a **shift** (Sales → Open shift) and count the cash float into
   the drawer. The opening float is recorded as `opening_cash_minor` —
   it is the baseline the close reconciles against.
4. Glance at the kitchen display: yesterday's tickets must all be
   `delivered` / `closed` / `voided`. Anything still `open` is a ticket
   someone forgot — void it with a reason or close it before service.

## 2. Taking orders

| Channel | How |
|---|---|
| **Counter** | Sales → New sale. Tap items, take cash/card. A token number (A-01, A-02…) is printed for the customer to collect by. |
| **Table QR** | The customer scans the QR on the table and orders from their phone, no login. The order lands on the tab for that table; they pay at the counter or online. |
| **Phone** | Sales → Phone order. Look the customer up by phone number first — a returning customer reorders in two taps. |
| **Online** | Orders arrive in Sales → Incoming. **Accept** with a prep-time estimate, or **reject** with a reason (the customer is notified). Never leave an online order in `received` — the customer is waiting on the accept. |

### Tabs: hold, resume, merge, split

- **Hold** a tab when a table walks away mid-order; **resume** it when
  they return. The tab keeps its items and total.
- **Merge** two tabs when two tables join into one — the source tab is
  voided and its items move to the target tab.
- **Split bill** divides a tab by item into separate bills. Check the
  split totals add up to the original before taking payment.

### Discounts

A salesperson may discount up to **10%** alone
(`PREDICTCHAIN_MAX_DISCOUNT_NO_PIN`). Anything above that needs the manager
PIN. The discount, who gave it, and whether a PIN was used are all in
the audit log (Admin → Activity log).

## 3. Payments

- **Cash:** count it back in front of the customer. The POS records the
  amount tendered; if it is short of the total, the sale is refused —
  do not override it by editing the total.
- **Card:** Stripe. If the terminal/card fails, the payment stays
  `pending` and the order stays `pending_payment` — do not serve the
  food until the webhook confirms it or the customer pays another way.
- **JazzCash / Easypaisa:** the customer is redirected to the wallet and
  back. Same rule: no confirmation, no food.
- **Mixed payment** (part cash, part card) is taken as two payments
  against the same order; the order is `paid` only when the payments
  cover the total.

## 4. Void and refund procedure

### Void (on-site order, before it is closed)

1. Open the order in the POS.
2. **Void** → enter the **reason** (required — "customer left",
   "wrong item fired", "duplicate tab") and the **manager PIN**.
3. A wrong PIN is refused; a missing reason is refused. Both are logged.
4. A voided order can never be un-voided. If the food was already fired,
   tell the kitchen to bin it — the ticket disappears from the KDS when
   the void lands.

### Refund (online / paid order)

1. Admin → Orders → select the order → **Refund**.
2. Enter the **amount** (up to the order total) and a **reason**
   (required). Card refunds go back through Stripe; cash refunds are
   handed back at the counter and the refund row is the audit trail.
3. A full refund moves the order to `refunded`. A partial refund leaves
   the order delivered with a `partially_refunded` payment.
4. Refunds are admin-only (`refunds.process`). Sales staff cannot refund.

### What you cannot undo

- A void, a refund, and a price change are all in the audit log with
  who/when/old/new. If a void was a mistake, the fix is a **new order**,
  not an edit of the voided one.

## 5. Kitchen display

- Tickets arrive in the order they were accepted. **Bump** a ticket
  when it is ready — the customer / rider is notified.
- A ticket turns **late** (red) when it has sat in `preparing` longer
  than the item's prep time (default 15 minutes). If tickets are going
  red, the problem is the pass, not the screen — call it out.
- The new-ticket sound fires on every accepted order. If the sound
  stops, check the Reverb connection first (`php artisan reverb:start`
  running, browser console for WebSocket errors) — the tickets still
  arrive, just silently.
- A bumped ticket that nobody collects goes stale in `ready`. After 15
  minutes in `ready`, call the customer; do not re-fire the food
  without asking them.

## 6. Daily close (cash drawer / shift reconciliation)

1. Sales → **Close shift**.
2. Count the drawer and enter the **counted cash**.
3. The system shows:
   - **Expected cash** = opening float + cash sales − cash refunds − cash paid out
   - **Counted cash** = what you counted
   - **Difference** = counted − expected
4. A difference of zero is the normal case. A small difference (a
   dropped coin, a mis-count) is noted in the close note and the shift
   still closes. A large or repeated difference is an admin matter —
   do not adjust the expected figure to match the count; the difference
   is the record.
5. Card / wallet payments never enter the drawer count — they reconcile
   against the Stripe / JazzCash / Easypaisa dashboards, not the till.
6. Print the shift report (Admin → Reports → Shifts) and file it with
   the counted cash.

## 7. Image Studio (menu photos)

1. Admin → Image Studio → pick an item. The prompt builder offers dish,
   angle, presentation, background, lighting and mood — the **brand
   style lock** is appended automatically so the whole menu looks like
   one photo shoot.
2. **Generate 4 variants.** They arrive as `pending` rows — nothing
   goes live yet.
3. Click a variant to zoom and compare it side-by-side with the current
   image. **Refine** it ("make the cheese meltier") or regenerate.
4. **Approve** only after confirming the image matches the actual
   recipe (the checkbox is mandatory). Approving supersedes the
   previously approved image for that angle; the old one stays in
   history for one-click revert.
5. **Bulk generate** for items missing images shows a cost estimate
   first — check it against the monthly image budget before starting.
   The Fake driver costs nothing and is for local development only.

## 8. When something goes wrong

| Symptom | Check first |
|---|---|
| Online checkout fails for everyone | Branch open hours / holiday flag; then `storage/logs/laravel.log` |
| Orders not reaching the kitchen screen | Reverb running? `php artisan reverb:start`; browser WebSocket errors |
| Queue stuck (emails/SMS not sending, images not generating) | Horizon running? Failed jobs in `/horizon` |
| Card payment stuck in `pending` | Stripe dashboard → webhook deliveries; check `STRIPE_WEBHOOK_SECRET` |
| "We do not deliver to that spot yet" | Delivery zone radius/polygon for the branch; customer coordinates |
| A price looks wrong on the menu | Admin → Activity log → `items.base_price_minor.changed` shows who changed it and when |
| A salesperson sees another salesperson's figures | That is a bug, not a setting — sales sees only `salesperson_id = self` by policy; report it |
| Cannot log in | Account `is_active`? Wrong branch? Password reset from Admin → Staff |

## 9. Weekly / monthly

- **Weekly:** review low-availability items, the top-10 sellers, and
  peak hours (Admin → Dashboard / Reports). Adjust prep staffing to
  the peak, not the average.
- **Monthly:** tax report (Admin → Reports → Tax), image-generation
  spend vs budget, promo usage vs caps, and a backup restore test
  (see [`deployment.md`](deployment.md) §8).
- **Quarterly:** review roles and PINs — remove staff who left, rotate
  the manager PIN, rotate Reverb and webhook secrets.

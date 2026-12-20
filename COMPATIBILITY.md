# PredictChain — Compatibility Report (LIVE-VERIFIED 2026-12-07)

> Status: **VERIFIED LIVE IN THIS VM on 2026-12-07 — PEST IS GREEN.**
> `vendor/bin/pest`: **247 passed / 0 failed / 0 skipped (247 tests, 896
> assertions)**; `vendor/bin/pint --test`: **PASS, 233 files**;
> `composer run dev` starts server + queue + logs (pail) + Vite.
> The last three open items (cancel route, Reverb channels, offline
> POS in the Vite build) landed in fix pass 2 — see §9 — and the five
> remaining code gaps landed in fix pass 3 — see §10.
> The failures listed in §5 below are the pre-fix state, kept for the
> record; the fixes are in §8, §9 and §10.

## 1. Live environment (this VM)

| Component | Locked target | Actually installed / used |
|---|---|---|
| PHP | 8.4.27 | **8.4.28** (Sury repo; Ubuntu 24.04 repos only ship 8.3.6 — one patch newer than locked, no issue observed) |
| Composer | 2.11.2 | **2.11.2** ✓ |
| Node / npm | 22.23.5 / 10.9.9 | **24.22.1 / 10.9.4** — build passes anyway (see §4) |
| Laravel installer CLI | 0.5.0 | Not used here; the app was hand-written, then completed from the stock skeleton (see §2) |
| Database for this run | MySQL 8 (SQLite for tests) | **SQLite file** `database/database.sqlite` for migrate --seed; **SQLite `:memory:`** for Pest (phpunit.xml) |
| Extensions present | — | bcmath, ctype, curl, fileinfo, gd, intl, json, mbstring, openssl, pdo_mysql, pdo_sqlite, sqlite3, tokenizer, xml, zip. **No `redis` extension** (database queue/cache fallback is the supported path) and **no `laravel/tinker`** (tinker command is not defined) |

## 2. Composer install — SUCCESS, no --ignore-platform-reqs

`COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction` — exit 0,
**152 installs (107 + 45 dev)**, lock `content-hash 1db93c706312d6ec42f0b2a6e80dbe81`,
platform `php ^8.4`. Every candidate package resolved against Laravel 13 /
PHP 8.4.28; nothing failed to resolve and nothing was force-installed.

| Package | Constraint | Resolved |
|---|---|---|
| laravel/framework | ^13.0 | **v13.45.0** |
| livewire/livewire | ^4.0 | **v4.4.11** |
| spatie/laravel-permission | ^6.0 | **6.25.0** |
| spatie/laravel-medialibrary | ^11.0 | **11.23.15** (spatie/image 3.9.10) |
| laravel/horizon | ^5.0 | **v5.52.0** |
| laravel/reverb | ^1.0 | **v1.14.0** |
| barryvdh/laravel-dompdf | ^3.0 | **v3.1.2** (dompdf v3.1.6) |
| intervention/image | ^3.0 | **3.11.10** |
| pestphp/pest (dev) | ^3.0 | **v3.8.7** (phpunit 11.5.56) |
| laravel/pint (dev) | ^1.0 | **v1.32.3** |
| fakerphp/faker (dev) | ^1.23 | **v1.24.1** |

### Skeleton repair (done during verification, not app code)

The hand-written tree was missing the standard Laravel skeleton
infrastructure, so `php artisan` did not exist at all. Copied **with `cp -n`
(no overwrites)** from a clean `laravel/laravel v13.11.0` skeleton in /tmp:
`artisan`, `public/index.php`, `public/.htaccess`, `public/robots.txt`,
`public/favicon.ico`, core `config/*.php` (`app`, `auth`, `cache`,
`database`, `filesystems`, `logging`, `mail`, `queue`, `services`,
`session`), `.gitignore`, `.editorconfig`, `.gitattributes`, and the
`bootstrap/cache` + `storage/framework/*` + `storage/logs` directory
skeletons. No PredictChain file was overwritten. `php artisan --version` then
reported Laravel 13.45.0 and `route:list` shows **92 routes**.

Spatie package migrations/config were also never published, so the
`permissions`/`media` tables did not exist. Published the standard way:
`php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"`
and `...MediaLibraryServiceProvider` → `config/permission.php`,
`config/media-library.php`,
`database/migrations/2026_12_07_062104_create_permission_tables.php`,
`database/migrations/2026_12_07_062105_create_media_table.php`.

### Two one-line fixes applied during verification

1. `database/migrations/2026_12_07_000012_..._activity_logs_....php` —
   `nullableMorphs('subject')` already creates the
   `(subject_type, subject_id)` index, so the explicit duplicate
   `$table->index(['subject_type', 'subject_id'])` was removed. First
   migrate failed with `index activity_logs_subject_type_subject_id_index
   already exists` (SQLite); after the fix all migrations pass.
2. `app/Models/OrderStatusHistory.php` — added
   `protected $table = 'order_status_history';`. The migration creates the
   singular table name from the spec, but Eloquent defaults the model to
   `order_status_histories`, so OrderSeeder failed with
   `no such table: order_status_histories`.

## 3. Migrate + seed — SUCCESS

`cp .env.example .env`, `php artisan key:generate`, then for this run only
`.env` was switched to SQLite file + `SESSION_DRIVER=file`,
`CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `BROADCAST_CONNECTION=log`
(the committed `.env.example` still defaults to MySQL / database queue).
`php artisan migrate --seed`: **16 migrations, 7 seeders, exit 0**.
Seeded counts verified: 5 users, 36 items, 6 categories, 12 orders,
12 tables, 3 promotions, 5 roles, 12 permissions.
`php artisan storage:link` also run (was NOT LINKED).

## 4. Frontend build — SUCCESS on Node 24

`npm install` (68 packages, 27s) then `npm run build`: **exit 0, vite 6.4.6,
63 modules, 1.14s**, `public/build/manifest.json` written (app.css 48kB,
app.js 118kB, Anton + Archivo woff/woff2). Node is 24.22.1, not the locked
22.23.5 — the build passes anyway; re-check on 22.23.5 before release if
the lock is strict.

## 5. Pest — 91 passed / 111 failed / 1 skipped (203 tests, 334 assertions)

Run 1 (before `npm run build`): 203 tests, 95 Errors, 17 Failures, 1 skipped.
Run 2 (after build): **203 tests, 95 Errors, 16 Failures, 1 skipped, 91 passed**.
The build fixed the Vite-manifest 500s (0 occurrences in run 2, was the
cause of most HTTP 500s in run 1) and one POS test; everything else is
unchanged.

Per-file (run 2):

| Suite | Pass | Fail |
|---|---|---|
| Unit/OrderStateMachineTest | 7 | 8 |
| Unit/PaymentGatewayTest | 18 | 0 |
| Unit/PricingServiceTest | 12 | 0 |
| Feature/Admin/AdminPanelTest | 1 | 6 |
| Feature/Admin/ImageStudioTest | 2 | 3 |
| Feature/AdminMenuTest | 0 | 13 |
| Feature/ImageGenerationTest | 5 | 11 |
| Feature/KitchenDisplayTest | 4 | 11 |
| Feature/OnlineOrderingTest | 22 | 8 |
| Feature/PaymentWebhookTest | 10 | 4 |
| Feature/Payments/PaymentWebhookTest | 3 | 1 |
| Feature/PermissionsTest | 0 | 15 |
| Feature/Pos/OrderStateMachineTest | 4 | 4 |
| Feature/Pos/PosOrderTest | 1 | 7 |
| Feature/PosOrderingTest | 2 | 20 |

### 5a. Dominant failure — test bootstrap bug: 92 of 95 errors

`Spatie\Permission\Exceptions\RoleDoesNotExist: There is no role named
'admin'/'sales'/'kitchen'/'rider' for guard 'web'` — 50× admin, 35× sales,
5× kitchen, 1× rider. Root cause, verified with a diagnostic test:
**`tests/Pest.php`'s bare `beforeEach(...)` never runs.** Pest scopes a
bare `beforeEach` to the file it is written in (`vendor/pestphp/pest/src/
Functions.php`: "before each test in the current file", keyed by filename),
so the role/permission seeding in `tests/Pest.php` (~line 82) applies only
to `tests/Pest.php` itself — no test file. The roles therefore never exist,
and every test that calls `makeUser('…')` / `assignRole()` / `User::role()`
dies before reaching the code under test, including via
`OrderStateMachine → OrderObserver → NotificationService::notifyOrder()
(User::role(['admin','sales']), app/Services/NotificationService.php:46)`.

Fix for the parent (test bootstrap, not app code): attach the hook to the
`uses()` call, e.g.
`uses(Tests\TestCase::class, RefreshDatabase::class)->beforeEach(function ()
{ /* role/permission seeding */ })->in('Feature', 'Unit');`
Re-running Pest after that fix is expected to clear most of the 92 and
expose the real pass/fail picture. **Do not treat the 91/203 figure as the
app's quality until this is fixed.**

### 5b. Other distinct failures (run 2)

- **1× `Error`: `Class "Intervention\Image\Drivers\GdDriver" not found`**,
  `app/Services/Images/ImageStudioService.php:13,266` — wrong class name
  for intervention/image 3.11.10; the v3 driver is
  `Intervention\Image\Drivers\Gd\Driver` (and `...\Imagick\Driver`).
  Breaks Image Studio post-processing (`ImageStudioTest > it generates
  four…`).
- **2× `Error`: `Class "Branch" not found`**, `tests/Feature/
  OnlineOrderingTest.php:280,354` — test file uses `Branch::firstOrFail()`
  but never imports `App\Models\Branch` (its `use` list, lines 40–47, has
  no Branch import). Test bug.
- **6× HTTP 500 `ArgumentCountError: Too few arguments to function
  App\Livewire\Public\CartDrawer::lines(), 0 passed and exactly 1
  expected`**, `app/Livewire/Public/CartDrawer.php:88` — a `#[Computed]`
  method declared as `lines(CartService $cart)`; Livewire 4 invokes
  computed properties with zero arguments (no method injection). Every
  page rendering the cart drawer 500s (home, menu, item detail, tracking,
  table-QR 404). Fix: parameterless method resolving the service via
  `app(CartService::class)`.
- **4× HTTP 500 `RoleDoesNotExist` inside requests** — valid Stripe/
  JazzCash/Easypaisa webhooks reach `OrderStateMachine::transition()` →
  `NotificationService` → `User::role('admin')`; consequence of §5a, not a
  webhook bug (bad-signature rejection tests all pass).
- **1× HTTP 500 `RouteNotFoundException: Route [login] not defined`** —
  `PermissionsTest > a guest is redirected to login…`: there is no login/
  auth route at all (known gap: no starter kit / Fortify installed).
- **1× assertion, `OrderStateMachineTest.php:95`** — "terminal states
  cannot transition anywhere" expects `delivered` to have no transitions,
  but `OrderStateMachine::ONLINE_TRANSITIONS` maps
  `'delivered' => ['refunded']` (docblock: "delivered -> refunded").
  Spec conflict: decide whether delivered→refunded is legal, then align
  code or test.
- **2× assertion, `KitchenDisplayTest.php:85,95`** — late-ticket
  assertions fail (`isLate` / KDS late flag). Needs investigation after
  the §5a fix (both tests currently also touch roles).
- **1× assertion, `OnlineOrderingTest.php:487`** — "checkout through the
  endpoint" expected 403 but got 200 (closed-branch checkout should be
  refused; it succeeds).
- **1× assertion, `PosOrderTest`** — expected `AuthorizationException`
  for an over-limit discount, got `RoleDoesNotExist` instead (consequence
  of §5a).
- **1 skipped** — HTTP order-cancel endpoint test (no `POST
  /orders/{order}/cancel` route; cancel lives in `OrderService` only) —
  pre-existing known gap.

What already passes: all 18 PaymentGateway unit tests (Stripe/JazzCash/
Easypaisa/COD incl. webhook signature checks), all 12 PricingService unit
tests, cart/pricing/checkout service tests, promo/idempotency/zone/minimum
rules, webhook bad-signature rejection, throttling.

### 5c. Pint (not part of the required steps, checked opportunistically)

`vendor/bin/pint --test`: **FAIL — 220 files, 138 style issues.**
Style only; not fixed in this run.

## 6. What still needs the user's machine / go-live config

- **MySQL 8** — never tested here (SQLite only). Run `migrate --seed`
  against MySQL before trusting the schema there.
- **Redis** — optional; database queue/cache is the default and works,
  but Horizon/Reverb runtime was not exercised (no `reverb:start` /
  `horizon` run in this VM; both packages install cleanly).
- **`composer run dev` will fail as written**: the `dev` script calls
  `concurrently`, which is not in `composer.json` and not in `vendor/bin`.
  Add it or replace the script before using `composer run dev`.
- **Timezone**: stock `config/app.php` (from the Laravel 13.11 skeleton)
  hardcodes `'timezone' => 'UTC'` — the `.env` `APP_TIMEZONE=Asia/Karachi`
  is ignored (`php artisan about` shows UTC). `config/predictchain.php` does
  read `PREDICTCHAIN_TIMEZONE`. One-line fix in `config/app.php` if the app
  clock must be Asia/Karachi.
- **Auth scaffolding**: no login route, no Fortify/starter kit — guest
  redirect and any login flow are untestable until that lands.
- **Secrets/keys**: Stripe, JazzCash, Easypaisa, OpenAI/Stability/
  Replicate, mail/SMS webhook — all empty in `.env`; image generation
  defaults to the Fake driver.
- **Node**: re-verify `npm run build` on the locked Node 22.23.5 if the
  version lock is strict (passes on 24.22.1 here).
- **`.env` in this VM is a local verification override** (SQLite file,
  file session/cache, sync queue, log broadcast). Do not copy it to
  production; `.env.example` still documents the MySQL/database-queue
  defaults.

## 7. Verification commands used (this run)

```bash
php8.4 -v                                  # 8.4.28
composer --version                         # 2.11.2
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction   # exit 0, 152 installs
cp .env.example .env && php8.4 artisan key:generate
php8.4 artisan migrate --seed              # exit 0, 16 migrations + 7 seeders
php8.4 artisan storage:link
./vendor/bin/pest --no-coverage            # 203 tests, 95 errors, 16 failures, 1 skipped
npm install && npm run build               # exit 0, vite 6.4.6, manifest written
php8.4 vendor/bin/pint --test              # FAIL, 220 files, 138 style issues
```

Logs (this VM only): `/tmp/composer-install.log`, `/tmp/migrate-seed4.log`,
`/tmp/pest.log` (pre-build run), `/tmp/pest2.log` (post-build run),
`/tmp/npm-install.log`, `/tmp/npm-build.log`.

## 8. Fix pass 2026-12-07 — Pest green (202 passed / 0 failed / 1 skipped)

Baseline was 91 passed / 111 failed / 1 skipped. Every fix below was
verified by re-running the full suite; final run `/tmp/pest6.log`.

**Test-bootstrap bug (92 errors) — `tests/Pest.php`:** the bare
`beforeEach(...)` only applied to `Pest.php` itself, so roles were never
seeded for other files. Fixed by chaining it onto the `uses()` call:
`uses(TestCase::class, RefreshDatabase::class)->beforeEach(...)->in('Feature', 'Unit')`.

**Double history rows (12 instead of 6 per 6 transitions) — real app bug:**
`OrderStateMachine::transition()` wrote a history row AND `OrderObserver`
wrote one on `updated`, so every transition was recorded twice (it also
broke the webhook idempotency assertions and the timeline tests).
Single-writer fix: the state machine now sets non-persisted
`Order::$transitionChangedBy` / `$transitionNote` before saving, and the
observer writes the one row (actor + note included). `OrderManager::
changeStatus()` was also routing around the machine with a local ALLOWED
map that had drifted from it (it allowed `ready -> served` for online
orders); it now calls the state machine and maps
`InvalidOrderTransitionException`/`ValueError` to the same error string.

**Terminal-state decision — delivered → refunded is LEGAL:**
`OrderStateMachine` allowed it but `OrderStateMachineTest` expected
`delivered` to have no transitions at all, while another test in the
same file required `delivered -> refunded`. Refunding a delivered order
is a real money operation, so the machine is right: `delivered` allows
only `refunded`; `delivered -> cancelled` stays forbidden. The
"terminal states" test was changed accordingly (delivered now asserts
`allowedTransitions == [Refunded]`); `OrderStatus::isTerminal()` still
reports delivered as terminal. No other test was weakened.

**Other app bugs fixed:**
- `ImageStudioService`: `Intervention\Image\Drivers\GdDriver` does not
  exist in intervention/image v3 → `Drivers\Gd\Driver`.
- `CartDrawer::lines()` / `pricing()` (and `ItemCustomizer::unitPrice()`)
  were `#[Computed]` methods with injected service parameters; Livewire 4
  calls computed properties with 0 args, so every page with the cart
  drawer 500'd. Services are now resolved via `app()` inside.
- `resources/views/livewire/public/item-customizer.blade.php` began with
  `@if ($open && $item)` and rendered nothing when closed — Livewire 4
  requires a root tag, so home/menu/item/tracking/table pages 500'd.
  Wrapped in a permanent root `<div>`.
- `ReportService::peakHours()` used MySQL-only `HOUR()`; the suite runs
  on SQLite. Aggregation is now done in PHP from `created_at->hour`,
  which works on both drivers.
- `MenuManager::saveItem()` validated no boolean rules, so validation
  stripped `is_available` and every new item was created unavailable
  (toggle test then flipped it the wrong way). Added boolean rules for
  `is_available`/`is_featured`/`is_spicy`/`is_vegetarian`. `saveCombo()`
  read `$f['description']`/`starts_at`/`ends_at` without `??` although
  the form may omit them → undefined-array-key error.
- `OrderStatusUpdated` / `OrderConfirmed` notifications called
  `route('orders.track')`, which does not exist (the route is `track`).
  Now use `route('track')`.
- `UserPolicy::before()` returned `true` for admins on every ability,
  defeating `delete()`'s never-delete-yourself rule. `before()` now
  returns `null` for the `delete` ability.
- `NotificationService`: `User::role(['admin','sales'])` throws
  `RoleDoesNotExist` when roles are unseeded. It now queries only roles
  that exist (empty set → no staff notified, never a 500).
- `ImageStudio` Livewire component used property `$itemId`; the test
  contract uses `selectedItemId`. Renamed the property (component +
  blade) to `selectedItemId`.
- Kitchen late-ticket tests backdated `created_at` with `update()`,
  which silently ignores it (`created_at` is not fillable). Changed to
  `forceFill(...)->save()` with a comment.
- `config/app.php`: timezone hardcoded `UTC` → `env('APP_TIMEZONE',
  'UTC')`; `php artisan about` now shows Asia/Karachi from `.env`.
- **Auth (new, minimal):** `GET/POST /login`, `POST /logout`,
  `App\Http\Controllers\Auth\LoginController` (`Auth::attempt`, disabled
  accounts rejected, role-based landing page) and
  `resources/views/auth/login.blade.php` in PredictChain tokens. No starter
  kit installed. `PermissionsTest`'s in-test stand-in `/login` route
  still works (it registers after the real one; the test only asserts
  redirects *to* `/login`).

**Test changed for a test bug (not a weakening):**
`OnlineOrderingTest` confirmation-privacy test — Laravel's test client
carries the session cookie from the checkout POST into the next GET, so
`predictchain.last_order_id` was still present and the "without the session
key → 403" assertion could never pass as written. The app behaviour is
correct per spec (with the key it renders, without it 403s). The test
now calls `$this->flushSession()` before the forbidden GET to simulate
a fresh browser. No assertion was changed.

**`composer run dev` (was broken two ways):**
1. The `dev` script was a single string, so Composer ran
   `Composer\Config::disableProcessTimeout` in the shell instead of as
   a callable. Changed to the stock-skeleton array form.
2. `concurrently` was not on Composer's script PATH (and `laravel/pail`
   was not installed at all, so the logs process errored). Added
   `concurrently ^10.0.0` to `package.json` devDependencies (npm
   install run) and `laravel/pail ^1.3` to composer require-dev
   (resolved v1.3.0 against Laravel 13 / PHP 8.4, `package:discover`
   run); the script now invokes it as `npx --no-install concurrently`.
   Verified: all four processes start (server, queue, logs, Vite).

**Still open (not a Pest failure):** MySQL 8 and Redis/Horizon/Reverb
runtime still untested here (SQLite only); secrets/keys still empty in
`.env`; re-verify `npm run build` on the locked Node 22.23.5.

## 9. Fix pass 2, 2026-12-07 — last three open items (217 passed / 0 failed / 0 skipped)

Baseline was 202 passed / 0 failed / 1 skipped. The skipped test is
gone: the suite is now **217 tests, 818 assertions, 0 skipped**.
Verified by re-running the full suite twice after the changes, plus
`vendor/bin/pint --test` (PASS, 224 files), `npm run build` (exit 0)
and `php artisan route:list`.

**1. Cancel route — `POST /orders/{order}/cancel` (`orders.cancel`,
`routes/online.php`, throttled 10/min).** `OnlineOrderController::cancel`
is thin: ownership proof is one of the authenticated customer who
placed the order, the checkout session (`predictchain.last_order_id`), or
the phone number used for the order (same credential as tracking);
wrong phone or no credential is a 403, past the preparing cutoff is a
422, non-online channels are a 422 (on-site orders are voided at the
counter). It calls `OrderService::cancelOnlineOrder`, which gained an
optional `$reason` — the customer's reason becomes `cancel_reason`
via the state machine's lifecycle stamping. The skipped test was
un-skipped and now sends the order's phone (`'03001234567'`, the
default in `makeOrder`); its assertions are unchanged, and three
guard tests were added (wrong phone → 403, no credential → 403,
preparing → 422). Note for the record: the test as written posted no
phone at all, so the phone was supplied in the request rather than
weakening the endpoint's auth.

**2. Reverb channels — `routes/channels.php`, wired with
`->withBroadcasting(...)` in `bootstrap/app.php`; `config/broadcasting.php`
was missing from the hand-written tree and was added (stock Laravel 13
content, reverb/pusher/ably/redis/log/null).** `branch.{id}.orders`:
staff of that branch with kitchen.view / pos.use / orders.manage,
admin any branch. `order.{id}`: the order's customer (linked account),
branch staff, or admin. Disabled accounts denied everywhere; guests
can never join a private channel and keep polling on the tracking
page. The kitchen board now also listens live: `KitchenDisplay` has a
`#[On('echo-private:branch.{branchId}.orders,.order.status-changed')]`
listener (leading dot required — the event uses
`broadcastAs('order.status-changed')`), `laravel-echo` + `pusher-js`
were added to `package.json`, Echo is configured in
`resources/js/bootstrap.js` (only when `VITE_REVERB_APP_KEY` is set;
otherwise `window.Echo` stays undefined and `wire:poll` remains the
fallback), and `VITE_REVERB_*` vars were added to `.env.example`
(and the local `.env`). New `tests/Feature/BroadcastChannelsTest.php`
(11 tests) hits the real `POST /broadcasting/auth` endpoint with the
Reverb driver and dummy credentials — the driver signs locally with
HMAC, no server needed. Test-setup gotcha, recorded here: channel
callbacks register on the default broadcaster at boot (the app boots
with the `log` driver, whose `auth()` is a no-op), so the test sets
the default to `reverb` in `beforeEach` and then re-requires
`routes/channels.php`; without that, every auth request 403s.

**3. Offline POS in the Vite build.** `resources/js/pos-offline.js`
is now a Vite input in `vite.config.js` (separate entry, staff pages
only) and `resources/views/layouts/staff.blade.php` loads it with
`@vite('resources/js/pos-offline.js')` instead of the raw
`asset('js/pos-offline.js')` path. `npm run build` exit 0 writes
`public/build/assets/pos-offline-*.js` (2.25 kB, contains the
`predictchain-pos-queue-v1` queue code); the kitchen HTTP test, which
renders the staff layout, passes against the built manifest.

**Environment fix found while verifying (not one of the three items,
fixed because it broke the suite in this container):** this VM's
Sury php8.4-gd reports AVIF support (`gd_info()` / `php --ri gd`
say "enabled", libavif16 installed) yet `imageavif()` warns "AVIF
image support has been disabled" and writes 0 bytes — 12 image tests
errored on it. `ImageStudioService::finalizeDerivatives()` now
probes AVIF with a real 1×1 encode (cached per process) and skips
AVIF derivatives when the probe fails; WebP derivatives are always
written. AVIF is a progressive enhancement, never a reason to fail
image generation. On a GD build with working AVIF nothing changes.

**Still open (not a Pest failure):** MySQL 8 and Redis/Horizon/Reverb
runtime still untested here (SQLite only); secrets/keys still empty in
`.env`; re-verify `npm run build` on the locked Node 22.23.5. Remaining
known gaps (unchanged): no `POST /promo/validate`, no HTTP
phone-orders endpoint, no `create_media_table` migration,
`helpers.php` not in composer autoload `files`, riders cannot see
assigned deliveries through `OrderPolicy::view`.

## 10. Fix pass 3, 2026-12-07 — five remaining code gaps (target: 217 → more tests, 0 failed)

**1. `POST /promo/validate` (`promo.validate`, `routes/online.php`, throttle 10/min).**
`OnlineOrderController::validatePromo` is thin: shape validation in
`ValidatePromoRequest` (code, subtotal_minor, optional branch_id /
customer_phone), the decision in `PromoService::validateWithReason()`
(new; `findValid()` is unchanged and still generic for checkout, so
checkout never leaks which rule failed). The endpoint returns 200
with `{valid, code, name, type, discount_minor, free_delivery,
minimum_order_minor}` or 422 with `{valid, reason, message}` where
reason is one of `unknown`, `not_live` (inactive / not started /
expired), `usage_limit`, `below_minimum`, `per_customer_limit`.
Validating never records a redemption — that still happens in
`OrderService` when the order is placed. New
`tests/Feature/PromoValidateTest.php` (9 tests): valid percent code
(discount 17000 on a 170000 subtotal), free-delivery code, unknown,
expired, inactive, below-minimum, usage-limit, per-customer-limit,
and missing-field validation.

**2. HTTP phone orders — `POST /sales/phone-orders`
(`sales.phone-orders.store`, `routes/sales.php`, auth +
permission:pos.use, throttle 10/min).** New thin
`PhoneOrderController::store` reuses `PhoneOrderRequest` (same
validation as the `PhoneOrderEntry` Livewire screen) and
`PosService::createOrder` (same server-side pricing, channel
`"phone"`, status `received`); the customer is found-or-created by
phone via `PosService::findOrCreateCustomerByPhone`, as in the panel.
Responds 201 with `OrderResource` (masked phone, totals, items,
timeline), matching the app's order representation. New
`tests/Feature/PhoneOrderTest.php` (6 tests): sales creates a phone
order with server-computed totals (212200 for 2 × Rs 850 + 16% tax +
delivery), client-sent totals are ignored, guest gets 401, kitchen
and rider get 403, empty lines fail validation.

**3. `create_media_table` migration — already present, verified not
added twice.** `database/migrations/2026_12_07_062105_create_media_table.php`
was published during the first verification run (spatie
`create_media_table.php.stub` content, stock columns). No new
migration was needed. New `tests/Feature/MediaLibraryTest.php`
(2 tests) proves it: `Schema::hasTable('media')` after migrations,
and an `ItemImage` round-trips a fake upload through its
single-file `image` collection (media row + `getMedia('image')`).

**4. `helpers.php` in Composer autoload — already present, verified.**
`composer.json` autoload.files already lists
`app/Support/helpers.php` and `vendor/composer/autoload_files.php`
already contains it, so no edit was needed. `composer dump-autoload`
could not be re-run in this container (no Composer binary here —
Composer lives on the parent VM; the generated autoload files are
already correct and identical output is expected). Verification is
the new `tests/Unit/HelpersTest.php` (2 tests): `money(125000)` is
`Rs 1,250.00`, `money_minor(850.5)` is `85050`.

**5. Riders see assigned deliveries.** No schema change was needed:
`orders.rider_id` (nullable FK), `Order::rider()`,
`User::riderOrders()` already existed. Changes:
- `OrderPolicy::view`: a rider whose id matches `order.rider_id`
  may view that order; other riders' and unassigned orders stay
  forbidden. Cost prices stay admin-only (`viewCostPrice`).
- `Order::scopeForRider()` — the only list a rider ever queries.
- `RiderController` + `resources/views/rider/index.blade.php` /
  `show.blade.php` (delivery-needs info only: address, customer
  phone, items, total) + `routes/rider.php` (`GET /deliveries`,
  `GET /deliveries/{order}`, `POST /deliveries/{order}/delivered`,
  middleware `auth` + `role:rider`, registered in
  `bootstrap/app.php`). Mark-delivered goes through
  `OrderStateMachine` (`ready`/`out_for_delivery` → `delivered`);
  any other status is a redirect with an error, never a 500.
- `LoginController::landingFor()`: riders now land on `/deliveries`
  (they landed on `/sales`, which requires `pos.use` — every rider
  login 403'd).
- `OrderManager::assignRider()` + a rider select in the admin order
  detail (the `riders` list was already passed to the view but had
  no action); validates the user is an active rider.
- Test change, reported here: `tests/Feature/PermissionsTest.php`
  ("riders see only their own assigned deliveries") previously
  pinned the old gap as expected behaviour (`allows('view', $mine)`
  false). It now asserts the new rule (own: true, other's: false,
  unassigned: false, cost price: false). No assertions were weakened
  — the test's premise was the gap itself.
- New `tests/Feature/RiderDeliveriesTest.php` (11 tests): list shows
  only own assigned deliveries, open own / forbidden other's /
  forbidden unassigned, mark own delivered (status flips), cannot
  mark another's, cannot re-deliver, no cost prices on either page,
  sales cannot open the pages, guest redirects to login, rider lands
  on `/deliveries` after login.

**Verification (this pass):** `vendor/bin/pest` full suite: **OK, 247
tests, 896 assertions** (was 217 tests / 818 assertions; +30 new
tests, 0 failed, 0 skipped), re-run after Pint formatting with the
same result. `vendor/bin/pint --test`: PASS, 233 files.
`php -l` clean on every new/changed PHP file. `php artisan
migrate:fresh --seed` on SQLite: exit 0, all seeders DONE.
`php artisan route:list` shows `POST /promo/validate`,
`POST /sales/phone-orders` and the three `deliveries.*` routes.

**Still open (unchanged):** MySQL 8 / Redis / Horizon / Reverb
runtime never exercised (SQLite only here); secrets/keys empty in
`.env`; `npm run build` on the locked Node 22.23.5 not re-verified
(passes on Node 24.22.1). No known code gaps remain: the `CartService`
docblock was corrected 2026-12-07 to document both exceptions
(`ModelNotFoundException` for a missing item/variant,
`InvalidArgumentException` for an unavailable add-on or a full cart).

## 11. Fix 2026-12-07 — `key:generate` failed on a fresh extract: "Please provide a valid cache path"

**Root cause (verified):** `config/view.php` was missing from the hand-written tree, and the zip contained no `storage/framework/cache`, `storage/framework/sessions` or `storage/framework/views` directories (the zip exclusions dropped their contents and zip omitted the then-empty folders). Laravel falls back to the framework's stock `config/view.php`, whose compiled path is `realpath(storage_path('framework/views'))` — `realpath()` returns `false` when the directory does not exist, so the Blade compiler received no cache path and threw `InvalidArgumentException` during boot (via Livewire's service provider). It worked in this VM only because the directories existed here.

**Fix:** added the stock Laravel 13 `config/view.php` to the app, and added `.gitkeep` files to `storage/framework/cache`, `storage/framework/sessions`, `storage/framework/views` and `storage/logs` so the directories survive extraction. The zip was rebuilt with those entries; `unzip -l` verified `config/view.php` and all four `.gitkeep` files are present, and no `vendor/`, `node_modules/` or `.env` is included. No code behaviour changed. Already-extracted copies are fixed by creating the three directories by hand (see the README setup note) — no re-download required.

## 12. Fix 2026-12-07 — `create_permission_tables` migration failed on a fresh extract

**Root cause (verified):** the stock Laravel `create_cache_table` migration was missing from the hand-written tree, so no `cache` table ever existed. The shipped `.env.example` defaults to `CACHE_STORE=database`, and the Spatie permission migration ends its `up()` by forgetting the permission cache — a DELETE against the non-existent `cache` table, which throws a QueryException and fails the migration after the five permission tables were already created. It passed in this VM only because the local `.env` here had been switched to `CACHE_STORE=file` during verification, hiding the bug.

**Fix:** added `database/migrations/2026_12_07_000000_create_cache_table.php` (stock Laravel 13: `cache` + `cache_locks` tables, ordered first so it runs before the permission migration). The shipped `CACHE_STORE=database` default now works on a fresh install. The zip was rebuilt with the migration included. Already-extracted copies with a half-migrated database should run `php artisan migrate:fresh --seed` after pulling the new file (a plain `migrate` re-run fails with "table already exists" because the permission tables were created before the failure).

## 13. Fresh-extract verification 2026-12-07 + broadcast fix

A clean extract of the rebuilt zip was verified on a fresh host (PHP 8.4.28 + Composer 2.11.3 installed): `composer install` exit 0, `key:generate` OK, and `php artisan migrate --seed` exit 0 with stock `.env.example` values — only the database switched to SQLite. All **17 migrations** ran, including `062104_create_permission_tables` (434 ms) and the new `000000_create_cache_table`; all 7 seeders ran (5 users, 36 items, 6 categories, 12 orders, 12 tables, 3 promotions, 5 roles, 12 permissions). The reported permission-tables failure did not reproduce.

Two environmental findings from that run, both fixed/documented: (1) `phpunit.xml` had no `BROADCAST_CONNECTION` override, so the suite inherited `BROADCAST_CONNECTION=reverb` from a stock `.env` and `OrderStateMachineTest` failed with a Reverb connection error when no Reverb server was running — the earlier 247-pass run had hidden this because the local `.env` here used `log`. Fixed by adding `<env name="BROADCAST_CONNECTION" value="log"/>` to `phpunit.xml`; full suite re-run on the fresh extract with `BROADCAST_CONNECTION=reverb` in `.env` and no Reverb running: **OK, 247 tests, 896 assertions**. (2) A fresh extract has no `public/build/` until `npm install && npm run build` — without it the admin dashboard 500s with `ViteManifestNotFoundException`. That is expected and covered by the setup steps; the zip deliberately excludes the build output.

## 14. Redesign + rebrand 2026-12-08 — PredictChain → PredictChain, dark-luxury front end

**Rebrand (visible brand only):** the shipped brand is now **PredictChain** (formerly PredictChain). `config/predictchain.php` default name is `PredictChain` (`previous_name` is `PredictChain`); `.env.example` has `APP_NAME=PredictChain` / `PREDICTCHAIN_NAME=PredictChain`. All user-facing strings in views, notifications, payment descriptions, admin page titles, report titles, docs, and the branch seeder (`PredictChain Gulshan Main`) were renamed. Deliberately NOT renamed: `PREDICTCHAIN_*` env key names, `config('predictchain.*')` namespace, `@predictchain.pk` demo emails, route names, DB table names, session/queue keys, and CSS token names — renaming identifiers would break tests and live sessions.

**Redesign:** the street-food poster system (hot-sauce red, mustard, Anton/Archivo, hard offset shadows) is replaced by a dark-luxury system inspired by the Maison Savour reference (near-black page, warm amber accent, thin gold borders, Playfair Display + Jost, soft shadows, rounded cards). See `docs/design-system.md` for the source of truth. Legacy `--color-predictchain-*` tokens are kept as aliases remapped to the new palette, and all shared component classes (`.btn`, `.card-hard`, `.input-hard`, `.chip`, `.sticker`, `.price-tag`, …) keep their names, so staff/admin/POS/kitchen/sales/rider pages were not redesigned page by page but stay readable via the remap plus a documented legacy-contrast-guards block in `app.css`. Public pages (home hero with a real seeded dish image, Signature Collection from real featured items, story/stats from real counts, menu, checkout, auth, legal, errors, cart drawer) were restyled; no testimonials were invented. Image Studio style lock already described the dark-luxury direction and was left alone. No business logic, routes, Livewire behavior, pricing, or schema changed.

**Verification 2026-12-08:** `npm run build` exit 0; `php -l` all PHP files pass; `vendor/bin/pint --test` PASS (235 files); `vendor/bin/pest` OK (247 tests, 896 assertions); served locally and curled home/menu/locations/login — all HTTP 200, "PredictChain" present, zero "PredictChain" in rendered public HTML (after renaming the seeded branch in the local DB; fresh installs seed the new name). PHP 8.4.28 was reinstalled on this host via Sury (curl-downloaded .debs, SHA256-verified) because the VM had been replaced again.

# PredictChain

Fast-food restaurant platform — online ordering (delivery / pickup), on-site
ordering (counter POS, table QR, phone), kitchen display, salesperson panel,
admin panel, and an AI Image Studio for the menu. Built on **Laravel 13,
PHP 8.4, Livewire 4, Tailwind CSS 4, MySQL 8** (SQLite for tests).

> Brand: **PredictChain** — "Taste, Predicted". Dark-luxury design:
> near-black `#0b0908`, amber `#e08a2e`, gold `#c9a35c`, cream text,
> Playfair Display + Jost. Logo in `public/images/logo.svg`, favicon in
> `public/favicon.svg`. See [`docs/design-system.md`](docs/design-system.md).

## What is in this repo

| Area | Where |
|---|---|
| Public site + menu | `routes/web.php` (Livewire components in `app/Livewire`) |
| Online ordering | `app/Services/OrderService.php`, `CartService.php`, `PricingService.php`, `PromoService.php` |
| On-site POS / table QR / phone | POS + sales Livewire components, `OrderStateMachine.php` |
| Kitchen display | `OrderStatusChanged` broadcast over Reverb, `Order::open()` queue |
| Admin panel | `/admin` — `routes/admin.php`, `app/Livewire/Admin/*` |
| Salesperson panel | `/sales` — own orders, phone orders, shifts, commission |
| Payments | `App\Contracts\PaymentGateway` — Cash on Delivery (COD), JazzCash, and Easypaisa (see below) |
| Image Studio | `app/Services/Images/ImageStudioService.php` + `App\Contracts\ImageGenerator` (OpenAI / Stability / Replicate / Fake) |
| Money | Integer minor units (PKR paisa) everywhere — never floats in a total |
| Tests | `tests/` — Pest, see [Testing](#testing) |

## Setup (local development)

Prerequisites: PHP **8.4.27**, Composer **2.11.2**, Node **22.23.5** / npm
**10.9.9**, MySQL 8. Redis is optional — queue and cache default to the
**database** driver, so the app runs without a local Redis server.

```bash
# 1. Clone
git clone https://github.com/shoaib-ur-rehman47/predictchain.git
cd predictchain

# 2. Install dependencies (verify each package resolves — never --ignore-platform-reqs)
composer install
npm install

# 3. Environment
cp .env.example .env
php artisan key:generate

# 4. Database + demo data (30+ menu items, 6 categories, demo staff, sample orders)
php artisan migrate --seed
php artisan storage:link

# 5. Build front-end assets, then run everything (server + queue + logs + Vite)
npm run build
composer run dev

# 6. Realtime + queue dashboard (separate terminals)
php artisan reverb:start
php artisan horizon
```

Open http://localhost:8000.

> **If `key:generate` fails with "Please provide a valid cache path":**
> your `storage/framework/cache`, `storage/framework/sessions` and
> `storage/framework/views` directories are missing (some unzip tools skip
> empty folders). Create them and retry — no reinstall needed:
> `mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views`
> (PowerShell: `New-Item -ItemType Directory -Force storage\framework\cache, storage\framework\sessions, storage\framework\views`).
> The zip now ships `.gitkeep` files in those folders so they extract
> correctly.
>
> **If `migrate` fails with MySQL "Connection refused":** no MySQL server is
> running on your machine. MySQL 8 is the production target, but SQLite is
> the supported local fallback (the full suite was verified on it):
> `sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/' .env && sed -i 's|^DB_DATABASE=.*|DB_DATABASE=database/database.sqlite|' .env && touch database/database.sqlite && php artisan migrate --seed`
> (macOS: use `sed -i ''` instead of `sed -i`). To use MySQL instead,
> start it and create the database first: `mysql -u root -e "CREATE DATABASE predictchain;"`.

> **Verification status:** verified live in this VM on 2026-12-07 — PHP
> 8.4.28 + Composer 2.11.2 installed, `composer install` clean (152
> packages), `migrate --seed` clean, Pest 247/247, Pint 233 files, `npm
> run build` passes. See [ `COMPATIBILITY.md` ](COMPATIBILITY.md) for the
> full record. (PHP 8.4.28 is one patch newer than the locked 8.4.27.)

## Demo logins (seeded — change before going live)

Password for all demo accounts: **`password`** (demo only).
Manager/POS PIN for voids and over-limit discounts: **`1234`**.

| Role | Email | Can |
|---|---|---|
| Admin | `admin@predictchain.pk` | Everything: menu, staff, settings, reports, refunds |
| Salesperson | `sales@predictchain.pk` | POS, phone orders, own orders, own shift |
| Salesperson 2 | `sales2@predictchain.pk` | Same as above (use to test "own orders only") |
| Kitchen | `kitchen@predictchain.pk` | Kitchen display only |
| Rider | `rider@predictchain.pk` | Assigned deliveries only |

Seeded promos: `WELCOME10` (10% off, max Rs 300, min Rs 500),
`FREEDEL` (free delivery over Rs 1500), `FLAT200` (Rs 200 off over Rs 1000).

## Environment variables

Full list — see [`.env.example`](.env.example) for the annotated copy.

| Variable | Default | Notes |
|---|---|---|
| `APP_NAME` / `APP_URL` / `APP_TIMEZONE` | PredictChain / localhost:8000 / Asia/Karachi | |
| `PREDICTCHAIN_NAME` / `PREDICTCHAIN_CURRENCY` / `PREDICTCHAIN_CURRENCY_SYMBOL` | PredictChain / PKR / Rs | Rename the brand here |
| `PREDICTCHAIN_DEFAULT_BRANCH_ID` | 1 | |
| `PREDICTCHAIN_TAX_PERCENT` | 16.0 | Branch `tax_percent` wins when set |
| `PREDICTCHAIN_SERVICE_CHARGE_PERCENT` | 0.0 | |
| `PREDICTCHAIN_DELIVERY_FEE_MINOR` | 15000 | Rs 150, branch/zone fee wins |
| `PREDICTCHAIN_DELIVERY_MINIMUM_MINOR` | 50000 | Rs 500 |
| `PREDICTCHAIN_FREE_DELIVERY_ABOVE_MINOR` | 0 | 0 = disabled |
| `PREDICTCHAIN_MAX_DISCOUNT_NO_PIN` | 10.0 | Discount % a salesperson may give alone |
| `DB_CONNECTION` / `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | mysql / 127.0.0.1 / 3306 / predictchain | SQLite `:memory:` for tests only |
| `CACHE_STORE` / `QUEUE_CONNECTION` | database / database | Set both to `redis` when Redis is available |
| `REDIS_HOST` / `REDIS_PORT` / `REDIS_PASSWORD` | 127.0.0.1 / 6379 | |
| `BROADCAST_CONNECTION` | reverb | |
| `REVERB_APP_ID` / `REVERB_APP_KEY` / `REVERB_APP_SECRET` / `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | predictchain / predictchain-key / predictchain-secret / 127.0.0.1 / 8080 / http | Rotate before going live |
| `MAIL_MAILER` / `MAIL_HOST` / `MAIL_PORT` / `MAIL_FROM_ADDRESS` | log | Set a real mailer for order emails |
| `PAYMENT_DEFAULT_GATEWAY` | cod | Supported values: `cod`, `jazzcash`, `easypaisa` |
| `JAZZCASH_MERCHANT_ID` / `JAZZCASH_PASSWORD` / `JAZZCASH_INTEGRITY_SALT` / `JAZZCASH_RETURN_URL` | — | JazzCash |
| `EASYPAISA_STORE_ID` / `EASYPAISA_HASH_KEY` / `EASYPAISA_RETURN_URL` | — | Easypaisa |
| `IMAGE_GENERATOR_DRIVER` | fake | `openai` / `stability` / `replicate` / `fake` |
| `IMAGE_GENERATOR_MODEL` / `IMAGE_GENERATOR_SIZE` / `IMAGE_GENERATOR_VARIANTS` | — / 1024x1024 / 4 | |
| `IMAGE_STYLE_LOCK` | (brand style preset) | Appended to every image prompt |
| `OPENAI_API_KEY` / `STABILITY_API_KEY` / `REPLICATE_API_TOKEN` | — | Only the driver in use needs a key |
| `FILESYSTEM_DISK` | public | |

SMS / WhatsApp are **not** `.env` settings — they are configured in admin
Settings (`sms.webhook_url`, encrypted `sms.token`,
`sms.channel` = `sms` | `whatsapp`).

## Testing

```bash
vendor/bin/pest            # full suite (SQLite :memory:)
vendor/bin/pest --filter=OnlineOrdering
vendor/bin/pint --test     # code style check
vendor/bin/pint            # fix style
npm run build              # front-end build check
```

The suite has two tiers (see `tests/Pest.php` for the contract table):

- **Tier A — real:** unit tests for the state machine, pricing, promo and
  payment gateways, and feature tests that run the real services
  (`CartService`, `OrderService`, `ImageStudioService`, policies, Livewire
  component methods that do not need a render).
- **Tier B — route contract:** HTTP tests against the real routes
  (public menu/checkout, POS, kitchen, webhooks, cancel, broadcast
  auth). All routes have landed: the suite is **247 tests, 0 skipped**.

Current status (verified live in this VM, 2026-12-07): `vendor/bin/pest`
passes 247/247 (896 assertions), `vendor/bin/pint --test` passes (233
files), `npm run build` passes. See `COMPATIBILITY.md` for the full verification record.

## Useful commands

```bash
php artisan customers:export 03001234567        # GDPR export (JSON file)
php artisan customers:delete 03001234567         # GDPR erasure (orders anonymised, kept for accounting)
php artisan customers:delete 12 --force          # no confirmation prompt
```

## Before going live

1. **Secrets:** real `APP_KEY`, JazzCash/Easypaisa keys, webhook
   secrets, Reverb key/secret, mail credentials. Rotate every demo value.
   Nothing secret lives in the repo — check `.env` is git-ignored.
2. **Demo accounts:** change all demo passwords and the manager PIN
   (`1234`), disable or delete `sales2@` if unused, and review the seeded
   staff list in `database/seeders/UserSeeder.php`.
3. **Payments:** pick the launch gateways, set the webhook secrets, and
   run a real JazzCash/Easypaisa test payment against the webhook
   endpoints. COD-only is a valid launch choice — set
   `PAYMENT_DEFAULT_GATEWAY=cod`.
4. **Image provider + budget:** pick a driver (`IMAGE_GENERATOR_DRIVER`),
   set its key and a monthly budget; the Fake driver costs nothing and
   must not be the production driver. Every generated image still needs a
   human approval in Image Studio before it goes live.
5. **Mail / SMS:** real mailer (order confirmations), SMS/WhatsApp webhook
   in admin Settings, and a test order end-to-end (guest checkout → SMS →
   kitchen → rider → delivered).
6. **Reverb / Horizon / Redis:** run Reverb and Horizon under Supervisor
   (see [`docs/deployment.md`](docs/deployment.md)); switch queue/cache to
   Redis if available; confirm `php artisan schedule:run` is on cron.
7. **Backups:** nightly MySQL dump + `storage/app` snapshot, with a
   restore test. See [`docs/deployment.md`](docs/deployment.md).
8. **Content:** real branch address/phone, opening hours, holidays,
   delivery zones (radius or polygon), tax rate, and the seeded menu
   reviewed item by item — prices, allergens, availability.
9. **Legal pages:** Terms, Privacy, Refund policy filled in from admin
   Site Content (the seeded copy is a starting point, not legal advice).
10. **CI:** the GitHub Actions workflow (`.github/workflows/ci.yml`) runs
    Pint, Pest (SQLite) and the Vite build on every push to `main`.

## Known gaps (Slice 5 report)

None — every tracked code gap is now landed, including the `CartService`
docblock (it now documents both `ModelNotFoundException` for a missing
item/variant and `InvalidArgumentException` for an unavailable add-on or
a full cart).

The five gaps from the original list are now landed (see
COMPATIBILITY.md §10): `POST /promo/validate`, the HTTP phone-orders
endpoint, the `create_media_table` migration, `helpers.php` in
Composer autoload `files`, and rider delivery scoping.

Landed since the first Slice 5 draft (no longer gaps): public, POS,
kitchen and sales HTTP routes and their Blade views; the JazzCash and
Easypaisa gateway drivers with webhook verification; the minimal
`/login` route (staff login, throttled, disabled accounts rejected);
`POST /orders/{order}/cancel` (phone/session/owner auth, preparing
cutoff); `routes/channels.php` for Reverb authorisation plus the
kitchen board's live Echo listener; the offline POS script as a Vite
entry; `OrderManager` now routes status changes through
`OrderStateMachine`.

## Contributing

Contributions are welcome — bug fixes, tests, docs and features.

1. **Fork** the repo and clone your fork:
   `git clone https://github.com/shoaib-ur-rehman47/predictchain.git`
2. **Branch** from `main` with a descriptive name:
   `git switch -c fix/short-description` (or `feature/...`, `docs/...`).
3. **Set up** following [Setup](#setup-local-development) above. SQLite is
   fine for development; MySQL 8 is the production target.
4. **Make your change** with a test where behaviour changes. House rules:
   - Money is integer minor units (paisa) — never floats in a total.
   - Prices are always recalculated server-side; never trust a client total.
   - Validate and authorise every input; no placeholders or TODO stubs.
   - Verify new packages resolve against Laravel 13 / PHP ^8.4 — never
     `--ignore-platform-reqs` or a fabricated version constraint.
   - New Tailwind classes only exist after `npm run build`; rebuild before
     judging a UI change. Alpine state helpers must be defined before
     `Alpine.start()` or inlined in Blade `x-data`.
   - On a rename, grep every layer for the old name (config filename vs
     `config('...')` call sites, Blade `x-data` vs JS helper names).
5. **Check** before pushing — all three must pass:
   ```bash
   vendor/bin/pint --test
   php artisan test
   npm run build
   ```
   Note: 9 image-generation tests skip locally when GD lacks AVIF support;
   CI runs them. Skipped is not failed.
6. **Open a pull request** against `main` describing what changed, why, and
   how you verified it (test output, screenshots for UI changes). CI runs
   Pint, Pest (SQLite) and the Vite build on every PR.
7. Keep PRs focused — one fix or feature per PR. Maintainers review and
   check the result locally before merging.

Please never commit secrets, real gateway keys, or test artifacts
(`storage/framework/testing/` is git-ignored — keep it that way).

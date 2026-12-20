# PredictChain — Slice 4: Admin panel, Image Studio, reports, audit, notifications

> Status: **UNVERIFIED-LIVE** — PHP/Composer are not installed in this VM, so
> nothing here has been run. Run `composer install`, `npm install`,
> `php artisan migrate --seed`, then `vendor/bin/pest` on the target machine.

## What this slice adds

- **Admin panel** at `/admin` (routes in `routes/admin.php`, loaded from
  `bootstrap/app.php`). Every route requires `auth` + `role:admin`; individual
  routes add Spatie permission middleware, and every Livewire component
  authorizes again via policies. Sales staff never reach `/admin` — they use
  `/sales` (Slice 8).
- **Livewire admin components** in `app/Livewire/Admin/`: Dashboard, MenuManager,
  OrderManager, CustomerManager, StaffManager, BranchManager, PromotionManager,
  SettingsManager, SiteContentManager, ImageStudio. Tables are hand-built
  Livewire (no table package); charts are Chart.js on the dashboard.
- **Reports**: `ReportService` (sales by day/item/category/channel/salesperson/
  branch, tax, shift reconciliation, peak hours, CSV + dompdf PDF) and
  `ReportController` with `resources/views/admin/reports/*`.
- **Audit**: `ActivityLogService` + observers (`Item`, `Order`, `Promotion`,
  `Setting`) registered in `AppServiceProvider`. Price, cost, discount,
  void, refund, and settings changes are logged with user + old/new values.
  `OrderObserver` is the single writer of `order_status_history`.
- **Image Studio**: `App\Contracts\ImageGenerator` with OpenAI / Stability /
  Replicate / Fake drivers (key from encrypted config/settings, never in the
  repo). Prompt template is exactly the spec template; the brand style lock is
  appended to every prompt. Generated images stay `pending` until a human
  approves them **and** confirms the image matches the actual recipe.
  Post-processing: 1200/800/400 WebP + AVIF derivatives, responsive srcset,
  auto alt text, dominant colour. Bulk generation is queued with a rate limit
  and a cost estimate shown before dispatch.
- **Notifications**: `OrderConfirmed` / `OrderStatusUpdated` (mail + database,
  queued) and `NotificationService`, which also fans out SMS/WhatsApp through
  the swappable `SmsGateway` webhook driver. The order observer triggers
  status notifications automatically.

## Decisions and assumptions

- Models, migrations 000001–000011, roles/permissions, and demo users come
  from Slice 1 and were **not** rebuilt. Slice 1's `UserSeeder` already seeds
  roles `admin/sales/kitchen/rider/customer` and the permission names used
  here (`menu.manage`, `orders.manage`, `orders.view.own`, `pos.use`,
  `kitchen.view`, `customers.view`, `staff.manage`, `reports.view`,
  `settings.manage`, `promotions.manage`, `refunds.process`,
  `discounts.approve`).
- Slice 4 owns three new tables (migration `000012`): `activity_logs`,
  `settings` (with `group`; secrets encrypted), `site_contents`. It also adds
  `notifications` (`000013`) and queue tables (`000014`, needed by the
  bulk-image jobs with the database queue driver).
- `config/image-generation.php` is Slice 1's file (driver key
  `IMAGE_GENERATOR_DRIVER`, per-driver keys under `drivers.*`); the
  `ImageServiceProvider` reads that structure. Do not "fix" it to a different
  shape without updating the provider.
- `ItemImage` media collection is `image` (single file, per Slice 1's model);
  derivatives live on the public disk under `item-images/{item_id}/`.
- Money is integer minor units everywhere; `money()` / `money_minor()` helpers
  live in `app/Support/helpers.php` (autoloaded via `composer.json` `files`).
- `Shift` has no `shift_id` on orders, so the shift report attributes orders
  by salesperson + branch + opened/closed window.
- Payment status for completed payments is `paid` (not `completed`) per
  `App\Enums\PaymentStatus`.

## Demo logins (Slice 1 seeders)

admin@predictchain.pk / password (and sales@, kitchen@, rider@predictchain.pk).
Change all passwords before going live.

## Before going live

1. Set a real image driver + key in admin Settings (or env); the default
   `fake` driver draws placeholder PNGs and costs nothing.
2. Configure the SMS webhook URL/token in Settings if order SMS is wanted.
3. Set `MAIL_MAILER` to a real mailer (default is `log`).
4. Review `docs/COMPATIBILITY.md` — package versions are unverified-live.

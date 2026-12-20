# PredictChain — Deployment Guide

## 1. What you are deploying

- **App:** Laravel 13 / PHP 8.4, Livewire 4 + Blade, Tailwind 4 (Vite build).
- **Data:** MySQL 8. SQLite is for tests only — never run production on it.
- **Realtime:** Laravel Reverb (WebSockets) for the kitchen screen and
  order tracking.
- **Queues:** Laravel Horizon (Redis) with the database driver as fallback.
- **Storage:** `storage/app/public` (menu images, generated derivatives)
  served via `php artisan storage:link`.

## 2. Server requirements

| Component | Version / notes |
|---|---|
| PHP | 8.4.x with `mbstring`, `intl`, `bcmath`, `gd` (with AVIF support — Image Studio writes AVIF derivatives), `pdo_mysql`, `zip`, `curl`, `pcntl`, `redis` (if using Redis) |
| Composer | 2.x |
| Node / npm | 22.x / 10.x (build step only; not needed at runtime) |
| MySQL | 8.0, `utf8mb4` |
| Redis | 7.x (recommended; database queue works without it) |
| Web server | Nginx + PHP-FPM (see §4) |
| Supervisor | Runs Reverb, Horizon, and the scheduler worker |
| SSL | Let's Encrypt via Certbot (or your provider's certificate) |

## 3. First deploy (manual, then automate it)

```bash
# On the server, as the deploy user (never root for the app itself)
cd /var/www/predictchain
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env   # first time only; then edit, never overwrite
php artisan key:generate   # first time only
php artisan migrate --force
php artisan db:seed --force   # first time only — demo data; see §7
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan horizon:terminate   # if Horizon is already running
sudo supervisorctl restart all
```

> **Never run `composer install` with `--ignore-platform-reqs`.** If a
> package does not resolve against PHP 8.4 / Laravel 13 on the server,
> stop and fix the constraint — do not force it. See
> [`COMPATIBILITY.md`](COMPATIBILITY.md).

## 4. Nginx (example)

```nginx
server {
    listen 443 ssl http2;
    server_name orders.predictchain.pk;
    root /var/www/predictchain/public;

    ssl_certificate /etc/letsencrypt/live/orders.predictchain.pk/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/orders.predictchain.pk/privkey.pem;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    # Uploaded / generated images: immutable, far-future cache.
    location /storage/item-images/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }
}
```

Reverb runs on its own port (default 8080). Either expose it directly
behind SSL (set `REVERB_SCHEME=https`, `REVERB_PORT=443` with a reverse
proxy) or proxy `/reverb` to `127.0.0.1:8080` in the same Nginx host.
Keep the Reverb app key/secret out of git — they live in `.env` only.

## 5. Supervisor (Reverb + Horizon)

`/etc/supervisor/conf.d/predictchain.conf`:

```ini
[program:predictchain-reverb]
command=php /var/www/predictchain/artisan reverb:start --host=127.0.0.1 --port=8080
directory=/var/www/predictchain
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/predictchain/storage/logs/reverb.log

[program:predictchain-horizon]
command=php /var/www/predictchain/artisan horizon
directory=/var/www/predictchain
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/predictchain/storage/logs/horizon.log

[program:predictchain-scheduler]
command=php /var/www/predictchain/artisan schedule:work
directory=/var/www/predictchain
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/predictchain/storage/logs/scheduler.log
```

Then `sudo supervisorctl reread && sudo supervisorctl update`.
If you run without Redis, replace Horizon with a queue worker:

```ini
[program:predictchain-queue]
command=php /var/www/predictchain/artisan queue:work database --tries=3 --sleep=3
```

## 6. Cron

Only one entry is needed (the scheduler worker above replaces it, but
plain cron is the simpler setup if you prefer it):

```cron
* * * * * cd /var/www/predictchain && php artisan schedule:run >> /dev/null 2>&1
```

## 7. Seeding on a fresh production database

`php artisan db:seed` loads the demo staff, the 6 categories, 36 menu
items, promotions and 12 tables. On production, seed **once**, then
immediately:

1. Change every demo password and the manager PIN (`1234`).
2. Delete or disable demo accounts you do not need.
3. Review every seeded menu item (price, allergens, availability) and
   the branch record (address, phone, opening hours, delivery zones).
4. Replace the seeded `WELCOME10` / `FREEDEL` / `FLAT200` promos with
   your launch offers, or disable them.

## 8. Backups

Nightly, and before every deploy:

```bash
# MySQL dump (keep 14 days locally, copy off-site)
mysqldump --single-transaction predictchain | gzip > /var/backups/predictchain/predictchain-$(date +%F).sql.gz

# Uploaded + generated images
tar -czf /var/backups/predictchain/storage-$(date +%F).tar.gz -C /var/www/predictchain/storage app/public
```

**Test a restore at least once before launch** — a backup you have never
restored is a rumour. Restore into a staging database and run
`php artisan migrate --seed` expectations against it.

## 9. Zero-downtime notes

- Run migrations with `--force` in the deploy script; they are written
  to be backwards-compatible with the previous release's code for one
  deploy (additive columns first, destructive changes in a later release).
- `php artisan horizon:terminate` after deploy so workers pick up new code.
- Clear and rebuild the caches (`config:cache`, `route:cache`,
  `view:cache`) — never ship with a stale route cache after adding routes.
- Keep at least one previous release directory + its `.env` so you can
  roll back with a symlink flip if the deploy misbehaves.

## 10. Rollback

```bash
# Code only (data migrations are not rolled back — see §9)
ln -sfn /var/www/releases/<previous> /var/www/predictchain
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo supervisorctl restart all
```

If a migration itself was bad, fix it forward with a new migration —
never edit a migration that has already run on production.

## 11. Health checks

- `GET /up` — Laravel's built-in health endpoint (load-balancer target).
- `GET /api/health` — returns `{"status":"ok","app":"PredictChain"}`.
- Horizon dashboard: `/horizon` (admin only — gate it behind the admin
  role in production, it is not public by default).
- Watch `storage/logs/laravel.log` and the Horizon failed-jobs list
  after every deploy; failed webhooks (Stripe/JazzCash/Easypaisa) show
  up as failed jobs and as `payments` stuck in `pending`.

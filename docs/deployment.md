# Deployment

This checklist targets a single production server running nginx, PHP-FPM and MySQL/MariaDB. It works the same way on a managed Laravel host.

## 1. Production configuration

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://licenses.example.com

LOG_CHANNEL=stack
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=license_saas
DB_USERNAME=license_saas
DB_PASSWORD=strong-random-password

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
CACHE_STORE=redis        # or database
QUEUE_CONNECTION=redis   # or database

# Only these proxies may set X-Forwarded-* headers. Never use "*" here.
TRUSTED_PROXIES=127.0.0.1
```

If you use Redis, install `php-redis` or set `REDIS_CLIENT=predis`.

Set the licence secrets generated during installation:

```dotenv
LICENSE_SIGNING_PRIVATE_KEY="..."
LICENSE_SIGNING_PUBLIC_KEY="..."
LICENSE_KEY_PEPPER="..."
```

Never reuse the local development values. Never commit `.env`.

## 2. Build the release

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Run `php artisan optimize:clear` before re-caching after an update. If you deploy with a release symlink, point nginx at `current/public`.

Recommended permissions:

```bash
sudo chown -R deploy:www-data .
sudo chmod -R 755 storage bootstrap/cache
sudo chmod 640 .env
```

## 3. nginx

```nginx
server {
    listen 80;
    server_name licenses.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name licenses.example.com;

    root /var/www/licensevault/current/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/licenses.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/licenses.example.com/privkey.pem;
    ssl_protocols       TLSv1.2 TLSv1.3;

    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    client_max_body_size 4m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_read_timeout 30s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Make sure `fastcgi_param HTTPS on;` is set (the standard FastCGI snippet usually handles it), otherwise production requests are treated as insecure and the API returns `https_required`.

If nginx or a load balancer is not on the same host, set `TRUSTED_PROXIES` to the proxy CIDRs (comma-separated). Laravel only trusts `X-Forwarded-Proto` and `X-Forwarded-For` from those addresses. Do not set it to `*`: that lets direct clients spoof HTTPS and their IP to bypass rate limiting.

## 4. Queue worker

Payment notifications, webhook processing mail and licence emails are queued. Run at least one worker under a process supervisor.

`/etc/supervisor/conf.d/licensevault-worker.conf`:

```ini
[program:licensevault-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/licensevault/current/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/licensevault-worker.log
stopwaitsecs=3600
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start licensevault-worker:*
```

Use a Redis queue for higher volume; the database queue is fine for small installations.

## 5. Scheduler

Laravel schedules expiry checks, reminders and API log pruning. Add one cron entry:

```cron
* * * * * cd /var/www/licensevault/current && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled work:

| Command | Frequency | Purpose |
| --- | --- | --- |
| `licenses:expire` | hourly | Marks expired licences and subscriptions, sends notifications |
| `licenses:remind` | daily 08:30 | Emails customers approaching expiry |
| API log pruning | daily | Deletes API logs older than 90 days |

Run them manually after deployment:

```bash
php artisan licenses:expire
php artisan licenses:remind
```

## 6. Payment gateways

Configure gateways under **Admin → Settings**. Values are encrypted at rest.

| Gateway | Required settings |
| --- | --- |
| Stripe | Publishable key, secret key, webhook signing secret |
| PayPal | Client ID, client secret, webhook ID, mode (`sandbox`/`live`) |
| WooCommerce | Webhook secret, store URL |
| Manual | Nothing; payments are confirmed by an administrator |

Webhook URLs:

```
https://licenses.example.com/api/saas-license/v1/webhooks/stripe
https://licenses.example.com/api/saas-license/v1/webhooks/paypal
https://licenses.example.com/api/saas-license/v1/webhooks/woocommerce
```

Rules that protect revenue:

- A subscription becomes active **only** after a verified webhook or a manual admin confirmation.
- Amount and currency are checked server-side before fulfilment.
- Webhook event IDs are stored uniquely, so provider retries are idempotent.
- Once a payment fulfils a licence, other pending checkouts for that licence are marked `superseded`. A second paid checkout cannot extend the licence twice. If a customer is still charged for a superseded checkout, the transaction becomes `awaiting_refund` (with the provider reference in its metadata) and can be marked refunded from the transaction screen.
- Never enable a "success" URL as proof of payment. The plugin cannot mark itself paid.

## 7. Backups

Back up, together and encrypted:

1. The database (`mysqldump --single-transaction`)
2. `.env` — specifically `LICENSE_KEY_PEPPER`, `LICENSE_SIGNING_PRIVATE_KEY`, `APP_KEY`
3. Uploaded/generated files under `storage/`

Without `APP_KEY`, encrypted gateway settings cannot be decrypted. Without the pepper, all existing keys stop validating. Without the signing private key, clients reject every response. Store an offline copy in a secrets manager.

Test a restore on a staging host before you need it.

## 8. Production security checklist

- [ ] `APP_DEBUG=false` and `APP_ENV=production`
- [ ] HTTPS everywhere, HSTS enabled, HTTP redirects to HTTPS
- [ ] `ADMIN_PASSWORD` changed from the seeded value; unique accounts per staff member
- [ ] Roles assigned: super admin, licence manager, support manager, read-only
- [ ] `/admin` protected by strong passwords; consider IP allow-listing or a VPN
- [ ] Database and mail credentials are unique and least-privilege
- [ ] `.env` is outside the web root and mode `640`
- [ ] `storage/` and `bootstrap/cache/` are not publicly browsable
- [ ] Firewall exposes only 80/443; MySQL and Redis are loopback-only
- [ ] Cron scheduler and queue supervisor are running
- [ ] Stripe/PayPal webhook secrets configured and a test event delivered
- [ ] Backups restore successfully on a staging host
- [ ] Log rotation configured for `storage/logs/laravel.log` and worker logs
- [ ] Alerting on 5xx responses, failed jobs and webhook `failed` events

## 9. Monitoring

Useful signals:

- API error rate by `api_status` in **API Logs**
- `webhook_events` rows with `status = failed`
- Queue failures (`php artisan queue:failed`)
- Licences expiring in the next 14 days
- Disk usage of `storage/logs`

Laravel exposes a health endpoint only if you add one; keep `/up` behind the standard Laravel health route if your host needs it.

## 10. Updating

```bash
cd /var/www/licensevault/current
php artisan down --retry=60
git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
php artisan up
```

`queue:restart` makes workers load the new code. Run the test suite in staging before promoting a release.

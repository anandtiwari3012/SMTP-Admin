# Installation

## Requirements

- PHP **8.3+** with `pdo_mysql`, `mbstring`, `openssl`, `sodium`, `ctype`, `json`, `tokenizer`, `xml`, `curl` and `fileinfo` (add `pdo_sqlite` to run the automated test suite)
- MySQL 8 or MariaDB 10.6+
- Composer 2
- A queue worker and the Laravel scheduler (production)
- HTTPS on the public licence API domain

The WordPress side requires PHP 7.4+ with the Sodium extension. The plugin refuses to trust any response unless it is signed with Ed25519.

## 1. Install dependencies

```bash
cd /path/to/saas-license-server
composer install --no-dev --optimize-autoloader
```

For development use `composer install` without the production flags.

## 2. Create the environment file

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env` and set at least:

```dotenv
APP_NAME="LicenseVault"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://licenses.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=license_saas
DB_USERNAME=license_saas
DB_PASSWORD=change-this

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=mail.example.com
MAIL_PORT=587
MAIL_USERNAME=licences@example.com
MAIL_PASSWORD=change-this
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=licences@example.com
MAIL_FROM_NAME="LicenseVault"
```

### Licensing secrets

Generate the signing key pair once:

```bash
php artisan license:keys
```

The command prints the private and public keys and an example `.env` block. Store them immediately:

```dotenv
LICENSE_SIGNING_PRIVATE_KEY="base64-private-key"
LICENSE_SIGNING_PUBLIC_KEY="base64-public-key"
LICENSE_KEY_PEPPER="a-long-random-secret"
```

Then generate the pepper:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Copy the resulting value into `LICENSE_KEY_PEPPER`.

> **Back these two values up with the database.** Losing the pepper makes every existing licence key impossible to verify. Leaking the private signing key lets an attacker forge API responses. Rotating either value requires a planned migration.

Optional tuning:

```dotenv
LICENSE_KEY_PREFIX=SMTPX
LICENSE_KEY_GROUPS=4
LICENSE_KEY_GROUP_LENGTH=4
LICENSE_API_PREFIX=saas-license/v1
LICENSE_API_TIMESTAMP_TOLERANCE=300
LICENSE_API_NONCE_TTL=900
LICENSE_API_RATE_LIMIT=60
LICENSE_DEFAULT_CURRENCY=USD
LICENSE_DEFAULT_DURATION_DAYS=365
LICENSE_DEFAULT_ACTIVATION_LIMIT=1
LICENSE_DEFAULT_GRACE_HOURS=72
LICENSE_DEFAULT_VERIFY_HOURS=24
```

## 3. Create the database

```sql
CREATE DATABASE license_saas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'license_saas'@'localhost' IDENTIFIED BY 'change-this';
GRANT ALL PRIVILEGES ON license_saas.* TO 'license_saas'@'localhost';
FLUSH PRIVILEGES;
```

## 4. Migrate and seed

```bash
php artisan migrate --seed
```

The seeder creates:

- A super-administrator using `ADMIN_EMAIL` and `ADMIN_PASSWORD` (see `database/seeders/DatabaseSeeder.php` for the local defaults)
- The product `professional-smtp-email-logs`
- The plans **Free**, **Single Site**, **Business**, **Agency** and **Unlimited**

Set `ADMIN_EMAIL` and `ADMIN_PASSWORD` before seeding in any shared environment, and change the password immediately after the first login.

**Change the seeded password before exposing the dashboard.** Better still, set a unique `ADMIN_PASSWORD` in `.env` before running the seeder.

## 5. Storage permissions

The web server user needs write access to:

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
```

## 6. Run the API

Development:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Production uses a web server whose document root is `public/`. See [deployment.md](deployment.md).

## 7. Verify the installation

```bash
php artisan route:list --path=api --except-vendor
php artisan test
```

Then request the public catalogue:

```bash
curl -s https://licenses.example.com/api/saas-license/v1/plans \
  -G --data-urlencode "product_id=professional-smtp-email-logs"
```

A successful response includes `success: true`, the plan list and an `X-License-Signature` header.

## 8. Connect the WordPress plugin

1. Copy `AKMT SMTP Mail/` into `wp-content/plugins/`.
2. Activate **Professional SMTP & Email Logs**.
3. Open **SMTP & Email Logs → Licence**.
4. Set the API URL to your HTTPS API base, for example `https://licenses.example.com/api/saas-license/v1`.
5. Paste a key generated under **Licences & keys**.

The plugin stores the key and activation token encrypted with the site's WordPress salts and verifies every server response before trusting it.

## Troubleshooting

| Symptom | Fix |
| --- | --- |
| `Class "Sodium" not found` / signature errors | Install/enable `ext-sodium` on both server and WordPress host. |
| `invalid_license` during activation | Confirm the key exists in the dashboard, belongs to the same product and has not been revoked. |
| `activation_limit_reached` | Remove an unused website under **Websites** or raise the plan/licence limit. |
| `product_mismatch` | The plugin's `product_id` does not match the product that issued the key. |
| `stale_request` / `replay_detected` | Server and client clocks differ by more than 5 minutes, or a proxy is replaying requests. Enable NTP. |
| Queue jobs not sent | Start a worker: `php artisan queue:work --tries=3`. |
| Expiry reminders missing | Run `php artisan schedule:work` (or configure cron) and check the mail log. |

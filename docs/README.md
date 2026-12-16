# LicenseVault documentation

LicenseVault is the central SaaS licence server for the **Professional SMTP & Email Logs** WordPress plugin. It issues activation keys, tracks websites, enforces activation limits, signs every API response and fulfils subscriptions only after a payment provider confirms payment server-side.

| Document | Audience |
| --- | --- |
| [installation.md](installation.md) | Developer setting the server up locally or on a new host |
| [deployment.md](deployment.md) | Infrastructure / production go-live checklist |
| [api.md](api.md) | Client and integration developers |
| [plugin.md](plugin.md) | WordPress site owners and plugin developers |
| [manual-admin.md](manual-admin.md) | Staff running the SaaS dashboard |
| [manual-plugin.md](manual-plugin.md) | WordPress site owners and administrators |

## Components

```
saas-license-server/          Laravel 13 admin, API, payments and database
AKMT SMTP Mail/               WordPress plugin (licensing client + UI)
```

The plugin contains **only the Ed25519 public key**. The private signing key, the licence-key pepper and payment gateway secrets stay on the server.

## Quick local start

```bash
cd saas-license-server
composer install
cp .env.example .env
php artisan key:generate
# configure MySQL credentials and licensing secrets in .env
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

Open `http://127.0.0.1:8000/admin` and sign in with the seeded administrator. The default account is printed by `php artisan db:seed` and can be overridden with `ADMIN_EMAIL` and `ADMIN_PASSWORD` before seeding.

Then, in WordPress, open **SMTP & Email Logs → Licence**, set the API URL to `http://localhost:8000/api/saas-license/v1` and enter a key generated from **Licences & keys** in the admin dashboard. For end-to-end walkthroughs see [manual-admin.md](manual-admin.md) and [manual-plugin.md](manual-plugin.md).

# WordPress plugin licensing

The plugin is a **licence client**, not a licence authority. It never contains a shared secret, never stores a plaintext key and never decides on its own that a payment succeeded.

For the complete end-user walkthrough, see [manual-plugin.md](manual-plugin.md).

## Requirements

- WordPress 6.0+
- PHP 7.4+ with the Sodium extension (`ext-sodium`)
- Outbound HTTPS access to the licence server
- A licence key generated in the SaaS dashboard

If Sodium is unavailable, the plugin rejects every server response rather than falling back to unverified data. Contact the host to enable `ext-sodium`.

## Installation

1. Copy `AKMT SMTP Mail/` into `wp-content/plugins/` (the folder name is not significant), or install the ZIP.
2. Activate **Professional SMTP & Email Logs**.
3. Open **SMTP & Email Logs → Licence**.

## Connecting a site

1. In the SaaS dashboard, create a key under **Licences & keys** and copy it. It is shown only once.
2. In WordPress, enter the key on the **Licence** screen.
3. Confirm the API URL. It cannot be changed while the site is connected; disconnect first. Production must be HTTPS, for example:

   ```
   https://licenses.example.com/api/saas-license/v1
   ```

   For a local Laravel server (`http://127.0.0.1:8000/api/saas-license/v1`) the client only accepts plain HTTP when the host is loopback, `.test` or `.local` **and** insecure access is explicitly enabled. Add a local-only mu-plugin:

   ```php
   <?php
   // wp-content/mu-plugins/psel-local-license-dev.php
   add_filter( 'psel_license_allow_insecure_api', '__return_true' );
   ```

   Do not ship this file to production.

4. Click **Connect licence**.

The server registers the site, returns an activation token and consumes one slot. The plugin stores:

| Value | Storage |
| --- | --- |
| Licence key | Encrypted in the `psel_license_state` option |
| Activation token | Encrypted in the same option |
| Masked key hint | Plain text, for display only |
| Plan, features, status, expiry | Verified server payload, cached locally |
| Verification timestamps | Local state |

Encryption uses the site's WordPress salts via `psel_encrypt()` / `psel_decrypt()`. Changing `AUTH_KEY`, `SECURE_AUTH_KEY` or the salts invalidates the stored credentials and requires reconnecting. This is expected: it prevents copied database dumps from being replayed on another host.

## Verification and grace period

The plugin verifies against the server:

- **Hourly** via WP-Cron (`psel_license_verify`), but only when `next_verify_at` has passed.
- **When an administrator opens wp-admin**, throttled to once every 15 minutes, so sites with unreliable WP-Cron still check in.
- **When the user clicks “Verify now”** on the Licence screen.

The verification interval (default 24 hours) and grace period (default 72 hours) come from the server.

| Situation | Premium features |
| --- | --- |
| Successful verification, status `active` | Enabled |
| Server unreachable, still inside grace window | Enabled, status **Grace period** |
| Server unreachable, grace expired | Disabled, status **Server unreachable** |
| Rate limited (HTTP 429), clock skew, 5xx or unsigned response | Treated as an outage; grace applies |
| Cached success older than verification interval + grace | Disabled, status **Verification overdue** |
| Licence expired, revoked, suspended | Disabled immediately, **no grace** |
| Site removed/deactivated/blocked by an administrator | Disabled immediately, **no grace** |
| Customer suspended or plan retired | Disabled immediately, **no grace** |

Grace exists only for outages. A server decision is always final. Once the server is reachable again, a successful verification restores features without a reconnect.

## Remote control from the SaaS dashboard

Administrators can, under **Websites**:

- **Deactivate** a site — releases the slot and invalidates the token. The site loses premium features at its next verification (immediately when an admin opens wp-admin).
- **Remove** a site — same effect, with a removal event and customer notification.
- **Block** a site — the site stays registered but cannot verify or reactivate until unblocked.
- **Reassign** an activation to another licence.

A removed site can be re-activated on the same licence if a slot is available. Re-activation rotates the token.

## Disconnecting

**Licence → Disconnect site** calls `/deactivate`, releases the slot and deletes the local state. If the server is unreachable, the plugin still clears local credentials and tells the user the server could not be notified. The stale activation can then be removed from the dashboard.

## Feature gating

Features are defined by the plan on the server and delivered with every verified payload. Use:

```php
if ( psel_feature_enabled( 'email_resend' ) ) {
    // show the resend action
}
```

```php
if ( psel_license()->can( 'export' ) ) {
    // allow CSV/JSON export
}
```

Features enforced by the bundled screens:

| Feature | Area |
| --- | --- |
| `email_resend` | Resending a logged email |
| `export` | CSV/JSON export |
| `analytics` | Email analytics screen |

The remaining catalogue keys (`premium_smtp`, `oauth`, `priority_support`, `api_access`) are entitlements carried on the licence. Use `psel_feature_enabled()` if your own integration should enforce them; the bundled screens do not.

`email_logs` is free and always available. Premium screens explain which plan feature is missing and link to the Licence screen instead of showing a broken control.

To change what is free, use the filter:

```php
add_filter( 'psel_free_features', function ( array $features ) {
    $features[] = 'email_logs';

    return $features;
} );
```

Changing the free list is a product decision; the server remains authoritative for premium features.

## Plans, renewals and billing

The plugin is an activation client only. It does **not** show prices, run a checkout or take payments.

- The **Licence** screen shows the current plan, expiry, website slots and the features the plan unlocks.
- Upgrades, renewals and extra website slots are handled by the provider — in the SaaS dashboard, by invoice, or through an external storefront.
- When the licence is renewed or its plan changes, the next verification (or **Verify now**) receives the new plan, expiry and features. No key or site re-activation is required.
- The server endpoints `GET /plans` and `POST /subscription/checkout` remain available for external storefronts and integrations, but the plugin never calls them.

## Hooks, constants and filters

Constants (define in `wp-config.php` before the plugin loads):

```php
define( 'PSEL_LICENSE_API_URL', 'https://licenses.example.com/api/saas-license/v1' );
// Optional: pin a public key for a private build.
define( 'PSEL_LICENSE_PUBLIC_KEY', 'base64-public-key' );
```

Filters:

| Filter | Purpose |
| --- | --- |
| `psel_license_api_url` | Override the API base URL |
| `psel_license_product_id` | Override the product identifier |
| `psel_license_public_key` | Override the embedded Ed25519 public key |
| `psel_license_allow_insecure_api` | Allow plain HTTP for local development only |
| `psel_free_features` | Features available without a licence |

Action:

| Hook | Purpose |
| --- | --- |
| `psel_license_verify` | WP-Cron verification event |

## Local development

Plain HTTP is rejected unless the host is `localhost`, `127.0.0.1`, `::1`, `*.test` or `*.local` **and** one of these is true:

- `WP_DEBUG` is `true`
- The `psel_license_allow_insecure_api` filter returns `true`

The API URL is still required to parse as a URL with a scheme and host.

Example local URL:

```
http://localhost:8000/api/saas-license/v1
```

## Troubleshooting

| Message | Cause / fix |
| --- | --- |
| “That does not look like a valid licence key” | Typo or wrong format. Keys look like `SMTPX-XXXX-XXXX-XXXX-XXXX`. |
| “The licensing API URL must use HTTPS” | Use HTTPS, or enable the local-development exception for a local host. |
| “The licensing server response was not signed” | A proxy or host is stripping headers, or the API URL points at the wrong server. |
| “signature verification failed” | Wrong public key, modified response, or a different server signed it. |
| “The Sodium PHP extension is required” | Enable `ext-sodium`. |
| “This license has reached its activation limit” | Disconnect an unused site or remove it in the dashboard. |
| “This website is not activated on the license” | The site was removed remotely. Reconnect/re-activate. |
| “The activation token is invalid for this website” | Site URL changed in a way that is not normalised (different subdomain/subdirectory), or the site was re-activated elsewhere. Reconnect. |
| Status stuck on “Server unreachable” | Check outbound HTTPS, DNS, TLS certificate and server logs. Grace expires after 72 hours. |
| Licence shows Active but a feature is locked | That feature is not in the current plan. Ask the provider to upgrade the plan, then click **Verify now**. |
| Cron never runs | Disable WP-Cron only if you configured a real server cron hitting `wp-cron.php`. Opening wp-admin also triggers a throttled check. |

## Security notes for site owners

- The plugin stores no payment secrets and no master API secret.
- All licence state is fetched over HTTPS and verified with Ed25519.
- Requests carry a timestamp and single-use nonce, so captured requests cannot be replayed.
- Deactivating a site immediately releases the slot; copying a database to a new domain does not preserve authorization because URLs and tokens are bound to the registered site.
- Keep WordPress, PHP and the plugin updated. A compromised site can always be used by its attacker; licensing cannot make a compromised host trustworthy.

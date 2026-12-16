# API reference

Base URL:

```
https://licenses.example.com/api/saas-license/v1
```

All requests and responses are JSON (`Content-Type: application/json`). The API never accepts form-encoded bodies.

## Response signing

Every JSON response, including errors, carries:

```
X-License-Signature: <base64 Ed25519 signature>
X-License-Signature-Alg: ed25519
X-License-Request-Id: <uuid>
X-License-Server-Time: <ISO-8601>
```

The signature covers the **exact response body bytes**, not the decoded JSON. A client must verify it before parsing or trusting anything.

```php
$body      = $response['body'];
$signature = $response['headers']['x-license-signature'];
$publicKey = base64_decode('ZkZKMa+ZjKmQCAQLMlyX3jDXp9+aPFTArPgEEaAsAHU=', true);

if (! sodium_crypto_sign_verify_detached(base64_decode($signature, true), $body, $publicKey)) {
    throw new RuntimeException('Rejected unsigned licence response.');
}

$payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
```

The public key can also be fetched from `GET /public-key`, but production clients should embed the key they were shipped with. Fetching a new public key over the same channel you are trying to secure does not add trust.

## Mutating request headers

Every `POST` endpoint except webhooks requires:

| Header | Value |
| --- | --- |
| `X-PSEL-Timestamp` | Current Unix time in seconds, within ±300 seconds of server time |
| `X-PSEL-Nonce` | Random value, 16–128 characters of `[A-Za-z0-9_-]`, single use |
| `X-PSEL-Site` | Optional informational site URL |

The nonce is cached for 15 minutes. Reusing it returns `409 replay_detected`.

`GET /plans` and `GET /public-key` are public and do not require nonce headers. They are still signed.

Production requests must use HTTPS. Plain HTTP is rejected with `400 https_required`.

## Site identity normalisation

The server canonicalises site URLs before comparing them:

- Scheme is ignored: `http://` and `https://` are equivalent.
- A leading `www.` is ignored.
- Host is lower-cased and trailing slashes are removed.
- A path/subdirectory is preserved, including letter case: `https://example.com/Shop` stays `/Shop` and is not merged with `/shop`.
- Unrelated subdomains are separate sites: `blog.example.com` is **not** `example.com`.
- Ports other than 80/443 are preserved: `https://example.com:8443` is a different site.

This means moving a site between HTTP and HTTPS, adding/removing `www`, or changing the trailing slash does not consume another activation slot. A different subdomain or subdirectory is treated as a different website.

## Activation lifecycle

1. `POST /activate` with a valid key and site URL. The server creates or refreshes an activation, returns an **activation token** and consumes one slot.
2. Store the token encrypted. Use it with `POST /verify`, `/license-info`, `/deactivate` and `/subscription/*`.
3. `POST /verify` periodically refreshes the plan, status, expiry and feature list.
4. `POST /deactivate` releases the slot and invalidates the token immediately.

Re-activating the same canonical site reuses its slot and rotates the token. The previous token stops working. Activation limits count only active websites.

## Endpoints

### `GET /plans`

Public plan catalogue.

Query parameters:

| Name | Required | Description |
| --- | --- | --- |
| `product_id` | No | Product identifier (`professional-smtp-email-logs`) or slug |

```bash
curl -s "https://licenses.example.com/api/saas-license/v1/plans?product_id=professional-smtp-email-logs"
```

```json
{
  "success": true,
  "message": null,
  "data": {
    "plans": [
      {
        "name": "Business",
        "slug": "business",
        "product": "Professional SMTP & Email Logs",
        "product_identifier": "professional-smtp-email-logs",
        "price": 79,
        "currency": "USD",
        "billing_interval": "yearly",
        "duration_days": 365,
        "max_activations": 3,
        "trial_days": 0,
        "features": ["premium_smtp", "email_logs", "analytics", "email_resend", "export", "oauth"],
        "price_label": "USD 79.00",
        "billing_label": "year",
        "duration_label": "365 days"
      }
    ],
    "gateways": [
      { "key": "manual", "label": "Bank transfer / invoice" }
    ]
  },
  "server_time": "2026-12-14T10:00:00+00:00",
  "request_id": "5a1f..."
}
```

Only gateways configured in **Admin → Settings** are returned. The plugin no longer runs a checkout; these endpoints remain for external storefronts and integrations.

### `GET /public-key`

```json
{
  "success": true,
  "data": {
    "algorithm": "ed25519",
    "public_key": "ZkZKMa+ZjKmQCAQLMlyX3jDXp9+aPFTArPgEEaAsAHU="
  }
}
```

### `POST /activate`

```json
{
  "license_key": "SMTPX-WCJH-YJP4-X8ZM-D2PU",
  "product_id": "professional-smtp-email-logs",
  "site_url": "https://www.example.com/",
  "site_name": "Example Store",
  "wordpress_version": "6.8",
  "plugin_version": "1.0.0",
  "php_version": "8.3",
  "environment": "production"
}
```

`environment` is one of `production`, `staging`, `development`, `local`.

Success (`200`):

```json
{
  "success": true,
  "message": "License activated successfully.",
  "data": {
    "license": {
      "status": "active",
      "plan": {
        "name": "Business",
        "slug": "business",
        "billing_interval": "yearly",
        "price": 79,
        "currency": "USD",
        "duration_days": 365,
        "features": ["premium_smtp", "email_logs", "analytics", "email_resend", "export", "oauth"]
      },
      "product": { "name": "Professional SMTP & Email Logs", "identifier": "professional-smtp-email-logs" },
      "customer": { "name": "Jane Doe", "email": "jane@example.com" },
      "activation_limit": 3,
      "activated_websites": 1,
      "remaining_activations": 2,
      "starts_at": "2026-12-14T09:00:00+00:00",
      "expires_at": "2027-12-14T09:00:00+00:00",
      "features": ["premium_smtp", "email_logs", "analytics", "email_resend", "export", "oauth"]
    },
    "site": {
      "url": "https://example.com",
      "name": "Example Store",
      "status": "active",
      "environment": "production",
      "activated_at": "2026-12-14T10:00:00+00:00",
      "last_verified_at": "2026-12-14T10:00:00+00:00",
      "activation_token": "9f2c...64-hex-characters"
    },
    "verification": {
      "grace_period_hours": 72,
      "verify_interval_hours": 24,
      "next_verify_after": 86400
    },
    "server_time": "2026-12-14T10:00:00+00:00"
  },
  "server_time": "2026-12-14T10:00:00+00:00",
  "request_id": "5a1f..."
}
```

The activation token is shown **once** here. It is stored hashed; a lost token cannot be recovered. Re-activate the site to rotate it.

### `POST /verify`

```json
{
  "license_key": "SMTPX-WCJH-YJP4-X8ZM-D2PU",
  "product_id": "professional-smtp-email-logs",
  "site_url": "http://example.com",
  "activation_token": "9f2c...",
  "wordpress_version": "6.8",
  "plugin_version": "1.0.0",
  "php_version": "8.3",
  "environment": "production"
}
```

Returns the same `license` / `site` / `verification` data as activation, without a new token. Updates `last_verified_at`.

A remote removal, expiry, revocation or suspension is reflected here. The plugin treats a successful verification as authoritative and does not grant grace after a rejection.

### `POST /license-info`

Same payload as `/verify`. Returns read-only licence information and updates the last verification timestamp. Useful for admin screens that do not need to change anything.

### `POST /deactivate`

```json
{
  "license_key": "SMTPX-WCJH-YJP4-X8ZM-D2PU",
  "product_id": "professional-smtp-email-logs",
  "site_url": "https://example.com",
  "activation_token": "9f2c..."
}
```

Success:

```json
{
  "success": true,
  "message": "Website deactivated successfully. The activation slot has been released.",
  "data": {
    "site_url": "https://example.com",
    "status": "deactivated",
    "remaining_activations": 3,
    "server_time": "2026-12-14T10:00:00+00:00"
  }
}
```

The token is invalidated and the activation no longer counts against the limit.

### `POST /subscription/status`

Same authentication fields as `/verify`. Expired licences with a valid site token can still obtain renewal/checkout information; revoked, suspended and customer-suspended licences are rejected.

Returns:

- `license` and `site` (current state)
- `subscription` (or `null`) with `status`, `plan`, `amount`, `currency`, `billing_interval`, `starts_at`, `ends_at`, `next_billing_at`, `cancelled_at`, `gateway`
- `transactions` — the 10 most recent payments
- `plans` — the product catalogue with `is_current`
- `gateways` — available payment methods

### `POST /subscription/checkout`

```json
{
  "license_key": "SMTPX-WCJH-YJP4-X8ZM-D2PU",
  "product_id": "professional-smtp-email-logs",
  "site_url": "https://example.com",
  "activation_token": "9f2c...",
  "plan_slug": "business",
  "gateway": "stripe"
}
```

`gateway` is one of `manual`, `stripe`, `paypal`, `woocommerce`.

```json
{
  "success": true,
  "message": "Checkout created.",
  "data": {
    "reference": "INV-2026-000123",
    "amount": 79,
    "currency": "USD",
    "gateway": "stripe",
    "checkout_url": "https://checkout.stripe.com/c/pay/...",
    "instructions": null,
    "status": "pending"
  }
}
```

- `checkout_url` is `null` for manual payments; show `instructions` instead.
- Stripe/PayPal redirect the customer to the provider. WooCommerce returns its hosted checkout URL.
- A free plan may return `status: "completed"` and is fulfilled immediately.
- **Never** mark a subscription active from the browser return URL. The provider webhook is the only source of truth.

Checkout is allowed for expired licences with a valid site token (renewal). Revoked, suspended and customer-suspended licences cannot self-renew.

### Webhooks

These endpoints are called by payment providers, not by the plugin. They do not use nonce headers; each verifies its own cryptographic signature.

| Endpoint | Signature |
| --- | --- |
| `POST /webhooks/stripe` | `Stripe-Signature` HMAC-SHA256 with the webhook secret, 300-second tolerance |
| `POST /webhooks/paypal` | PayPal webhook verification API |
| `POST /webhooks/woocommerce` | `X-WC-Webhook-Signature` HMAC-SHA256 |

Events are stored by unique provider event ID. A duplicate delivery returns `{"received":true,"duplicate":true}` without fulfilling twice.

## Error format

```json
{
  "success": false,
  "error": {
    "code": "activation_limit_reached",
    "message": "This license has reached its activation limit.",
    "details": { "license_status": "active", "activation_status": null }
  },
  "data": { "license_status": "active", "activation_status": null },
  "server_time": "2026-12-14T10:00:00+00:00",
  "request_id": "5a1f..."
}
```

| Code | HTTP | Meaning |
| --- | --- | --- |
| `invalid_license` | 404 | Key does not exist |
| `invalid_product` | 422 | Product identifier is unknown |
| `product_mismatch` | 422 | Key belongs to a different product |
| `invalid_site_url` | 422 | Site URL cannot be parsed |
| `invalid_activation_token` | 403 | Token does not match this site |
| `site_not_activated` | 404/403 | Site has no activation on this licence |
| `site_deactivated` | 403 | Site was remotely deactivated; reactivate |
| `site_blocked` | 403 | Site was blocked by an administrator |
| `license_not_started` | 403 | `starts_at` is in the future |
| `license_not_activated` | 403 | Licence has never been activated |
| `license_inactive` | 403 | Licence is in an unusable state |
| `license_expired` | 403 | Past `expires_at`; renew |
| `license_suspended` | 403 | Suspended by an administrator |
| `license_revoked` | 403 | Permanently revoked |
| `customer_suspended` | 403 | Linked customer account is not active |
| `plan_inactive` | 403 | Plan was retired |
| `activation_limit_reached` | 409 | All slots are in use |
| `invalid_plan` | 404 | Checkout plan is not available |
| `checkout_failed` | 422 | Gateway refused to start checkout |
| `missing_timestamp` | 400 | No `X-PSEL-Timestamp` |
| `stale_request` | 409 | Timestamp outside the allowed window |
| `invalid_nonce` | 400 | Missing/malformed `X-PSEL-Nonce` |
| `replay_detected` | 409 | Nonce already used |
| `rate_limited` | 429 | IP exceeded the configured rate |
| `https_required` | 400 | Production request was not HTTPS |
| Validation errors | 422 | Laravel `errors` object with field messages |

## Rate limiting

The default is 60 requests per minute per IP, configurable with `LICENSE_API_RATE_LIMIT` or **Settings → API rate limit** (minimum 10). The limit is shared across endpoints. Responses include `Retry-After` on `429`.

For a fleet behind one NAT, raise the limit or put the API behind a trusted reverse proxy that supplies the real client IP (`TrustProxies`).

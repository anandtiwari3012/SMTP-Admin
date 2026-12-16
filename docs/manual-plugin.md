# Professional SMTP & Email Logs — Plugin Manual

This manual is for WordPress site owners and administrators using the **Professional SMTP & Email Logs** plugin. It covers installation, daily use of every screen, licence activation, and troubleshooting.

- Need to issue keys, renew a licence or manage websites? Use [manual-admin.md](manual-admin.md).
- Need server installation details? Use [installation.md](installation.md).
- Need the API contract? Use [api.md](api.md).

---

## 1. What the plugin does

| Area | What it gives you |
| --- | --- |
| **SMTP delivery** | Sends WordPress email through your own SMTP provider instead of PHP `mail()`. |
| **Email logs** | Records every `wp_mail()` call with status, transport, timing and optional body preview. |
| **Diagnostics** | Tests the connection, TLS and authentication, and checks your sender setup. |
| **Analytics** | Click, delivery and failure trends, top recipients and subjects. |
| **Retention** | Automatic or manual cleanup of old logs. |
| **Licence** | Activates this website against your provider's licence server and unlocks premium features. |

The plugin **does not sell anything**. Activation, renewal and upgrades are handled by your licence provider outside WordPress. See section 9.

---

## 2. Requirements and installation

### 2.1 Requirements

- WordPress 6.0 or newer.
- PHP 7.4 or newer.
- The PHP **Sodium** extension (`ext-sodium`) for licence signature verification.
- Outbound HTTPS access to the licence server.
- A licence key from your provider, in the form `SMTPX-XXXX-XXXX-XXXX-XXXX`.

If Sodium is unavailable the plugin still sends email and logs it, but licence activation will fail until the extension is enabled. Ask your host.

### 2.2 Install

1. In WordPress go to **Plugins → Add New → Upload Plugin**.
2. Upload the plugin ZIP and click **Install Now**.
3. Click **Activate**.
4. Open **SMTP & Email Logs** in the left menu. The dashboard offers a three-step setup guide.

### 2.3 First-run checklist

1. **SMTP Settings** — enter your provider details and enable SMTP. Save.
2. **Send Test Email** — confirm delivery to a mailbox you control.
3. **Activate licence** — enter your key on the **Licence** screen to unlock premium features.
4. **Email Logs** — verify that your test message was recorded.

---

## 3. The menu

| Menu item | Purpose |
| --- | --- |
| **Dashboard** | Health overview, setup steps, volume, recent email. |
| **Email Logs** | Searchable log of every email, with detail view and resend. |
| **SMTP Settings** | Provider, server, authentication, sender identity, logging, data handling. |
| **Send Test Email** | Send a real test through the current configuration. |
| **Diagnostics** | Connection/TLS/auth tests and health checks. |
| **Analytics** | Delivery trends and top recipients/subjects. *(premium)* |
| **Retention** | How long logs are kept and manual cleanup. |
| **Tools** | Export settings, run cleanup, reset or delete data. |
| **About** | Version, system information, provider list, privacy notes. |
| **Licence** | Activate, verify or disconnect this website. |

Premium screens and actions explain when your plan does not include them.

Access is controlled by two capability requirements:

- `psel_admin_capability()` — manage settings, logs and tools. Defaults to `manage_options`.
- `psel_sensitive_capability()` — view message bodies, headers, CC and BCC. Defaults to `manage_options`.

Administrators already have both. Developers can point the filters at custom capabilities to give a role partial access without making it a full administrator:

```php
add_filter( 'psel_admin_capability', fn () => 'psel_manage' );
add_filter( 'psel_sensitive_capability', fn () => 'psel_view_sensitive' );
```

---

## 4. Dashboard

### 4.1 Setup guide

“Three steps to reliable email” tracks:

1. **Configure SMTP** — done when SMTP is enabled.
2. **Send a test** — done when at least one email exists in the log.
3. **Review logs** — links straight to the log screen.

Each step has a button that takes you to the right screen.

### 4.2 KPI cards

| Card | Meaning |
| --- | --- |
| **Total emails** | All logged emails. |
| **Sent** | Accepted by the transport. |
| **Failed** | The transport rejected or errored. |
| **Success rate** | Sent ÷ (sent + failed). |

### 4.3 Volume

- Today, this week and this month totals.
- A 14-day bar chart. A bar with failures is highlighted; hover for the exact count.

### 4.4 System status

| Row | What it shows |
| --- | --- |
| **SMTP delivery** | Enabled/disabled, provider, host, port and encryption. |
| **Email logging** | Whether logging is on and whether bodies are stored. |
| **Log cleanup** | Retention days and the next scheduled cleanup. |
| **Storage** | Log table size and the oldest remaining entry. |

If something failed, **Latest failure** shows the most recent error with a link to the log entry.

### 4.5 Recent emails

The last messages with date, recipient, subject and status. Click a subject to open the full log entry, or **View all logs**.

---

## 5. SMTP settings

Open **SMTP & Email Logs → SMTP Settings**. The screen is split into a short **Quick setup** form, an optional **OAuth2 connection** card, a **Connection test** card, and a collapsed **Advanced settings** area. Click **Save SMTP settings** when finished.

> The SMTP requirements are the same in Quick setup and Advanced settings; Advanced settings contains the same server/authentication fields plus sender and logging options. Save before running any connection test.

### 5.1 Quick setup

| Field | Notes |
| --- | --- |
| **Enable SMTP** | Master switch. When off, WordPress uses its default mail path and the plugin only logs. |
| **Email provider** | Pre-fills recommended host, port, encryption and auth. You can still edit every value. |
| **SMTP host** | Hostname or IP, e.g. `smtp.sendgrid.net`. Do not include `ssl://` or `tls://`. |
| **Port** | 587 = TLS/STARTTLS, 465 = SSL, 25 = unencrypted and not recommended. |
| **Encryption** | TLS (recommended), SSL, or None. |
| **SMTP authentication** | Most providers require it. |
| **Username** | Usually the full email address. SendGrid uses the literal username `apikey`. |
| **Password** | Stored encrypted. Leave blank to keep the saved password. |
| **From email address** | Usually must be a verified sender/domain at your provider. If blank, the plugin chooses a valid address automatically. |
| **From name** | Defaults to the site name. |

Built-in provider presets: Other SMTP, Gmail / Google Workspace, Microsoft 365 / Outlook, Amazon SES, SendGrid, Mailgun, Brevo, Postmark. The **Provider setup guide** at the bottom of the page shows the selected provider's host, port, encryption and setup steps.

### 5.2 OAuth2 connection (Gmail / Microsoft 365)

Gmail and Microsoft 365 normally require OAuth2 instead of a password.

1. Open **Advanced settings → Authentication method** and choose **OAuth2 (Gmail / Microsoft 365)**.
2. Enter your own **OAuth2 client ID** and **client secret**.
3. For Microsoft, set the **tenant** (`common`, a tenant ID, or a verified domain).
4. Save the settings.
5. Copy the **Authorized redirect URI** shown in the OAuth2 card and register it exactly in your OAuth application (Google Cloud Console or Microsoft Entra).
6. Click **Connect Google account** or **Connect Microsoft account** and approve access.
7. When connected, the card shows the account and token expiry. The token is refreshed automatically before sending.
8. Use **Reconnect account** to re-authorise, or **Disconnect** to delete the stored tokens.

### 5.3 Connection test

The **Connection test** card tests the **saved** settings:

| Button | What it checks |
| --- | --- |
| **Test connection** | DNS and TCP reachability of the host and port. |
| **Test TLS / SSL** | Certificate and encryption handshake. |
| **Test authentication** | Login with the saved credentials. |

Results appear inline. Passwords and tokens are never displayed. Save your changes first, otherwise the test uses the previously saved configuration.

### 5.4 Advanced settings — server behaviour

| Field | Notes |
| --- | --- |
| **Connection timeout** | Seconds, 5–60. |
| **Verify SSL certificate** | Keep enabled. Disable only for a self-signed certificate on a trusted server. |
| **Override other SMTP plugins** | Lets this plugin replace another plugin's SMTP configuration. Leave off unless you intentionally want to take over delivery. |

### 5.5 Advanced settings — sender identity

| Field | Notes |
| --- | --- |
| **Force From email** | Replaces the From address set by WordPress and other plugins. |
| **Force From name** | Replaces the From name set by WordPress and other plugins. |
| **Return-Path** | Optional envelope sender for bounce handling. |

> **Deliverability:** Gmail and Outlook increasingly reject mail whose From domain does not align with SPF/DKIM. Use a From address on a domain you have authenticated at your provider. The settings screen and test screen warn you when this looks wrong and can offer a suggested From address.

### 5.6 Advanced settings — email logging

| Field | Notes |
| --- | --- |
| **Log outgoing email** | Capture every email sent through `wp_mail()`. |
| **Store message bodies** | Stores HTML/plain text for preview and resend. Turn off to store metadata only. |
| **Maximum stored body size** | 1–1024 KB. Larger bodies are truncated in the log; the email itself is not changed. |
| **Redact sensitive content** | Masks card-like numbers and password/token patterns before storing. |
| **Capture SMTP responses** | Stores the final server reply for successes and failures. Credentials are always redacted. |

### 5.7 Advanced settings — data handling / uninstall

| Option | Meaning |
| --- | --- |
| **Preserve all logs and settings** | Default. Nothing is deleted when the plugin is removed. |
| **Delete all plugin data, logs and credentials** | Deletion happens only when the plugin is **deleted** from the Plugins screen, not on deactivation. |

## 6. Send test email

Open **Send Test Email**.

1. Enter the recipient. It defaults to the site admin email.
2. Edit the subject and message if you like.
3. Tick **Send as HTML email** if you want to test HTML rendering.
4. Click **Send test email**.

The **Last test result** panel shows:

- sent or failed status, recipient and time;
- the server error and a suggested fix when it failed;
- a link to the matching log entry;
- a warning when the server accepted the message but your sender/domain alignment may still cause later rejection.

**Active configuration** lists the exact host, port, encryption, auth method and sender being used, so you can confirm the test used what you expect.

---

## 7. Diagnostics

Open **Diagnostics**.

### 7.1 Connection tests

| Button | What it checks |
| --- | --- |
| **Test connection** | DNS and TCP reachability of the host and port. |
| **Test TLS / SSL** | Certificate and encryption handshake. |
| **Test authentication** | Full login with the saved credentials. |

Each test reports pass/fail and the server response, so you can separate a network problem from a credential problem.

### 7.2 Health checks

The page also reports WordPress mail configuration, PHP mail support, OpenSSL, the sender domain, and other environment checks, with a status per section.

### 7.3 Latest failures

The five most recent failed emails with their error messages. **Redaction** confirms that stored credentials and sensitive values are masked.

---

## 8. Email logs

### 8.1 Filters

At the top of **Email Logs**:

| Filter | Use |
| --- | --- |
| **Search** | Recipient, sender or subject. Tick **Search content** to include stored bodies. |
| **Status** | Sent, failed, pending or unknown. |
| **Provider** | Plugin preset, external SMTP plugin, or no SMTP. |
| **Sender email** | Exact sender address. |
| **From / To dates** | Restrict by date. |
| **Filter** | Apply. **Reset** clears everything. |

Sort by clicking column headers.

### 8.2 Log columns

ID, date, recipient, subject, method (transport), status, and row actions (**View**, **Resend**, **Delete**).

### 8.3 Email detail

Click a subject to open the entry. You get:

- **Message:** From, To, CC/BCC (requires the sensitive capability), subject, content type, status, transport, execution time and logged time.
- **Related context:** the WordPress user who triggered it, related post, WooCommerce order, initiator ID and source.
- **Delivery details:** SMTP response, error message, headers and technical metadata.
- **Email content:** the stored body preview, when body logging is enabled.

Actions: **Resend email** (creates a new log entry) and **Delete log**.

CC/BCC and content are shown as **Restricted** when your account does not satisfy the sensitive capability (by default `manage_options`).

### 8.4 Resend

Resend is a premium feature (`email_resend`). It re-sends the stored message to the original recipient and records a new entry linked to the original. It does not change the original log.

### 8.5 Export

- **Export all CSV** / **Export all JSON** — every log entry.
- **Export filtered CSV** / **Export filtered JSON** — exactly the current filter.

Export is a premium feature (`export`). Exports respect redaction; secrets are not included.

### 8.6 Bulk delete

1. Tick the rows you want.
2. Choose **Delete permanently**.
3. Click **Apply** and confirm.

Deletion is immediate and cannot be undone. Use retention for automatic cleanup instead.

---

## 9. Licence activation

Open **Licence Activation**.

### 9.1 Activate this website

1. Get a key from your provider. It looks like `SMTPX-XXXX-XXXX-XXXX-XXXX`.
2. Enter the **Licence key**.
3. Confirm the **Licensing API URL**. Your provider supplies it, for example:
   ```
   https://licenses.example.com/api/saas-license/v1
   ```
   It must use HTTPS in production.
4. Click **Activate licence**.

What happens:

- The site registers with the licence server and consumes one website slot.
- The server returns a signed payload with your plan, expiry and features.
- The plugin verifies the Ed25519 signature before trusting anything.
- The key and activation token are stored **encrypted** using your WordPress salts. Only a masked hint is stored in plain text.

**Important:** changing `AUTH_KEY`, `SECURE_AUTH_KEY` or the other salts invalidates the stored credentials. This is deliberate — it stops a copied database from working on another host — but it means the site must be re-activated after a salt change.

### 9.2 What the screen shows

| Field | Meaning |
| --- | --- |
| **Licence status** | Active, Grace period, Expired, Suspended, Revoked, Site not authorised, Server unreachable, Verification overdue, Not connected. |
| **Licence key** | Masked key, e.g. `SMTPX-••••-••••-••••-VBF4`. |
| **Website** | The registered site URL. |
| **Plan** | Plan name from the server. |
| **Expires** | Expiry date, or “Lifetime”. |
| **Activated websites** | Sites used / allowed (`Unlimited` when the plan has no limit). |
| **Last verified / Next check** | Verification timestamps. |
| **Included features** | The feature list your plan unlocks. |

### 9.3 Verify now

Click **Verify now** to refresh immediately instead of waiting for the scheduled check. Use it after your provider renews or changes your plan. The key and site stay the same.

The plugin also verifies:

- hourly via WP-Cron when a check is due;
- when an administrator opens wp-admin, at most once every 15 minutes.

### 9.4 Disconnect site

**Disconnect site** tells the server to release the slot, then deletes the local credentials. Premium features stop.

If the server cannot be reached, the plugin still clears local credentials and tells you the server was not notified. Your provider can remove the stale website from their dashboard.

### 9.5 Use a different key

In **API connection**, enter a new key under **Re-activate with a different key** and save. To point the site at a different licence server, disconnect first.

---

## 10. Plans, renewals and payments

**There is no checkout inside WordPress.** The plugin never shows prices or accepts payment details.

- Your **plan** determines which features are unlocked: email resend, export, analytics, premium SMTP/OAuth and so on.
- **Upgrades, renewals and extra website slots** are arranged with your provider — through their dashboard, an invoice, or their storefront.
- After the provider renews or changes the plan, click **Verify now**. The new plan, expiry and feature list apply immediately. No key re-entry and no site re-activation.
- If a feature is locked but your licence is Active, that feature is not part of your current plan. Ask your provider to upgrade, then verify.
- If your provider issues a **new key** (for example after a lost key), the old key stops working and this site must be activated again with the new key.

Billing questions, invoices and refunds are handled entirely by your provider. The dashboard's **Transactions** screen is the provider's record, not something you manage from WordPress.

---

## 11. Grace period and outages

Grace exists only for **outages**, never for a server decision.

| Situation | Premium features |
| --- | --- |
| Successful check, licence active | Enabled |
| Server unreachable, inside grace (default 72 hours) | Enabled, status **Grace period** |
| Server unreachable, grace expired | Disabled, status **Server unreachable** |
| Rate limited, clock skew, 5xx or unsigned response | Treated as an outage; grace applies |
| Cached success older than interval + grace | Disabled, status **Verification overdue** |
| Expired, suspended or revoked licence | Disabled **immediately**, no grace |
| Site deactivated, removed or blocked by the provider | Disabled **immediately**, no grace |
| Customer suspended or plan retired | Disabled **immediately**, no grace |

When the server is reachable again, a successful check restores features automatically. No reconnect is needed after an outage.

The plugin stores no master secret. Copied responses are rejected because each one is signed, and requests carry a timestamp and single-use nonce so they cannot be replayed.

---

## 12. Analytics (premium)

Open **Analytics**. Requires the `analytics` feature.

- Choose **Last 7 days**, **Last 30 days**, **Last 90 days** or **Last 12 months** at the top.
- **KPIs:** emails in the period, delivered to transport, failed, success rate.
- **Daily volume:** bars for the period, with failures highlighted.
- **Top recipients**, **top subjects** and **transport usage** tables.

Use it to spot a provider outage, a form sending duplicate mail, or one recipient bouncing repeatedly.

---

## 13. Retention

Open **Retention**.

| Setting | Options |
| --- | --- |
| **Keep logs for** | 7, 15, 30, 60 or 90 days, forever, or a custom number of days. |
| **Cleanup batch size** | How many rows are deleted per pass. |

- **Save** applies the retention policy to the scheduled cleanup.
- **Run cleanup now** deletes expired rows immediately.
- The page shows current status counts, the oldest and newest log dates, table size, and the next and last cleanup times.

Retention deletes log rows only. It does not touch settings or credentials.

---

## 14. Tools

Open **Tools**.

| Tool | Effect |
| --- | --- |
| **Run cleanup now** | Applies the retention policy immediately. |
| **Download settings JSON** | Exports the plugin settings as JSON. Credentials are not included in plain text. |
| **Delete all logs** | Permanently deletes every email log. Settings and credentials remain. |
| **Reset settings** | Restores default settings and removes SMTP credentials and OAuth tokens. Logs remain. |

Destructive actions ask for confirmation. Export a copy first if you need the data.

---

## 15. About

Open **About** for:

- plugin version and database schema version;
- WordPress, PHP and PHPMailer versions;
- server environment;
- supported providers;
- how logging works;
- security and privacy notes;
- troubleshooting notes;
- the two capabilities described in section 3.

Include this page's system information when contacting support.

---

## 16. Feature reference

Features are defined by your plan on the licence server and delivered with each verified payload.

| Feature key | Area | Enforced by the plugin? |
| --- | --- | --- |
| `email_logs` | Email logging | Always free |
| `email_resend` | Resending a logged email | Yes |
| `export` | CSV/JSON export | Yes |
| `analytics` | Analytics screen | Yes |
| `premium_smtp` | Premium SMTP entitlement | Entitlement only |
| `oauth` | OAuth provider entitlement | Entitlement only |
| `priority_support` | Support entitlement | Informational |
| `api_access` | REST API entitlement | Entitlement only |

“Entitlement only” features are recorded on the licence and passed to your site; they are available to custom code through `psel_license()->can()`, but the bundled screens do not switch off by themselves. Your provider decides what each plan includes.

Developers can gate their own code with:

```php
if ( psel_feature_enabled( 'email_resend' ) ) {
    // show the resend action
}

if ( psel_license()->can( 'export' ) ) {
    // allow export
}
```

---

## 17. Common tasks

### 17.1 Move the site to a new domain

1. Migrate WordPress as usual.
2. Open **Licence** on the new domain.
3. If encryption salts changed or the site URL is not equivalent, reconnect with the same key.
4. If the activation limit is reached, ask your provider to remove the old website entry.

### 17.2 Move to a new host without changing the domain

Usually nothing to do. If the salts changed, reconnect with the same key.

### 17.3 Provider issued a new key

1. Open **Licence**.
2. Enter the new key under **Re-activate with a different key**.
3. Save. The old key and its activations are invalid.

### 17.4 Stop using the plugin on this site

1. **Licence → Disconnect site** to release the slot.
2. Deactivate the plugin.
3. Delete it if you want the uninstall setting to apply.

### 17.5 Reduce database size

1. Open **Retention** and set a shorter period; cleanup runs on schedule.
2. Or open **Tools → Run cleanup now**.
3. For an immediate reset, use **Delete all logs** (export first if needed).

---

## 18. Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| “That does not look like a valid licence key” | Typo or wrong format | Keys look like `SMTPX-XXXX-XXXX-XXXX-XXXX`. Copy it again from the provider email. |
| “The licensing API URL must use HTTPS” | Plain HTTP in production | Use the HTTPS URL from your provider. |
| “The licensing server response was not signed” | Proxy/host stripping headers, or wrong URL | Check the API URL and any proxy/CDN in front of the licence server. |
| “signature verification failed” | Wrong server or modified response | Confirm the API URL. Contact your provider if it persists. |
| “The Sodium PHP extension is required” | `ext-sodium` missing | Ask the host to enable it. |
| “This license has reached its activation limit” | Too many active sites | Ask your provider to remove an unused site, or upgrade the plan. |
| “This website is not activated on the license” | The site was removed remotely | Re-activate with the key, if a slot is free. |
| “The activation token is invalid for this website” | Site URL changed or the site was re-activated elsewhere | Disconnect and activate again. |
| Status stuck on **Server unreachable** | Outbound HTTPS, DNS, TLS or server down | Check connectivity and the licence server logs; grace expires after 72 hours. |
| Licence Active but a feature is locked | Feature is not in the plan | Ask your provider to upgrade, then **Verify now**. |
| **Verification overdue** | WP-Cron and admin visits stopped | Open wp-admin or click **Verify now**; check WP-Cron if it persists. |
| Test email says sent but nothing arrives | SPF/DKIM alignment, spam filtering, wrong recipient | Use an authenticated From domain; check the recipient's spam folder; review the log's SMTP response. |
| “Connection refused” / timeout | Wrong host, port or firewall | Run **Diagnostics → Test connection**; confirm the port with your provider. |
| “Authentication failed” | Wrong username/password, or app password required | Re-enter credentials. Gmail and Microsoft usually need an app password or OAuth2. |
| “SSL certificate problem” | Self-signed or expired certificate | Fix the certificate; only disable **Verify SSL certificate** for a trusted self-signed server. |
| Certificate name mismatch | Host does not match the certificate | Use the provider's documented hostname exactly. |
| Emails log as sent but users do not get them | Provider accepted, then filtered | Check the provider dashboard for bounces/complaints and your domain authentication. |
| Email bodies missing from logs | Body storage disabled or over the size limit | Enable **Store message bodies**; raise the size limit. |
| CC/BCC say **Restricted** | The sensitive capability is not granted | Ask an administrator to grant the capability returned by `psel_sensitive_capability()`. |
| Export button does nothing | Plan lacks `export` | Ask your provider to include export in your plan. |
| Logs disappeared | Retention cleanup ran | Check **Retention**; restore from backup if needed. |
| Settings reset after migration | Salts or database changed | Re-enter SMTP credentials; re-activate the licence if needed. |
| “You do not have permission to access this page” | The admin capability is not granted | Ask an administrator to grant the capability returned by `psel_admin_capability()` (default `manage_options`). |

If you contact support, include:

- the **About** page system information;
- the exact error text;
- the log entry ID or a screenshot of **Delivery details**;
- whether **Diagnostics** connection, TLS and authentication tests pass.

---

## 19. Privacy and security

- Email bodies, headers and recipient addresses may contain personal data. Store bodies only if you need them, and set a retention period that matches your privacy policy.
- **Redact sensitive content** masks card-like numbers and password/token patterns before storage.
- SMTP passwords and OAuth secrets are stored encrypted and never shown again.
- The licence key and activation token are encrypted with your WordPress salts.
- Licence responses are verified with Ed25519. The plugin holds only the public key.
- Requests use a timestamp and single-use nonce; captured requests cannot be replayed.
- The plugin holds no payment secrets and no master API secret.
- Deactivating a site releases the slot immediately. Copying the database to another domain does not preserve authorisation, because URLs and tokens are bound to the registered site.

---

## 20. Quick reference

| Task | Where |
| --- | --- |
| Configure sending | SMTP Settings |
| Prove sending works | Send Test Email |
| Diagnose a failure | Diagnostics |
| Find an email | Email Logs → filters |
| Resend an email | Email Logs → Resend |
| Export logs | Email Logs → Export |
| Change retention | Retention |
| Activate or verify licence | Licence |
| See plan and features | Licence |
| Check version/environment | About |

Local development URLs used in this project:

- WordPress: `http://localhost:8080/theme/`
- Licence API: `http://127.0.0.1:8000/api/saas-license/v1`
- Provider dashboard: `http://127.0.0.1:8000/admin`

# LicenseVault — Admin Dashboard Manual

This manual is for staff who run the licence server: support agents, licence managers and super admins. It explains every screen, what each field does, and the day-to-day workflows (creating customers, issuing keys, renewing licences, managing websites and recording payments).

For server installation and deployment, use [installation.md](installation.md) and [deployment.md](deployment.md). For the WordPress side, use [manual-plugin.md](manual-plugin.md).

---

## 1. Concepts

| Term | Meaning |
| --- | --- |
| **Product** | What is being licensed. The WordPress plugin is one product. Every plan and licence belongs to a product. |
| **Plan** | A tier inside a product: price, billing interval, duration, **number of websites** and **which features** it unlocks. |
| **Customer** | The person or company that owns licences. One customer can have many licences. |
| **Licence / key** | An activation key (`SMTPX-XXXX-XXXX-XXXX-XXXX`). Only its HMAC-SHA256 hash is stored, so the full key is shown **once**. |
| **Activation / website** | One WordPress installation using a licence. Each activation has its own token and counts against the plan's website limit. |
| **Subscription** | The billing record behind recurring access: plan, amount, status and end date. |
| **Transaction / invoice** | A single payment attempt or manual invoice. Only a verified payment should complete a transaction. |

A licence's effective limits come from its plan, unless the licence has its own override.

---

## 2. Signing in

1. Open `/admin` on the licence server (local: `http://127.0.0.1:8000/admin`).
2. Enter your administrator email and password.
3. After five failed attempts the login form is throttled.
4. Use the avatar menu (top right) to sign out. Inactive accounts are signed out automatically on their next request.

The sidebar footer shows the API base URL the plugin must use, for example:

```
https://licences.example.com/api/saas-license/v1
```

---

## 3. Roles and permissions

| Action | Super Admin | Licence Manager | Support Manager | Read-Only |
| --- | --- | --- | --- | --- |
| View dashboard, customers, licences, websites, plans, products, subscriptions, transactions, logs | Yes | Yes | Yes | Yes |
| Add / edit customers, suspend / restore / archive | Yes | Yes | Yes | No |
| Delete customers | Yes | Yes | No | No |
| Create / edit / delete licences and keys | Yes | Yes | No | No |
| Email a new key, renew, change plan, suspend, revoke | Yes | Yes | No | No |
| Generate bulk keys | Yes | Yes | No | No |
| Create / edit / delete plans and products | Yes | Yes | No | No |
| Create subscriptions, extend, cancel, change plan | Yes | Yes | No | No |
| Record / confirm / refund payments | Yes | Yes | No | No |
| Deactivate / remove / block / reassign websites | Yes | Yes | Yes | No |
| Settings, payment gateways, email templates | Yes | No | No | No |
| Admin users | Yes | No | No | No |

A super admin cannot demote or deactivate their own account.

---

## 4. Navigation

| Menu | Purpose |
| --- | --- |
| **Dashboard** | Health snapshot, quick actions, expiring licences. |
| **Customers** | Create and manage customer accounts. |
| **Licences & keys** | Issue keys, renew, change plans, email keys, suspend/revoke. |
| **Websites** | Every activation with remote control. |
| **Plans & features** | Create unlimited plans, tick features, set website limits. |
| **Subscriptions** | Recurring billing records. |
| **Transactions** | Invoices and payments. |
| **Logs** | API request log and administrator activity log (tabs). |
| **Settings** | Application, licensing defaults, notifications, templates, gateways, API. |
| **Admin Users** | Staff accounts and roles. |

**Products** is opened from the button on the **Plans** screen. **Bulk generator** is opened from **Licences & keys**.

---

## 5. Dashboard

The dashboard is a working overview, not a report suite.

- **Four cards:** customers, active licences, active websites and revenue this month.
- **Quick actions:** add a customer, create and email a key, open plans, manage websites.
- **Activations — last 30 days:** new websites vs deactivations.
- **Licence status:** doughnut of active, expired, suspended, revoked and unused keys.
- **Recent activations:** newest sites with owner and plan.
- **Expiring in 30 days:** licences that need renewal, with a direct **Renew** link.

If a number looks wrong, open the matching list and filter by status; the dashboard reads the same records.

---

## 6. Customers

### 6.1 Find a customer

1. Open **Customers**.
2. Search by name, email or company.
3. Filter by **Active**, **Suspended** or **Archived**.
4. Click a row or **Open** to see the profile.

### 6.2 Add a customer

1. Click **Add customer**.
2. Complete:

| Field | Notes |
| --- | --- |
| Full name * | Required. |
| Email address * | Must be unique; this is where keys and notices are sent. |
| Company | Optional. |
| Phone | Optional. |
| Country | Optional. |
| Account status | Active, Suspended or Archived. New customers should normally be **Active**. |
| Internal admin notes | Visible to staff only. |

3. Click **Create customer**.
4. On the profile, click **Create licence & email key** to issue a key immediately.

### 6.3 Customer profile

The profile shows:

- contact details and internal notes;
- counts of licences, active websites and completed revenue;
- every licence with plan, status, seats used and expiry;
- activated websites;
- subscriptions and recent transactions.

Available actions:

- **Edit** — change contact details or status.
- **New licence** — create a key prefilled for this customer.
- **Create licence & email key** — same flow, emphasised.
- **Suspend** — every licence check for this customer is rejected immediately. Websites lock on their next verification (no grace).
- **Restore** — returns the customer to active.
- **Archive** — keeps the record and licences but marks the account archived.
- **Delete** — only for customers without licences; otherwise the customer is archived instead.

**Note:** suspending a customer overrides individual licence status. Restore the customer first if their licences should work again.

### 6.4 Email a key

On the licence row in the customer profile, click the envelope button. This is the same as **Email new key** on the licence page: a **new key is generated**, emailed to the customer, shown once, and existing websites must reconnect with the new key.

---

## 7. Plans & features

### 7.1 Plan list

Open **Plans & features**. Each card shows:

- plan name, product and status;
- price and billing interval;
- website limit (or “Unlimited websites”);
- duration and trial;
- up to six feature chips, with “+n more”;
- how many licences use the plan;
- **Edit** and **Delete**.

### 7.2 Create a plan

1. Click **New plan**.
2. Complete **Plan details**:

| Field | What it controls |
| --- | --- |
| Product * | Which product the plan belongs to. |
| Plan name * | Shown on the licence and in emails. |
| Slug | Optional; auto-generated when blank. Must be unique. |
| Price * | Numeric; `0` for a free plan. |
| Currency * | Three-letter code, e.g. `USD`. |
| Billing interval * | Monthly, yearly, lifetime or custom. Monthly = 30 days, yearly = 365 days. |
| Duration (days) | Required for custom; otherwise calculated from the interval. |
| Trial days | Informational/trial length (0–365). |
| Sort | Lower numbers appear first. |
| Plan status | Active plans are offered and usable; inactive plans are hidden from new business. |

3. In **Included features**, tick every feature the plan should unlock. Use **Select all** / **Clear** for speed.
4. To add a feature that is not in the list, enter its identifier in **Additional feature keys**, comma separated, e.g. `white_label, bulk_smtp`.
5. In **Websites allowed**, enter the number of WordPress sites one key may activate.
   - Tick **Unlimited websites** to remove the limit. The number field is disabled and not submitted.
   - The default for a new plan is 1 website.
6. Click **Create plan**.

### 7.3 How plans affect existing licences

- Creating a key from a plan copies the plan's website limit unless you override it on the key.
- **Change plan** on a licence applies the new plan and its website limit immediately.
- A downgrade is refused if the licence already has more active websites than the new plan allows. Remove sites first.
- Feature changes reach the plugin on its next verification, or when the customer clicks **Verify now**.

### 7.4 Edit or delete a plan

- **Edit** opens the same form. Saving updates every licence using the plan.
- **Delete** is refused when the plan has licences or subscriptions. Set it **Inactive** instead so it disappears from new sales while existing customers keep it.
- Feature ticks and the website limit can be changed at any time.

### 7.5 Products

Open **Products** from the Plans screen.

- A product needs a **name**, a machine **product identifier** (lowercase, e.g. `professional-smtp-email-logs`) and a status.
- The plugin is built against one product. Create additional products only if you license another plugin from the same server.
- Deleting a product that has plans or licences is refused.

---

## 8. Licences & keys

### 8.1 List

Open **Licences & keys**. Columns:

| Column | Meaning |
| --- | --- |
| Licence | Masked key (`SMTPX-••••-••••-••••-VBF4`), ID and source. The full key is never stored. |
| Customer | Owner, or “Unassigned”. |
| Plan | Plan and product. |
| Status | Active, unused, expired, suspended, revoked. |
| Seats | Active websites / limit (`∞` = unlimited). |
| Expires | Date, “Lifetime”, or an **overdue** marker. |
| Actions | Open, email a new key (if a customer is assigned), edit. |

Filter by status or search by key suffix, customer or licence ID.

### 8.2 Create keys

1. Click **New licence** (or **Bulk generator** for batches).
2. Complete:

| Field | Notes |
| --- | --- |
| Product * | Required. |
| Plan | Optional. Without a plan the key has no feature bundle and uses server defaults. |
| Assign to customer | Optional. **Selecting a customer automatically emails them the key and licence details.** |
| Quantity | 1–500 in one go. |
| Key prefix | Defaults to `SMTPX`. Letters/numbers only. |
| Activation limit | Leave blank to inherit the plan. Set a number to override. |
| Duration (days) | Leave blank to use the plan. |
| Starts at | Defaults to now. |
| Expires at | Optional explicit expiry; overrides duration. |
| Source | Manual, trial or purchase. |
| Internal notes | Staff-only. |

3. Click **Generate license keys**.
4. The plaintext keys are displayed **once** at the top of the licences screen (or on the bulk generator page). Copy them before leaving the page; they cannot be recovered.
5. If a customer was selected, a confirmation email containing each key is queued automatically. Check that the mail queue is running (`php artisan queue:work`).

The bulk generator creates several keys at once and lets you copy the list. It follows the same field rules.

### 8.3 Licence page

Open a licence to see:

- masked key, customer, plan, seats used/remaining, start, expiry, source and creator;
- plan feature chips;
- internal notes;
- **Renew licence**, **Change plan**, **Manually activate a website**;
- activated websites with inline **Open**, **Deactivate** and **Remove**;
- licence history (generated, extended, suspended, site events);
- subscriptions and transactions for that licence.

### 8.4 Renew a licence

In **Renew licence**:

- **Renew 1 year** — adds 365 days.
- **Renew 30 days** — adds 30 days.
- **Renew N days (plan name)** — uses the plan's configured duration.
- **Custom days** — enter any 1–3650 and click **Renew**.

Renewal rules:

- Time is added to the **current expiry** when it is in the future, so renewing early never loses paid time.
- An expired licence restarts from today.
- Any open subscription on the licence is extended by the same number of days and set to active.
- Lifetime licences show “no renewal needed”.
- The customer sees the new expiry after the next verification.

### 8.5 Change plan

1. Choose the target plan (same product only).
2. Click **Apply plan**.
3. The licence takes the new plan's website limit and features.
4. If the licence already has more active websites than the target plan allows, the change is refused with an error; remove sites first.

### 8.6 Email a new key

Use **Email new key** in the page header (or the envelope icon in the list/customer profile).

What happens:

1. A new CSPRNG key replaces the stored hash.
2. Every active website on the licence is deactivated and its token invalidated, releasing the slots.
3. A confirmation email with the new key is queued to the customer.
4. The new key is shown once in a green banner.

Use this for a lost key or a compromised key. The customer must enter the new key in WordPress again.

If the licence has no customer, the action is refused — assign a customer first.

### 8.7 Suspend, reactivate, revoke, delete

| Action | Effect |
| --- | --- |
| **Suspend** | Licence status becomes suspended. Every website check is rejected immediately, with **no grace period**. The customer is emailed if the licence has one. |
| **Reactivate** | Sets the licence active. Expired licences get a fresh plan duration. Restoring a **revoked** licence is restricted to a super admin. |
| **Revoke** | Permanent lock: all active websites are deactivated, tokens invalidated, and the licence cannot be used. A revoke notification can be sent. |
| **Delete unused key** | Only for keys with status **unused** and no activations. Active or used keys cannot be deleted. |

### 8.8 Manually activate a website

Use this when a site cannot reach the API or a customer needs a pre-registered slot.

1. Enter the site URL (must be a valid http/https URL).
2. Optionally add a site name and environment (production, staging, development, local).
3. Click **Activate website**.

This pre-registers the site and reserves a slot before the customer activates. The site can then activate normally with its key; that normal activation rotates the token. A one-time **manual activation token** is displayed for controlled provisioning and testing — the plugin's normal **Activate licence** screen does not ask for it.

Manual activation is also the fix when a site cannot reach the API long enough to complete normal activation, but the slot must still be reserved.

---

## 9. Websites

### 9.1 Website list

Open **Websites**. Each row shows the site URL, owner, licence, plan, environment, status, last verification and WordPress/plugin versions.

Filters: search (URL, site name, customer), status, licence. The list supports **bulk removal** with an optional reason; this releases slots and invalidates tokens.

### 9.2 Status meanings

| Status | Meaning |
| --- | --- |
| **Active** | Site is registered, token valid, consuming a slot. |
| **Deactivated** | Slot released and token invalidated. The site can re-activate if a slot is free. |
| **Removed** | Removed by an administrator; slot released, token invalid, removal event recorded. |
| **Blocked** | The site cannot verify or re-activate until unblocked. |

### 9.3 Remote controls

Open a website to use:

- **Deactivate website** — releases the slot immediately. The plugin locks on its next check (usually as soon as someone opens wp-admin).
- **Remove from license** — same practical effect with a removal record and customer notification. An optional reason is stored.
- **Block website** — refuses future verification and re-activation.
- **Unblock / allow re-activation** — the site must activate again to receive a new token.
- **Reassign to another license** — moves the site to a different licence of the same product, if the target has a free slot. The site must re-activate afterwards.
- **Internal notes** — free text for staff.

The page also lists recent API verification requests and licence events, which is the fastest way to diagnose “licence not working” reports.

### 9.4 Deactivation vs removal vs revocation

- Deactivate/remove a **site**: the licence stays valid, only that installation loses access.
- Suspend/revoke a **licence**: every site on that key loses access.
- Suspend a **customer**: every licence and site belonging to that customer loses access.

---

## 10. Subscriptions

Open **Subscriptions**.

### 10.1 Create a subscription

1. Choose a customer.
2. Optionally attach one of their licences.
3. Choose an active plan.
4. Choose status: **Pending** or **Active**.
5. Click **Create subscription**.

The amount, currency and interval come from the plan. Lifetime plans have no end date. Creating a subscription does **not** by itself generate a payment or a key; it records the billing relationship.

### 10.2 Manage a subscription

Open a subscription to:

- **Extend** by a number of days (also extends the attached licence).
- **Change plan** (rules are the same as licence plan changes).
- **Cancel at period end** — remains active until the end date.
- **Cancel immediately** — suspends the licence as well.
- **Suspend subscription** — pauses the billing record only. The licence and its websites are not changed.
- **Reactivate subscription** — resumes a suspended subscription.

Filter by status or search by customer/reference.

---

## 11. Transactions

Open **Transactions**.

At the top: completed revenue (all time), pending amount and completed revenue this month.

### 11.1 Record a manual payment

Use this when money has arrived outside Stripe/PayPal/WooCommerce.

1. Choose the licence.
2. Choose the plan being paid for (must match the licence product).
3. Enter the amount.
4. Choose method: bank transfer, cash, cheque or other.
5. Reference: leave blank to auto-generate, or enter a unique bank/reference number.
6. Add notes if useful.
7. Click **Record payment & extend license**.

This creates a **completed** transaction, extends the licence by the plan duration and activates the subscription. Only do this after verifying the money arrived.

### 11.2 Mark a pending invoice paid

Open the transaction and click **Mark as paid**. This is for manual/bank-transfer invoices. The licence is extended only after this confirmation — never trust a customer saying they paid.

### 11.3 Refund

Open a **completed**, **superseded** or **awaiting_refund** transaction and click **Refund**. The transaction becomes `refunded`; **the licence is not automatically revoked**. Review the licence and suspend or revoke it if access should end.

### 11.4 Transaction statuses

| Status | Meaning |
| --- | --- |
| **Pending** | Invoice created, payment not confirmed. No access yet. |
| **Completed** | Payment confirmed; licence extended. |
| **Failed** | Provider declined or the attempt failed. |
| **Refunded** | Money returned. Access is a manual decision. |
| **Superseded** | A newer checkout for the same licence replaced this one. It must not extend the licence. |
| **Awaiting refund** | Payment was captured late on a superseded checkout. The licence was not extended twice; refund the customer. |

A late payment on a superseded checkout never extends a licence a second time.

---

## 12. Logs

The **Logs** screen has two tabs.

### 12.1 API requests

- Requests in the last 24 hours and error count.
- Filter by endpoint, result code or IP.
- Columns: time, endpoint, result, HTTP status, licence, website, IP.
- Use this to confirm whether a site actually reached the server and why a request was rejected (`invalid_key`, `license_suspended`, `activation_limit`, `site_invalid`, `invalid_signature`, etc.).

### 12.2 Admin activity

- Immutable audit trail: who did what, to which entity, when and from which IP.
- Filter by action (e.g. `license.revoked`) or administrator.
- Use it for disputes and internal reviews.

Logs are read-only.

---

## 13. Settings (super admin only)

Settings has six tabs. Click **Save settings** at the bottom to apply changes.

### 13.1 General

| Field | Purpose |
| --- | --- |
| SaaS application name | Shown in the admin header and emails. |
| Company name | Legal/brand name used in notifications. |
| Support email | Reply-to and support contact. |
| Admin notification email | Where admin alerts go; blank uses the first super admin. |
| Default currency | Used for new plans and summaries. |
| Timezone | All dates in the dashboard are displayed in this timezone. |
| Public API base URL | The URL the plugin uses, ending in `/api/saas-license/v1`. |

### 13.2 Licensing defaults

| Field | Purpose |
| --- | --- |
| Default licence duration (days) | Used when a key has no plan/duration. |
| Default activation limit | Used when a key has no plan limit. |
| Grace period (hours) | How long the plugin keeps working during a server outage. Never applies to expired, revoked or suspended licences. |
| Verification interval (hours) | How often the plugin re-checks. Lower = faster lockout, more API traffic. |
| API rate limit (per minute) | Per-client request limit. |
| Expiry reminders (days before) | Comma-separated list, e.g. `30, 7, 1`. |
| Auto-suspend on subscription expiry | Suspends licences when their paid subscription expires. |

### 13.3 Notifications

- Email admins when a website activates a licence.
- Email admins about deactivations.
- Customer email is queued; production needs a queue worker.

### 13.4 Email templates

Each event (`license.generated`, `license.activated`, `site.deactivated`, `payment.successful`, etc.) can override its subject and body. Leave the fields blank to use the built-in default shown as placeholder text.

Placeholders use `{{variable}}` syntax, e.g. `{{customer_name}}`, `{{license_key}}`, `{{plan_name}}`, `{{expires_at}}`, `{{site_url}}`.

### 13.5 Payment gateways

- **Stripe:** secret key and webhook signing secret.
- **PayPal:** mode (sandbox/live), client ID, secret and webhook ID.
- **WooCommerce:** checkout URL, product ID and webhook secret.

Secrets are encrypted at rest and never shown again. Leave a field blank to keep the stored value; tick **Remove** to delete it. Configure webhooks at the provider pointing to the URLs in [api.md](api.md).

### 13.6 API & security

Read-only summary of the API base URL and the Ed25519 **public** key. The public key must match the key embedded in the plugin. It also lists the security model: timestamp + nonce, hashed keys/tokens, signed responses and idempotent webhooks.

Below the form is **Notification test**: enter an address and click **Queue test email** to confirm mail delivery and templates.

---

## 14. Admin users

Open **Admin Users** (super admin only).

### 14.1 Create an administrator

1. Click **New administrator**.
2. Enter name, email, role and status.
3. Set a password:
   - minimum 12 characters;
   - upper and lower case;
   - at least one number;
   - at least one symbol.
4. Confirm the password and save.

Passwords are hashed; they are never displayed.

### 14.2 Edit or remove an administrator

- Change name, email, role, status or password (leave password blank to keep it).
- Deactivate instead of deleting when you want to keep the audit trail tied to a real person.
- You cannot demote or deactivate your own account.

---

## 15. Common workflows

### 15.1 New customer, new key, automatic email

1. **Customers → Add customer** and save.
2. On the profile click **Create licence & email key**.
3. Choose plan and quantity, confirm the customer is selected.
4. Generate.
5. Copy the plaintext key if you also want to send it yourself — the customer receives it by email automatically.
6. The customer enters the key in WordPress → **Licence → Activate licence**.

### 15.2 Renewal request

1. Find the customer or licence.
2. Open the licence.
3. Click **Renew 1 year** (or the period the customer paid for).
4. Tell the customer to click **Verify now** in WordPress, or wait for the next automatic check.

### 15.3 Paid invoice

1. Confirm the money arrived in the bank/provider dashboard.
2. Open **Transactions**, find the pending reference (or record a new manual payment).
3. Mark it paid (or record it).
4. Confirm the licence expiry moved and the subscription is active.

### 15.4 Customer lost their key

1. Open the licence.
2. Click **Email new key** and confirm.
3. Warn the customer that the previous key and all current site activations are invalid.
4. They must enter the new key in WordPress → **Licence**.

### 15.5 Move a site to another licence

1. Open the website.
2. Use **Reassign to another license**, choosing a licence with a free slot.
3. The site must re-activate to get a new token.

### 15.6 End access

- One site: **Websites → Deactivate/Remove**.
- All sites on a key: **Licence → Suspend** (reversible) or **Revoke** (permanent).
- Every key for a person: **Customer → Suspend**.
- Billing stopped but access until period end: **Subscription → Cancel at period end**.

---

## 16. Troubleshooting

| Symptom | Check | Fix |
| --- | --- | --- |
| Plugin says “invalid key” | Logs → API requests; licence exists and key was copied correctly | Reissue with **Email new key** |
| Plugin says “site not authorised” | Websites list: activation status | Remove the stale activation, then activate again |
| “Activation limit reached” | Licence seats used / plan website limit | Remove a site, raise the plan limit, or change plan |
| Plugin works in grace but not active | API unreachable or signature failure | Check server URL, HTTPS, public key, logs |
| Customer got no key email | Queue not running or wrong email | Run the queue worker, fix email, reissue key |
| Renewal did not appear | Plugin has not verified yet | Click **Verify now** |
| Cannot delete plan | Plan has licences/subscriptions | Set it inactive |
| Cannot delete customer | Customer has licences | Archive instead |
| Payment pending but customer has access | Transaction not completed | Never grant access manually; confirm the payment first |
| Two invoices for one renewal | Second became `superseded` | Refund the extra if charged; it will not extend twice |

---

## 17. Security rules for staff

1. The full key is shown **once**. Never store it in tickets, chat or spreadsheets.
2. Never mark a payment complete without verifying it in the provider/bank.
3. Use **Suspend** before **Revoke**; revoke is permanent and super-admin-only to reverse.
4. Do not share super admin accounts. Create named accounts and assign the least role needed.
5. Payment gateway secrets are write-only; never ask a customer for theirs.
6. Treat the Ed25519 public key as public but never paste the private key anywhere.
7. Review **Activity Logs** after any dispute.
8. Keep the queue worker running; otherwise customers do not receive key and payment emails.

---

## 18. Status reference

### Licence

`unused` → key generated but never activated · `active` → usable · `expired` → past expiry · `suspended` → temporarily blocked · `revoked` → permanently blocked.

### Website

`active` → registered and consuming a slot · `deactivated` → slot released, can re-activate · `removed` → removed by admin, can re-activate if allowed · `blocked` → refuses verification and activation.

### Subscription

`pending` → created, not yet active · `active` → in force · `past_due` → payment late · `cancelled` → ended or ending · `suspended` → paused · `expired` → past end date.

### Transaction

`pending` → awaiting confirmation · `completed` → paid and licence extended · `failed` → declined · `refunded` → money returned · `superseded` → replaced, must not extend · `awaiting_refund` → late capture on a superseded checkout.

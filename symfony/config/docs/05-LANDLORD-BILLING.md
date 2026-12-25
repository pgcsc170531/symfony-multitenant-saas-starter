# 05 — Landlord billing: invoices, claims, payments, Paystack, permissions

**Status:** **built** (2026-12-25) — the plan was written 2026-12-24 while F7.2 slice 1 was being committed; §7 records what was built after it. What is still open is listed at the end of §7 (server push, dedicated virtual accounts).
**Read this first** if you want to know how a Salepoint business pays for its
subscription, how the console sees that money, and what each slice adds.

Reference for every mechanism here: **PaySync**
(`/home/ibrahim/projects/paysync`) — `docs/LANDLORD-PRICING-AND-BILLING.md`,
`landlord/Billing/**`, `landlord/Models/VirtualAccountModel.php`,
`landlord/Funding/DepositIntake.php`, `app/Controllers/Landlord/Payments.php`.
AGENTS.md §2 rule 10 says copy how PaySync resolved the same problem rather than
inventing one; where a divergence is deliberate it is named below.

---

## 1. Who pays whom

| Party | Pays | Sees it on |
|-------|------|-----------|
| A business (tenant) | its subscription — card via Paystack, or a transfer to its **dedicated virtual account** | the business's **Subscription desk** (`/subscription`, F7.5) |
| An operator | nothing — they generate invoices, approve transfer claims, record offline payments | the console (`app.salepoint.ng`, F7.2) |

Money never moves through a business's own sales: subscriptions are billed by
the **registry** (`sp_landlord`), the same separation PaySync keeps between
`payroll` and `landlord`.

---

## 2. The ledger we already have (do not redesign)

`sql/landlord_schema.sql` already carries the whole ledger, and CI3 already uses
it — Symfony ports it, it does not invent a new one:

| Table | Role |
|-------|------|
| `plans` | the catalogue (`price_monthly`, `price_yearly`, limits, `status`) |
| `subscriptions` | the agreement a business was **sold**: `plan_code`, `price_snapshot`, `billing_cycle`, `period_start/end`, `grace_days`, `status` (`trialing\|active\|past_due\|suspended\|closed`) |
| `invoices` | `number`, `total`, `currency`, `status` (`issued\|paid\|void`), `due_at`, `last_reminder_at` |
| `invoice_lines` | what the invoice is made of |
| `invoice_payments` | one row per payment received against an invoice (`amount`, `method`, `reference`) |
| `credit_notes` | money we owe back |
| `billing_claims` | a **customer-reported** transfer (`amount`, `method`, `reference`, `proof_path`, `status` `pending\|approved\|declined`, `reviewed_by`) |
| `billing_notices` | every message we sent about billing (`notice`, `channel`, `status` `sent\|skipped\|failed`) |
| `landlord_settings` | `dunning`, `billing` knobs (grace days, reminder cadence, `offerOnlinePayment`) |

Two rules that follow from the schema and must survive the port:

1. **`price_snapshot` wins.** Editing a plan never re-prices an existing
   business — it already ships like that in `/landlord/plans` and
   `LandlordPlanRepository`.
2. **An invoice is settled once and only once.** `invoice_payments` is the
   ledger; marking paid twice must be refused, not silently doubled. That is
   the "an invoice cannot be settled twice" Playwright case waiting in
   `tests/e2e/landlord-modules.spec.ts`.

---

## 3. `pending_activation` — provisioned but not yet paid  *(built 2026-12-24)*

**Built as:** `landlord_010_pending_activation.sql` (one enum value + `tenants.trial_days`).
`trial_days` NULL = the platform's 14 days; `0` = no trial, which is what the
register form's *Start on the 14-day trial* checkbox turns off. Provisioning then
finishes in `pending_activation` instead of `active`; `Tenant::isServiceable()`
lets that status reach the app and `isReadOnly()` refuses every write with the
Subscription desk as the way out; the ladder's new `activate` rung (first paid
period) flips it to `active`, and never warns or suspends a shop that has never
traded.


Today `tenants.status` is
`requested | provisioning | active | suspended | closed | failed`, and
`billing_notices` has no state for "the database exists, nobody has paid
yet" — CI3 fakes it with `active` and a subscription that is `trialing`.

PaySync separates the two (`pending_activation`), and so should we, because the
console's dashboard has to answer "who is live" honestly:

```
requested -> provisioning -> pending_activation -> active
                                   |                 |
                                   +---- suspended <-+---> closed
```

- `provisioning` finishes → **`pending_activation`**: the business exists, can
  sign in and read its Subscription desk, but the business app refuses writes
  until a plan is paid (the gate already reads `SP_TENANT_STATUS`).
- The first invoice is marked paid (operator, claim approved, or Paystack
  webhook) → `active`.
- Additive migration: one `ALTER TABLE tenants MODIFY status ENUM(...)` adding
  `pending_activation` (no data rewrite). `LandlordTenantRepository::STATUSES`
  and the fleet chips pick it up from the same list.

The gate for writes stays **one** place: `TenantSubscriber` + the tenant status
(`suspended` → 402, `pending_activation` → 402 with the billing message),
exactly as `suspended` already works.

---

## 4. What each slice ships

### Slice 1 — businesses, plans, audit  *(built 2026-12-24, this commit)*

`/landlord/tenants`, `/landlord/tenant/{id}`, `/landlord/plans`,
`/landlord/audit`, JSON writes, the read-only health probe, the shared console
chrome (`Ui\LandlordConsole`), 4 Playwright cases, manual page.

### Slice 2 — invoices, claims, billing settings, reminders  *(invoices built 2026-12-24; rest pending)*

Port of CI3 `landlord/Invoices.php`, `landlord/Claims.php`,
`landlord/Billing.php` + `Tenancy/{BillingInvoice,BillingSettings,BillingNotifier,Dunning,PlanLimits}`.

**Built so far (2026-12-24):** `LandlordInvoiceRepository`, `App\Billing\BillingInvoice`,
`App\Billing\PlatformBilling::settle()`, `App\Billing\BillingSettings`, and the six
invoice routes below for generate / renew / mark_paid / void / credit. The
settlement runs in a transaction with the invoice row locked, so the second
press cannot pass the status check — the "an invoice cannot be settled twice"
Playwright case is green.

**Still to build:** the billing settings screen (`/landlord/billing` + dunning run),
the **Send reminder** button, the printable invoice (`/landlord/invoices/print/{id}`,
waiting on the shared document renderer from F7.5) and `pending_activation`.

**Claims built 2026-12-24:** `/landlord/claims`, approve, decline, proof, plus
`App\Billing\BillingNotifier` (records a `billing_notices` row for every attempt).
Approving runs the same `PlatformBilling::settle()`, so a claim cannot be
approved twice or applied to a void invoice, and the notice says honestly whether
mail went out.

| New route | Method | What it does |
|-----------|--------|--------------|
| `/landlord/invoices` | GET | every invoice: number, business, amount, status, due date |
| `/landlord/invoices/generate/{id}` | POST | sell the next period to a business (uses `PlanLimits` + the plan snapshot) |
| `/landlord/invoices/renew/{id}` | POST | renew the current agreement |
| `/landlord/invoices/credit/{id}` | POST | credit note against an invoice |
| `/landlord/invoices/void/{id}` | POST | void an unpaid invoice |
| `/landlord/invoices/mark_paid/{id}` | POST | record a payment (`invoice_payments`) + settle → `active`; **refuses an already-paid invoice (409)** |
| `/landlord/invoices/print/{id}` | GET | the printable invoice |
| `/landlord/claims` | GET | transfer claims waiting for a human |
| `/landlord/claims/approve/{id}` | POST | approve → payment + settle |
| `/landlord/claims/decline/{id}` | POST | decline with a note |
| `/landlord/claims/proof/{id}` | GET | the uploaded proof image |
| `/landlord/billing` | GET/POST | the settings (`offerOnlinePayment`, grace days, reminder cadence) + dunning run |

New classes (names fixed now so the slices do not collide):

- `App\Repository\LandlordInvoiceRepository` (`search`, `get`, `lines`,
  `payments`, `create`, `addPayment`, `setStatus`, `unpaidForTenant`, `totals`)
- `App\Repository\LandlordClaimRepository` (`pending`, `get`, `decide`)
- `App\Repository\LandlordBillingRepository` (`settings`, `saveSettings`)
- `App\Billing\PlatformBilling` (`settle(invoice, amount, method, ref)` — the
  once-and-only-once rule lives here, in one transaction)
- `App\Billing\BillingNotifier` (writes `billing_notices`; the only place that
  emails a business about money)

**Reminder button.** `billing_notices` exists for exactly this, and CI3's
`Dunning` already writes it. The overview's *Periods ending within 14 days* card
gets a per-row **Send reminder** that queues a `period_ending` notice through
`BillingNotifier` and writes `billing.reminder_queued` to the audit trail. It is
a *queue*, not a fire-and-forget send: the worker (F7.3) delivers, and the row
in `billing_notices` is the record — the same shape as provisioning.

### Slice 3 — the provisioning queue screen and the worker (F7.3)

`/landlord/jobs` (queue rows, step log, retry, run), then
`Worker.php` commands: `provision`, `migrate`, `enforce`, `dunning`
(PaySync: `app/Commands/Tenant*.php`).

### Slice 4 — self-service signup + paying from the business (F7.4 / F7.5)

**Built so far (2026-12-24, F7.5 first half):** the Subscription desk
(`/subscription`) — plan + period on one tabbed card with the outstanding
amount as the second tab (three stacked cards pushed the invoice a screen down
on a phone), the bank details, the *I have paid this* claim form with an
optional slip upload (`POST /subscription/claim`, 4 MB, jpg/png/webp/pdf, stored
under `assets/upload/billing_proofs/<tenant_key>/`) and the claim history
rendered as a list on phones, never a sideways-scrolling table. A claim hides
the payment options on that invoice until the console answers it, so the same
invoice cannot be paid twice.

**Card path also built:** `App\Billing\PaystackGateway` (port of the CI3
`Tenancy\Paystack`, cURL only — no HTTP package), `POST /subscription/pay` →
hosted checkout, `GET /subscription/callback` → `verify()` then `settle()`, and
`POST /billing/webhook` on the apex host only: HMAC-SHA512 over the **raw**
body, `charge.success` only, reference shape `SP<invoice id>-<token10>` (the
legacy format, so no lookup table is needed), replay answers 200 and settles
nothing. The switch is doubly closed: `landlord_settings.online_payments` **and**
`SP_PAYSTACK_SECRET_KEY`/`SP_PAYSTACK_PUBLIC_KEY` must be present — no key, no
button. Fee from the webhook is written to `invoices.gateway_fee`.

Still to come in this slice: `payment_attempts` / `payment_events` /
`virtual_accounts` migrations (a DVA makes the transfer self-identifying), the
console switch screen (`/landlord/billing`), and the signup host.

```
apex host            registry                           business host
/signup  ----> tenants(status=requested) + queue
                 |
                 v  worker provisions database
              tenants(status=pending_activation) + first invoice (issued)
                 |
/signup/choose-plan -> /subscription (desk, on the business host)
                 |
                 +--> pay by card  (Paystack checkout)     --+
                 +--> pay by transfer (virtual account)     --+--> Billing::settle()
                 +--> upload proof (billing_claims pending) --> console approves
```

**Paystack, copied from PaySync** (`landlord/Billing/Payment/PaystackGateway.php`,
`PaymentOptions.php`, `app/Controllers/Landlord/Payments.php`):

| Piece | Salepoint |
|-------|-----------|
| Provider config | `APP_*` / `PAYSTACK_*` env, never a database or a screen; `App\Billing\PaymentOptions` decides whether the button appears, and **fails closed** (no key = no button) |
| Card | `transaction/initialize` with our `reference` (unique = idempotency key), then `verify` on callback; the **webhook is the source of truth**, the callback only redirects |
| Dedicated virtual account (transfer) | one per business: a Paystack customer (`customer_code`) → `virtual_accounts` row (`tenant_id`, `gateway`, `customer_code`, `account_number`, `bank`, `is_active`) → shown on the Subscription desk as "Transfer to <bank> <NUBAN>" |
| Inbound transfer | `charge.success` with a `dedicated_account` payload resolves through `virtual_accounts.account_number` → credit the tenant's oldest unpaid invoice → `settle()` |
| Replays | `payment_events` (`gateway`, `event_id` UNIQUE) so a redelivered webhook is a no-op; `payment_attempts` (`reference` UNIQUE) for the card path |
| Operator switch | `landlord_settings.offerOnlinePayment` — on/off without a deploy |

Migrations (registry, additive, per `sql/landlord_migrations/`):
`payment_attempts`, `payment_events`, `virtual_accounts`.

**Why a dedicated virtual account rather than "transfer and upload proof".**
Proof-by-upload stays (some businesses will pay from a bank app they already
have), but a DVA removes the reconciliation work: the reference *is* the account
number, so a transfer identifies the business without a human reading a
narration line. Same reasoning as PaySync's `DISBURSEMENT-FUNDING.md` §88.

---

## 5. Permissions — every console route, like the Edus/PaySync catalogs

**Status: built 2026-12-24** (before slice 2, on purpose — money actions must
not be open to a support login).

The tenant app already has a catalogue (`App\Security\PermissionCatalogue`,
`App\Security\Permissions`) ported in F1.3. The console had **none** until now:
any operator cookie could do anything, because `landlord_users.role` was stored
and never read.

| Piece | File |
|---|---|
| The catalogue (keys + seeded role map) | `src/Security/ConsolePermissionCatalogue.php` |
| The resolver (one call per request) | `src/Security/ConsolePermissions.php` |
| The table accessor | `src/Repository/LandlordRolePermissionRepository.php` |
| The schema + migration | `sql/landlord_schema.sql`, `sql/landlord_migrations/landlord_003_console_permissions.sql` |
| The 403 screen | `templates/landlord/forbidden.html.twig` |
| Unit tests | `tests/Security/ConsolePermissionsTest.php` |
| Browser cases | `tests/e2e/landlord-permissions.spec.ts` |
| Dev seeder for a scoped operator | `tools/seed-console-operator.sh` |

Matching PaySync's route filters (`permission:landlord.tenant.manage`,
`…billing.manage`, `…domain.manage`, `…tenant.view`):

| Key | Guards |
|-----|--------|
| `console.view` | `/landlord/dashboard`, `/api/landlord/health` |
| `console.tenant.view` | `/landlord/tenants`, `/landlord/tenant/{id}` |
| `console.tenant.manage` | create, update, suspend, resume, close |
| `console.domain.manage` | add_domain |
| `console.plan.manage` | `/landlord/plans` + save |
| `console.billing.view` | `/landlord/invoices`, `/landlord/claims` (read) |
| `console.billing.manage` | generate, renew, credit, void, mark_paid, claim approve/decline, billing settings, dunning, send reminder |
| `console.jobs.manage` | `/landlord/jobs` + retry/run |
| `console.audit.view` | `/landlord/audit` |

Storage: `landlord_role_permissions (role, permission)` in the registry.
`landlord_users.role` is now `ENUM('owner','operator','billing','support')`:

| Role | Holds |
|------|-------|
| `owner` | every key, **implicitly** — no rows needed, so the vendor can never be locked out of its own console by a missing seed |
| `billing` | view everything commercial, and act on money (`console.billing.manage`) |
| `support` | read only: businesses, invoices, audit |
| `operator` | the pre-roles default, kept read-only so an old account does not silently keep full access |

A role with no rows gets **nothing** (fail closed), and a key the catalogue does
not define can never be held by anyone — a typo in a route's requirement locks
the route instead of opening it.

Enforcement: one place per controller. `LandlordAdminController::guard($request,
'console.billing.manage')` and the same check on the overview / health probe
(`console.view`). Three refusals, three answers: not a console host → 404; no
operator session → redirect or 401 envelope; operator without the key → the 403
screen (`landlord/forbidden.html.twig`) or a 403 envelope, **plus an
`auth.forbidden` audit row** naming the key, the path and the role. The rail
also drops the sections the operator may not open — a hidden button is not the
gate; the server check is.

Roles are assigned by SQL in development (`tools/seed-console-operator.sh`):
the CI3 console never had an operator-management screen, so none was invented.

---

## 6. Order of work (and why)

1. **Permissions** — *built 2026-12-24*. Every later slice lands on a gated
   route.
2. **Slice 2 (invoices/claims/settings/reminder)** — no gateway, closes F7.2.
3. **`pending_activation` + status migration** — needed by both the worker and
   the first payment.
4. **F7.3 worker** — nothing to provision or dunning without it.
5. **F7.4 signup → F7.5 Subscription desk + Paystack card → virtual accounts.**
   Card first: it is one initialize + one verify + one webhook. The DVA adds a
   customer, an account number and a resolution rule on the same webhook.

Each slice keeps the same definition of done as the rest of the migration
(AGENTS.md §11): JSON envelope, translation packs, 390 px, parity move, no
`fixme`, manual page.

---

## 7. Built since this plan was written (2026-12-24)

| Piece | Where | Note |
|-------|-------|------|
| Renewal **proposals** | `invoices.status = 'draft'` (migration `landlord_004`), `PlatformBilling::proposeRenewals()`, `POST /landlord/invoices/issue` / `/discard` | A computed draft, invisible to the business until an operator presses Issue. Scan runs when the invoices screen opens; `renewal_lead_days` (default 30) decides how early. One open thing per business. |
| The shop is **told** | `DashboardController::billingNotice()` + card on `dashboard.html.twig` | Issued invoice → amount, due date, *Review and pay*. Period ending with nothing owed → quieter line. Red when overdue. |
| Native **alerts** | `public/sw.js` (notifications only, caches nothing), `manifest-app.webmanifest`, `assets/js/alerts.js` | Permission asked on a button, one alert a day per invoice; `sw.js` already listens for `push` so server push only needs the sender side (VAPID). |
| **Health feed** | `app_errors` (migration `landlord_005`), `App\Health\ErrorLog`, `/landlord/health` | One row per distinct 5xx (fingerprint), hit counter, first/last seen, plain-English hint. 4xx deliberately excluded. Grant added to `docker/initdb/05-grants.sh`. |
| **Overview** | `/landlord/dashboard` | "Needs your word" queue (proposals, claims, overdue invoices) + health tile. |
| **Support desk** | `support_tickets` + `support_messages` (migration `landlord_006`), `/support`, `/landlord/tickets` | A thread per question; state follows who spoke last. |

### Still open

1. **Server push (VAPID)** — deliver a notification while the app is closed. Needs a key pair, a `push_subscriptions` table and a sender called by the same worker that sends reminders.
2. ~~**`/landlord/billing`**~~ — **built 2026-12-24**: settings, the reminder
   preview + send, and the notice history. Also the dunning job itself
   (`app:tenant:dunning`, `App\Billing\Dunning`) and the overview's
   *Send reminder* button.
3. **Dedicated virtual accounts** (`virtual_accounts`) — the transfer path that identifies a shop by its account number.

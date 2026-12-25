# 10 — Delivery agencies (a fourth tier on the same registry)

**Status:** A0–A4 **built**. A3 built without the custom-domain item (owner decision 2026-12-25: an agency lives **only** on `<key>.<base>` under salepoint.ng — see §1); A4 (rate limits, isolation sweep, i18n sweep) built 2026-12-25 — the handout PDFs are still produced on the Windows host.
**Read with:** `06-ECOSYSTEM.md` (map, E1–E4, E10), `07-GROUP-COMPANIES.md` (links, billing),
`docs/online/BRANCH_NETWORK.md` (the token'd partner-API pattern this reuses).

---

## 1. What it is

A **delivery agency** is a tenant of a second kind:

- signs up on the apex like a shop does;
- pays a **monthly subscription** like a shop does (plan `tier='agency'`);
- gets a **delivery portal** at `<key>.<base>` **and nowhere else**: an agency never
  gets a custom domain (owner decision, 2026-12-25). Its business stays inside the
  salepoint.ng platform — `TenantDomainRepository::add()` refuses it,
  `LandlordAdminController::addDomain()` refuses it, and `Registry::byHost()`
  resolves an agency on its platform host alone;
- submits **legal documents** and is **endorsed by shops** before it may take a
  single order;
- sees a board of **paid, undelivered orders** from shops in the cities it covers;
- accepts, dispatches a **rider**, and pushes the status back to the shop.

It is **not** a shop: no till, no stock, no ledger.

---

## 2. What the existing app already has (and what it does not)

Today a shop fulfils its own online orders:

| Fact | Where |
|---|---|
| `shop_orders.fulfillment` = `pickup` \| `delivery`; `delivery_address`, `delivery_city`, `delivery_fee` | tenant DB |
| `payment_mode` (`cod`\|`bank_transfer`), `payment_status` (`unpaid`\|`pending_confirmation`\|`paid`\|`declined`) | tenant DB |
| `status`: `pending` → `confirmed` → `processing` → `ready_for_pickup` / `shipped` → `delivered` / `picked_up` / `cancelled` | tenant DB |
| `assigned_shipper_id` — a **staff `users` row**; `assignShipper()` sets `processing`; `markShipped`/delivered | `ShopadminRepository` |
| Store admin screens `shopadmin/orders`, `order_detail`, `shipping`, `payments` | `ShopadminController` |

There is **no external partner**: no rider, no agency, no delivery board. The
"shipper" is a member of the shop's own staff.

---

## 3. Data model

### 3.1 Registry (additive — `landlord_013_agencies.sql`)

```sql
ALTER TABLE `plans`
  ADD COLUMN `tier` ENUM('business','agency') NOT NULL DEFAULT 'business' AFTER `currency`;

CREATE TABLE `delivery_requests` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `shop_tenant_id`   INT UNSIGNED NOT NULL,
  `order_id`         INT UNSIGNED NOT NULL,        -- shop_orders.id in the shop's DB
  `order_number`     VARCHAR(30)  NOT NULL,
  `city`             VARCHAR(120) NOT NULL,
  `drop_area`        VARCHAR(160) NOT NULL,        -- NOT the full address (PII)
  `fee`              DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status`           ENUM('open','accepted','picked','delivered','failed','cancelled','expired')
                     NOT NULL DEFAULT 'open',
  `agency_tenant_id` INT UNSIGNED NULL,
  `expires_at`       DATETIME NOT NULL,            -- the board closes after 24h open
  `accepted_at`      DATETIME NULL, `picked_at` DATETIME NULL, `delivered_at` DATETIME NULL,
  `created_datetime` DATETIME NOT NULL, `updated_datetime` DATETIME NULL,
  PRIMARY KEY (`id`), KEY `ix_board` (`status`,`city`,`expires_at`),
  KEY `ix_shop` (`shop_tenant_id`,`order_id`), KEY `ix_agency` (`agency_tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `agency_documents` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`  INT UNSIGNED NOT NULL,
  `kind`       VARCHAR(40)  NOT NULL,    -- cac, id, address_proof, vehicle_list
  `path`       VARCHAR(255) NOT NULL,    -- outside the web root
  `status`     ENUM('uploaded','accepted','rejected') NOT NULL DEFAULT 'uploaded',
  `note`       VARCHAR(255) NULL,
  `created_datetime` DATETIME NOT NULL, PRIMARY KEY (`id`), KEY `ix_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `agency_endorsements` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `agency_tenant_id` INT UNSIGNED NOT NULL,
  `shop_tenant_id`   INT UNSIGNED NOT NULL,
  `note`       VARCHAR(255) NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_pair` (`agency_tenant_id`,`shop_tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

`tenant_links.grade` gains **`delivery`** (enum migration in the same file) — the
same token/scope/rotation mechanism as `group` and `network`, scopes
`delivery:read,delivery:status`.

### 3.2 Agency database (`sp_<key>`)

The provisioner seeds a small "agency" base schema (per-tenant, in the agency's
own DB):

| Table | Columns |
|---|---|
| `site_setting` | reused — name, logo, phone, primary colour |
| `users`, `roles` | reused — the agency's own logins |
| `riders` | `id, fullname, phone, active, created_datetime` |
| `jobs` | one row per accepted `delivery_requests`: `request_id, order_number, city, area, fee, rider_id, status, accepted_at, picked_at, delivered_at` |

(No `orders`, `inventory`, `customers` — an agency has no books.)

---

## 4. The lifecycle

```
visitor → /agency/signup on the apex → tenant (kind='agency') + agency DB, 14-day trial
   → portal: onboarding checklist (documents, coverage cities, invite shops)
   → submit documents + collect ≥ N shop endorsements   (N = 2, BillingSettings)
   → console: approve the agency (or reject with a reason)
   → board: paid delivery orders in its cities           (the agency is now "approved")
```

States of an agency tenant: `requested → provisioning → pending_activation`
(active trial, not yet approved) → `active` (approved) / `rejected` (console) /
`suspended` (billing ladder).

**The gate is one flag.** `tenants.status` says whether it may trade at all; a
new column-free rule: an agency whose `agency_approval` is not `approved` sees
an empty board with "your account is being verified" — the board query filters
on approval, not on status.

### 4.1 Which orders go on the board

Only orders that are **paid** (or cash-on-delivery, which the rider collects)
**and** have `fulfillment='delivery'` **and** the shop **asked for a rider**:

1. Store admin order detail → **Request a rider**: choose *one agency* (from
   the approved agencies in that city) or *any agency* (the board).
2. The shop side calls `POST /api/delivery/request` (shop-side endpoint) which
   writes a `delivery_requests` row (`open`, `city`, `drop_area` = city +
   quarter only), creates the `tenant_links` row `grade='delivery'` if the
   agency is named.
3. The agency portal lists `open` rows for its cities; **accept** claims the
   row (`accepted`, `agency_tenant_id`).
4. After accepting, the agency's dispatcher fetches the job's delivery details
   from the shop's partner API (`GET /api/partner/delivery/{request}`, token) —
   name, phone, address. **The registry never holds customer PII.**
5. The agency assigns a rider (its own `riders` table) and pushes status:
   `POST /api/partner/delivery/{request}/status` `{picked|delivered|failed}`.
6. The shop's staff screen shows the job, the agency and the rider; the shop
   order status moves with it — `picked` → `shipped`, `delivered` → `delivered`
   (`shipped_datetime` / `delivered_datetime` set), `failed` → back to
   `processing` with a notice.

Status transitions are the **shop's** rule (its order is the source of truth);
the agency is refused anything else with a sentence.

### 4.2 What a shop sees

- Order detail: `Delivery: Agency <name> · rider <name> · accepted 14:02 · picked 14:40`.
- Shops → **Delivery agencies**: approved agencies in its city, the ones it has
  worked with, and an **endorse** button.
- **Endorse** requires: the shop is `active` (not trial), the agency is in the
  same city, and the pair is new (unique). Endorsements are visible to the
  console only.

---

## 5. Money

| Item | Rule |
|---|---|
| Agency subscription | a plan with `tier='agency'` (its own price, monthly/yearly), billed like a shop's (`05`). **The 14-day trial starts at the approval, not at the signup**: `agency_approved_at` (landlord_014) is written the moment the gate completes (papers accepted + 2 endorsements) and `trial_ends` is set to that date + 14 days — a later document upload cannot restart the clock |
| Failure to pay | the ladder suspends the agency: the portal goes read-only, the board empties; **accepted jobs stay with the agency** (a customer is waiting) and are flagged on the console |
| Delivery fee | the shop's `delivery_fee` is collected from the customer as it is today; the agency is not paid per delivery in v1 (E10) |
| Later (A3) | optional commission: the registry records `fee` per request, and a monthly statement on the agency invoice |

---

## 6. Surfaces and routes

| Route | Host | Who | Purpose |
|---|---|---|---|
| `GET /agency/signup` | apex | visitor | signup form (company, key, city, contact, password) |
| `POST /api/agency/signup` | apex | visitor | creates the agency tenant + queue + inline provision (same flow as `SignupController`) |
| `GET /agency` | `<key>.<base>` (kind=agency) | agency user | board + jobs |
| `GET /agency/jobs`, `/agency/jobs/{id}` | agency host | agency user | accepted jobs, details via partner API |
| `POST /api/agency/jobs/{id}/{accept\|dispatch\|deliver}` | agency host | agency user | status |
| `GET /agency/documents` + `POST /api/agency/documents` | agency host | agency owner | KYC upload, status |
| `GET /agency/riders` + `POST /api/agency/riders` | agency host | agency owner | riders |
| `POST /api/delivery/request` | shop host | shop admin | put an order on the board |
| `GET /api/partner/delivery/{id}` | shop host | agency (link token) | masked → real details |
| `POST /api/partner/delivery/{id}/status` | shop host | agency (link token) | picked / delivered / failed |
| `/assets/brand/rider.svg` | every surface | — | **the tier's brand mark**: a rider on a scooter with the parcel. One file, used by the homepage `#agencies` section, the agency signup and the portal's empty board. It carries no tenant's name or price — an agency quotes its own fee — and its `alt` is translated (en/fr/ar). |

| `GET /landlord/agencies` (console) | console host | operator | applications, documents, endorsements, approve/reject, the trial date |
| `GET /` + `GET /features` | apex | visitor | the website: the agency is presented on the homepage (`#agencies`) and the whole feature list — incl. the trial rule — is on `/features` |

`TenantSubscriber`: a host whose tenant is `kind='agency'` serves only `/agency*`
(and `/auth`, `/help`, `/subscription`, `/assets`); a business host answers 404
for `/agency*`. Same one-owner rule as the console gate.

---

## 7. Phases

| Phase | Delivers | Acceptance |
|---|---|---|
| **A0 — foundation** | `landlord_013` (plans.tier, delivery_requests, agency_documents, agency_endorsements, `grade='delivery'`); `tenants.kind='agency'` provisioning (agency base schema: settings/users/riders/jobs); `/agency/signup` on the apex | e2e: an agency signs up → gets a DB → signs in to its portal; a business host 404s `/agency` |
| **A1 — trust gate** | documents upload + console review screen; endorsements from shops (invite code / pick); approval; the board stays empty until approved | e2e: new agency sees no orders; after 2 endorsements + approval it sees the board |
| **A2 — the board** | `delivery_requests` lifecycle, shop "Request a rider", partner API (token link), rider dispatch, status back to the shop order | e2e: paid delivery order → request → agency accepts → details via partner API → picked → delivered → shop order `delivered` |
| **A3 — polish** | rider phone page (magic link + OTP), monthly statement, console health for stale boards. **No agency custom domain** — dropped by owner decision: agencies stay on `<key>.<base>` (see §1) | 390 px checks, manual page |
| **A4 — hardening** | rate limits, isolation sweep (an agency must never read a shop DB), i18n sweep, handouts | the F8.1-style suite covers the new tier |

**A4 — built (2026-12-25).** The three doors with no session in front of them are
counted in the registry (`landlord_016` → `rate_hits`, the one registry table the
app may DELETE from, because it prunes its own old slots):

| Door | Bucket | Allowance |
|---|---|---|
| `POST /api/agency-signup` | one address | 10 an hour |
| `POST /api/rider/{token}/verify` | one link | 10 wrong codes per 15 min (300 per address) |
| `POST /api/rider/{token}/status` | one link | 40 moves per 10 min |
| `POST /api/partner/delivery/{id}/*` | one agency link | 240 a minute |

`App\Http\RateLimiter` is a fixed-window counter on the epoch (no cron, no
cleanup job) and **fails open** — a registry that cannot answer already takes the
platform down, and refusing a rider's "delivered" for a lost counter would lose a
delivery for no security gain. A refusal answers `429` with the standard JSON
envelope and `meta.retry_after`. The per-link cap is the real guard on the
six-digit code: a token is 48 hex characters, so a script can only ever guess
against one it already holds, and then only ten times per quarter hour.

The isolation sweep is `tests/Agency/AgencyIsolationTest.php`, a drift guard that
reads the whole tier (`AgencyController`, `AgencySignupController`,
`RiderController`, `PartnerDeliveryController`, `AgencyRepository`) and fails if
any query ever names a shop table, if a portal endpoint skips `portalUser()` (so
a shop host can reach `/api/agency`, which is on the shared path list), or if the
agency-only path list loses `/agency`, `/r/` or `/api/rider/`.
`tests/Security/RateLimiterTest.php` pins the window maths, and the 429 itself is
walked over HTTP in `tests/e2e/agency.spec.ts`.

i18n: every new string (`err_too_many`, the four bucketed messages) is in
`en`/`fr`/`ar` and `app:i18n:check --strict` is green. **Handouts** are not
generated here: `tools/make-handout.ps1` / `print-pdf.ps1` need PowerShell + Edge,
and this box has neither — run them on the Windows host to refresh
`docs/handout/`.

---

## 8. Open questions

| # | Question | Recommendation |
|---|---|---|
| A-Q1 | Must the order be **paid** before it goes on the board? | yes for `bank_transfer`+`paid`; `cod` orders are allowed (the rider collects) but flagged "cash on delivery" |
| A-Q2 | Does the board expire? | 24 h, then `expired`; the shop can re-request |
| A-Q3 | How many endorsements to approve? | 2 from **active** shops in the same city, operator can override with a reason |
| A-Q4 | Can a shop ban an agency? | yes — per link: `tenant_links.status='revoked'` hides it from that shop |
| A-Q5 | What if the agency deletes a job after accepting? | `failed` with a reason; the shop is notified and the order returns to `processing` |
| A-Q6 | Does the agency see the customer's phone before accepting? | **no** — never. Only after accepting, from the shop's partner API |
| A-Q7 | Is there a "rider" login on the platform? | not in v1: a per-job magic link opened on the phone (A3) |
| A-Q8 | Do agencies rank by rating? | not in v1 — list by city and name |

# 08 — Custom domains (a shop on its own hostname)

**Status:** D1 **built** (2026-12-25): migration, Settings → Domains, `app:domains:verify`, active-only resolution. D2 (TLS) and D3 open.
**Not for agencies.** A delivery agency lives only on `<key>.<base>`; it never gets
its own domain (owner decision 2026-12-25, `10-DELIVERY-AGENCIES.md` §1). The
refusal is in `TenantDomainRepository::add()`, in the console's `addDomain`, and in
`Registry::byHost()` (an agency resolves on its platform host only).

**Read with:** `06-ECOSYSTEM.md` §2–§4, `07-GROUP-COMPANIES.md`, `09-LEGACY-CUSTOMERS.md` §4,
`docs/online/MULTITENANT.md` (D1: "subdomain **+** custom domain").

---

## 1. What exists today

- `tenant_domains(id, tenant_id, host, is_primary, created_datetime)` — **an
  operator attaches a host in the console** (`POST /landlord/tenants/add_domain`),
  duplicate hosts refused.
- Host resolution (`Registry::byHost`): **exact host in `tenant_domains`**, then
  **one-label subdomain** (`acme.<base>` → tenant key `acme`).
- Cookies stay host-only (`cookie_domain = ''`) — a custom domain is a separate
  origin, exactly as it should be.
- TLS is deployment work today: nothing in the app knows about a certificate.

So a hostname *can* be attached; what is missing is the part a customer can
drive: **they type their domain, we tell them what to point at it, we check it,
we get it a certificate, and it starts working.**

---

## 2. Vocabulary

| Term | Meaning |
|---|---|
| **Platform subdomain** | `<key>.<base>` — always exists, the default address |
| **Custom domain** | `shop.example.com` — belongs to one tenant, verified, SSL'd |
| **Apex domain** | `example.com` itself (cannot carry a CNAME without ALIAS) |
| **Verify token** | random string per domain, the proof the DNS is really theirs's |
| **Primary host** | the one used in links, emails and print footers (`is_primary`) |

---

## 3. Data model (additive — `landlord_012_custom_domains.sql`)

```sql
ALTER TABLE `tenant_domains`
  ADD COLUMN `status`           ENUM('pending','verified','active','failed') NOT NULL DEFAULT 'active' AFTER `is_primary`,
  ADD COLUMN `verify_token`     CHAR(32) NULL AFTER `status`,
  ADD COLUMN `verify_method`    ENUM('cname','a','file') NOT NULL DEFAULT 'cname' AFTER `verify_token`,
  ADD COLUMN `verified_at`      DATETIME NULL AFTER `verify_method`,
  ADD COLUMN `last_checked_at`  DATETIME NULL AFTER `verified_at`,
  ADD COLUMN `last_error`       VARCHAR(255) NULL AFTER `last_checked_at`,
  ADD COLUMN `ssl_status`       ENUM('none','pending','issued','failed') NOT NULL DEFAULT 'none' AFTER `last_error`;
```

- Rows that exist today are `active` by the default (nothing breaks; the dev
  seeded `*.localhost` hosts keep resolving).
- `host` stays `UNIQUE` — one host belongs to exactly one tenant, forever.

**Resolution change (`Registry::byHost`):** the exact-host lookup filters
`d.status = 'active'`. A `pending` or `failed` custom domain is a 404, not a
half-working shop. The platform subdomain keeps working regardless.

---

## 4. What the owner does (the self-serve flow)

**Settings → Domains** (new screen, `setting/domains`):

1. *Add a domain* — type `shop.example.com` (or paste a URL; we strip
   `https://`, a path and a trailing dot). Refusals, each with its own sentence:
   - not a hostname (spaces, underscore, >253 chars, no dot);
   - it is a platform host (`app.<base>`, `<any>.<base>` when the key is not
     theirs);
   - it is already attached to this tenant (idempotent, no error);
   - it is attached to another tenant (409, "that domain is taken").
2. We create the row `status=pending` + `verify_token` and show **exactly what
   to put in their DNS**:

   | Case | Record | Name | Value |
   |---|---|---|---|
   | a subdomain (`shop.example.com`) | `CNAME` | `shop` | `<key>.<base>` |
   | the apex (`example.com`) | `A` (or `ALIAS`) | `@` | the platform IP |
   | `www.example.com` | `CNAME` | `www` | `example.com` (or the platform host) |

   With a "Copy" button and a short "if you do not know where this goes, send
   it to your domain provider's support" line (in EN/FR/AR).
3. **Check now** (or wait for the 5-minute verifier): we resolve the record and
   compare.

   - `CNAME` must resolve to `<key>.<base>` (or to the platform host);
   - `A` must resolve to the platform IP(s);
   - the platform subdomain's response must carry the tenant's brand (sanity
     check so we did not mix two tenants);
   - on success: `status=verified`, `verified_at=now`, `ssl_status=pending`,
     and the certificate is requested (§6). When the certificate is issued:
     `ssl_status=issued`, `status=active`.
4. Once active, the owner can press **Make this the main address** — sets
   `is_primary` on that row. The `<key>.<base>` subdomain stays reachable and
   **301s to the primary host** (E7). Emails, print footers and QR codes use the
   primary host.

**The console** can do all of this by hand as well (`add_domain` remains) —
needed for migrating customers who never log in before cutover.

---

## 5. Verification: where and how often

New command **`app:domains:verify [--domain=host] [--dry-run]`**:

```
* * * * * cd /app && php bin/console app:domains:verify
```

- looks at `tenant_domains WHERE status IN ('pending','verified')` and at most
  every `verify` run checks each host's DNS (a pending host every 5 minutes for
  48 hours, then every 6 hours, then `failed` after 7 days);
- DNS is read with `dns_get_record()` (`CNAME`, `A`) — no shell, no `dig` on the
  classpath; a resolver failure is "not yet", not "failed";
- a `verified` host is re-checked **daily**: if the CNAME disappears for 3
  consecutive checks the row goes `failed` (the shop falls back to its platform
  subdomain, and the console shows it in *Needs attention*). Recovery is
  automatic: the next successful check goes back to `verified/active`.
- `last_error` holds the plain-language reason (`CNAME is not there yet`,
  `points to another service`), shown on the screen — the owner never has to
  read a DNS zone to know what we saw.

---

## 6. Certificates (TLS)

The wildcard `*.<base>` certificate (deployment) covers every platform
subdomain. A **custom domain needs its own certificate**; that is the only part
the app cannot do alone. Two ways to run it, pick one for production (E8):

| Option | How | Notes |
|---|---|---|
| **Caddy with on-demand TLS (recommended)** | Caddy asks the app before issuing: `GET /api/domains/allowed?domain=shop.example.com` → `200` only if the host is a tenant domain with `status IN ('verified','active')`; `404` otherwise | one process, per-domain ACME HTTP-01, automatic renewal; the ask-endpoint is the whole app-side work |
| nginx + certbot | a deployment job calls `certbot --nginx -d <host>` for each verified domain | explicit, fits the current `docker/nginx`; needs a small worker/cron on the host, no app change |

The app adds: `POST /landlord/domains/ssl/{id}` to bump `ssl_status` back to
`pending` after a failure, and a line on the console **Health** screen when a
verified domain has `ssl_status='failed'` for more than a day.

`Host` header safety: resolution only maps a host to a tenant; authentication
still has to pass, and the session cookie is host-only — a forged `Host:` shows
a login page, never data (MULTITENANT §302).

---

## 7. Existing customers' domains (the migration case)

An existing CI3 customer uses their own domain today (`shopx.com` served by
whatever their DNS points at). During adoption (`09` §4) we do not touch their
DNS until the copy is verified:

1. adopt the database, verify the shop works on `<key>.<base>`;
2. attach their `shopx.com` (console action) → `pending`;
3. give them the switch: **either** a CNAME to `<key>.<base>` **or** the A
   record to the platform IP — whichever their provider supports at the apex;
4. verify → certificate → `active`;
5. **only then** the old DNS is removed (their provider, their timing).

If their apex cannot take a DNS record change (rare), the fallback is the
`www` CNAME (or a redirect) — the platform subdomain remains, so the shop is
never unreachable while DNS propagates.

---

## 8. Phases

| Phase | Delivers | Acceptance |
|---|---|---|
| **D1** | `landlord_012`; Settings → Domains (add, list, status, copyable DNS, Check now, make primary); `app:domains:verify`; `byHost` filters on `active` | e2e: add a domain on the demo tenant, add a record in a stub resolver → verified; pending host answers 404; another tenant cannot take it (409) |
| **D2** | TLS: `GET /api/domains/allowed` + Caddy on-demand (or the certbot job); `ssl_status` surfaced; console health line; 301 subdomain → primary | deployment doc + one real custom domain working over HTTPS |
| **D3** | bulk attach for the migrated customers (console: paste N domains → link to tenants), `last_error` copy in three languages, manual page | run against the real customer list |

---

## 9. Open questions

| # | Question | Recommendation |
|---|---|---|
| D-Q1 | Do we allow a **shop** and an **agency** to share a domain? | no — one host, one tenant; and an agency never gets a domain at all (2026-12-25) |
| D-Q2 | Is `www` required to work? | optional: suggest `www` CNAME to the apex, do not require it |
| D-Q3 | Do we auto-redirect `<key>.<base>` to a custom primary? | yes, 301 (E7) |
| D-Q4 | Do we let a customer bring a **subdomain of someone else's** (`shop.hosted.com`)? | yes — it is just a host; verify by CNAME |
| D-Q5 | Wildcard custom domains (`*.shopx.com`) | no in v1 |
| D-Q6 | Who pays for the certificate? | included; ACME certificates are free |

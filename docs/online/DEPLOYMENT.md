# Deploying Salepoint — Oracle Compute, via GitHub Actions

**Written:** 2026-12-28. **Status:** the deployment files are **in the tree**
(§10 — `docker-compose.prod.yml`, `symfony/Dockerfile.prod`, the nginx edge,
`tools/prod-*.sh`, `.github/workflows/deploy.yml`). What remains is the one-time
box work in §11 — operator-run, on the Oracle instance.

**Read with:** `docs/STATUS.md` §6 item 3 · `docs/online/BACKUPS.md` ·
`docs/online/CUTOVER-RUNBOOK.md` · `docker/nginx/salepoint.conf` (the real edge) ·
`symfony/AGENTS.md` · `symfony/config/docs/08-CUSTOM-DOMAINS.md` (custom domains).

---

## 0. In one paragraph

Salepoint ships as a **Docker Compose project on the Oracle Compute instance the
Edu deployment already uses**. GitHub is the single source of truth; a **push to
`main`** runs the tests (`.github/workflows/ci.yml`, already in the tree), builds
an **ARM64** image with buildx, pushes it to the registry, then **SSHs to the
Oracle box** and pulls/restarts the stack and runs the console commands — the
same shape as the Edu pipeline. The box is **shared**, so Salepoint gets its own
own directory, compose project, database container and volume. The box's
existing **host nginx on :80** (the one that fronts `edus.ng`) carries Salepoint's
vhost too, and **Cloudflare is the edge** — it holds the TLS certificate and
routes `salepoint.ng` / `*.salepoint.ng` to that vhost by Host header. (Azuracast
owns :443 on this box, so Salepoint brings no listener of its own; see §4.) The
app itself publishes **8091 on the loopback only** — never on the network — and
the host decides the surface: `salepoint.ng` is the website + signup,
`app.salepoint.ng` is the platform console, `*.salepoint.ng` is any business.

---

## 1. Target architecture

```
        GitHub  pgcsc170531/symfony-multitenant-saas-starter  (branch: main)
          │
          │  push to main
          └──► .github/workflows/deploy.yml  tests (calls ci.yml) → ARM64 image
                                             → ghcr.io → scp stack files → SSH
                                                        │
                                                        ▼
                               GitHub Container Registry (the workflow's own token)
                               ghcr.io/<owner>/saas-platform:<sha>  +  :latest
                                                        │
                                                        ▼
   ┌─────────────────── Oracle Cloud VM — shared with Edu (ARM64) ───────────────────┐
   │                                                                                 │
   │   Cloudflare (DNS + TLS, proxied, SSL mode "Flexible")                          │
   │     │ HTTP :80                                                                  │
   │     ▼                                                                           │
   │   host nginx :80  (/etc/nginx/conf.d/salepoint.conf) ── Host header ──► 127.0.0.1:8091
   │     salepoint.ng          → website + /signup + /agency/signup                  │
   │     app.salepoint.ng      → platform console (/landlord/**, /api/landlord/**)   │
   │     *.salepoint.ng        → one business per label (<key>.salepoint.ng)         │
   │     www.salepoint.ng      → 301 to the apex                                     │
   │                                                                                 │
   │   docker compose project `salepoint`   (directory /srv/salepoint)               │
   │     app     php-fpm + nginx in one container — 8091 on 127.0.0.1 only           │
   │     db      mariadb:10.11 — volume `salepoint_db_data` (sp_landlord + sp_<key>) │
   │     uploads named volumes: public/assets/upload + logo dir                      │
   │                                                                                 │
   │   host cron:  app:tenant:work · app:tenant:enforce · app:tenant:dunning ·       │
   │               app:domains:verify · tools/backup.sh                              │
   └─────────────────────────────────────────────────────────────────────────────────┘
```

Rules that do not change with the move (they are the product):

1. **One port, always subdomains.** The app listens on 8091 *inside* the
   container and on the host's loopback only. The only public listener is the
   box nginx on :80 behind Cloudflare. Never publish 8091 on 0.0.0.0, never add
   a second public port, never route a tenant by path or query.
2. **Fail closed.** An unregistered host is a 404, never a wildcard default.
3. **The database is the registry.** `sp_landlord` decides who exists; every
   business is one `sp_<key>` database.

---

## 2. What already exists vs. what has to be written

| Piece | State | Notes |
|---|---|---|
| `symfony/` application (459 routes, 65 controllers) | **exists** | PHP 8.2 / Symfony 7.4, one port 8091 |
| `.github/workflows/ci.yml` | **exists** | builds the dev compose stack and runs lint/i18n/PHPUnit/help checks on push + PR |
| `docker-compose.yml` (dev) | **exists** | bind mounts, `php -S`, `APP_DEBUG=1`, dev seeds in `docker/initdb/` — **not** the production file |
| `symfony/Dockerfile` (dev) | **exists** | comment says production moves to php-fpm once P6 lands — P6 has landed |
| `docker/caddy/Caddyfile` | **superseded** | the earlier container-edge design; the box cannot give Salepoint 80/443 (Edu's nginx holds 80, Azuracast holds 443) — §4 |
| `tools/backup.sh` + `docs/online/BACKUPS.md` | **exists** | dumps `sp_landlord`, every `sp_<key>`, uploads; sha256 manifest |
| `sql/landlord_schema.sql` + `sql/landlord_migrations/*.sql` | **exists** | additive, idempotent registry DDL (17 migrations) |
| `sql/migrations/db_upgrade_*.sql` | **exists** | 54 additive tenant migrations, applied by `app:tenant:migrate` |
| `docker/initdb/**` | **exists** | dev boot: `00` schema loop, **`01` dev seed (known credentials)**, `02` base dump, `03` sanitise, `04` acme clone, `05` grants |
| Console commands `app:*` | **exists** | worker, migrate, enforce, dunning, adopt, resync, files, domains:verify, retire:check, branch:link |
| `docker-compose.prod.yml` | **written** | `db` + `app` (php-fpm/nginx, `127.0.0.1:8091`); named volumes; `APP_ENV=prod` |
| `symfony/Dockerfile.prod` + `.dockerignore` | **written** | multi-stage (composer → php:8.2-fpm + nginx); the image carries the app and the sibling trees `sql/`, `docker/initdb/02-demo.sql`, `docs/manual/` under `/app` |
| `docker/prod/{nginx.conf,php.ini,entrypoint.sh}` | **written** | one port 8091 inside the container; upload/memory/opcache limits; php-fpm + nginx entrypoint |
| `docker/nginx/salepoint.conf` | **written** | the edge vhost for the box's nginx (`salepoint.ng`, `*.salepoint.ng`, `www` 301) — installed by the workflow |
| `.github/workflows/deploy.yml` | **written** | Edu-shaped: tests → ARM64 image → ghcr.io → scp stack files → nginx vhost → SSH `tools/prod-deploy.sh` → origin smoke — §9 |
| `.github/workflows/ci.yml` | **updated** | reusable (`workflow_call`) and its push trigger stops at `main` — one run per push |
| `tools/prod-deploy.sh` / `tools/prod-bootstrap.sh` / `tools/prod-cron.txt` | **written** | the on-box deploy path, the one-time bootstrap, the crontab — §6, §7, §9 |
| `.env.prod.example` | **written** | documents every production key; the real `.env.prod` is written on the box only — §5 |
| Trusted-proxy config (`framework.yaml` `when@prod`) | **written** | Symfony trusts `X-Forwarded-*` from the edge — §5.1 |

---

## 3. Hosts and DNS (`salepoint.ng`)

### 3.1 Host map — the code already implements this

| Host | Serves | Decided by |
|---|---|---|
| `salepoint.ng` (apex) | website `/`, `/features`, `/signup`, `/agency/signup` | `HomeController::isApex()` / `SignupController::apexOnly()`: `host === SP_BASE_DOMAIN` and not a console host |
| `app.salepoint.ng` | platform console: `/console`, `/landlord/**`, `/api/landlord/**` → login at `/landlord/login` | `SP_LANDLORD_HOSTS` (`LandlordGate`) |
| `<key>.salepoint.ng` | that business's app (single label → `tenants.tenant_key`) | `TenantSubscriber` |
| `<customer's own domain>` | that business, once its `tenant_domains` row is `active` | `Registry::byHost` exact-host lookup |
| anything else | 404 envelope | fail-closed |

Two production subtleties to respect:

- The apex host resolves to the **demo tenant context** (`SP_DEMO_TENANT`,
  `SP_DEMO_DB`). If no `demo` tenant exists, `Registry::demo()` returns a
  synthetic tenant and `/health` on apex reports `db_ok:false`. The homepage
  also links the live demo at `demo.salepoint.ng` and the console at
  `app.salepoint.ng/landlord/login`. So: **seed a real `demo` tenant** (or point
  `SP_DEMO_TENANT` at a real key) — then `https://demo.salepoint.ng` is the
  marketing demo and `https://salepoint.ng/health` is a real read.
- `www.salepoint.ng` is **not** a tenant and would 404 in the app, so the vhost
  answers it with a 301 to the apex before it ever reaches the container.

### 3.2 DNS — Cloudflare (proxied)

`salepoint.ng` lives on **Cloudflare**: the registry's nameservers point at the
Cloudflare zone, and every record below is **proxied (orange cloud)** so
Cloudflare terminates TLS and forwards to the box nginx on :80.

| Name | Type | Value | Why |
|---|---|---|---|
| `@` | A | `<ORACLE_IP>` | apex website + signup |
| `*` | A | `<ORACLE_IP>` | every `<key>.salepoint.ng` (Cloudflare free Universal SSL covers one level, which is exactly a tenant label) |
| `app` | A | `<ORACLE_IP>` | platform console |
| `www` | CNAME | `salepoint.ng` | 301s to the apex at the origin nginx |

Cloudflare settings that matter:

- **SSL/TLS mode: Flexible.** The origin speaks plain HTTP on :80 (Azuracast owns
  :443 on this box) — "Full" would make Cloudflare dial :443 and land on
  Azuracast. Enable **Always Use HTTPS** so a visitor is redirected at the edge.
- **WebSockets** stay on (default): the console's live screens use them.
- **Do not proxy custom domains' CNAMEs back at us** — a customer's DNS must
  stay grey-cloud until Cloudflare for SaaS is set up (§8).

The **cutover order matters** and DNS is deliberately **last** (§11): the box is
brought up and proven with the Host header before any visitor is sent to it, so
the old CI3 host keeps serving `salepoint.ng` until the switch.

A customer's own domain does **not** need a record in our zone: the customer
adds a **CNAME `shop.theircompany.com → <key>.salepoint.ng`** (preferred) or an
**A record to `<ORACLE_IP>`** at *their* DNS provider (§8).

### 3.4 Interim preview — `salepoint.edus.ng` (before the DNS switch)

`salepoint.ng` is still on the old CI3 host until the cutover, and `edus.ng` is
**already behind Cloudflare**. So the vhost also answers a preview host:

| Preview host | Answers as |
|---|---|
| `salepoint.edus.ng` | `salepoint.ng` (apex website) |
| `app.salepoint.edus.ng` | `app.salepoint.ng` (console) |
| `demo.salepoint.edus.ng` | `demo.salepoint.ng` (a business) |

nginx rewrites the Host header on the way in, so the application sees the exact
host it will see in production — no second `.env`, no second code path, and the
live name is untouched. The records live in the **edus.ng** Cloudflare zone:
add `salepoint` (A → `141.147.116.99`, proxied) for the apex.

Two limits worth knowing:

- **One label has a certificate.** Cloudflare's free Universal SSL covers
  `*.edus.ng`, i.e. `salepoint.edus.ng` — a two-label name like
  `demo.salepoint.edus.ng` has none until Total TLS (or a paid certificate) is
  on. The deeper names are therefore for `curl -H 'Host: …'` from the box and
  for a local hosts file, not for a browser over the edge.
- **Absolute URLs follow the rewritten host.** A page that builds a link from
  the request host (`getSchemeAndHttpHost`) prints `https://salepoint.ng/...` —
  the production name, which still reaches the old host until the switch.
  Browsing with relative links (everything in the console and the POS) is
  unaffected.

For a full local walk-through of every surface before the switch, point a
hosts file at the box and use plain HTTP — no Cloudflare involved:

```
141.147.116.99  salepoint.ng
141.147.116.99  demo.salepoint.ng
141.147.116.99  app.salepoint.ng
```

### 3.3 Certificates

- **Platform hosts** (`salepoint.ng`, `*.salepoint.ng`, `app.salepoint.ng`): the
  certificate is **Cloudflare's** — Universal SSL covers the apex and one level
  of wildcard, which is every hostname Salepoint needs. Nothing is stored on the
  box and nothing renews there: the origin serves HTTP on :80 and never proves
  possession of a key. That is also why there is no `certs/` directory in
  production any more.
- **Customers' own domains**: Cloudflare in front of the zone cannot terminate
  TLS for a hostname outside the zone. The supported route is **Cloudflare for
  SaaS — custom hostnames** (free tier covers 100 hostnames), which mints and
  renews the certificate at the edge. The app side of that contract is already
  built and must not be weakened: `GET /api/domains/allowed?domain=<host>`
  answers `200` only for a `tenant_domains` row that is `verified`/`active`, is
  not a platform host and is not an agency. Until custom hostnames are switched
  on, a custom domain verifies in the app (`pending → active`) but has no TLS —
  record that in the launch notes rather than leaving a customer to discover it.
- `SP_TLS_PROBE=1` stays on: `app:domains:verify` looks at the certificate the
  customer's host presents and moves `ssl_status` to `issued` once it is real.

---

## 4. The Oracle instance — shared with Edu

The Salepoint launch reuses **the same Oracle Compute instance that runs Edu**,
its GitHub secrets and its deploy shape. Everything below exists to make sure
the two never collide.

What the box already runs (from Edu's deploy notes, `symfony-docker-starter`):

- Edu's stack lives in `/root/projects`, publishes its app on **8082** (plus
  phpMyAdmin 8083 and MySQL 3306), and is served publicly through Cloudflare.
- **Azuracast held 8080/8025/443** on 2026-11-08 — confirm what owns 443 before
  the first `up` (§11 step 3).
- **There is no `git` on the box** → the deploy workflow copies the stack files
  with `scp` (paths preserved under `/srv/salepoint`); the image carries the
  rest (`sql/`, manual).
- The SSH secrets keep Edu's names: `VPS_SSH_HOST`, `VPS_SSH_USER`,
  `VPS_SSH_KEY`. The image needs no secret at all: it is published to
  **ghcr.io** with the workflow's own `GITHUB_TOKEN` (Edu's Docker Hub token is
  never touched).

| Concern | Rule |
|---|---|
| Directory | Salepoint lives at `/srv/salepoint`; do not share directories with Edu's stack |
| Compose project | `name: salepoint` — separate from Edu's project, so `docker compose down` in one never touches the other |
| Database | Own `mariadb:10.11` container (`salepoint-db`) and named volume `salepoint_db_data`. **Never** share a database server or volume with Edu; never run two apps against one `sp_*` schema |
| Ports | The box **already runs nginx on :80** for Edu's vhosts (`/etc/nginx/conf.d/edus.conf`) and **Azuracast owns :443**. Salepoint therefore brings no listener: it adds `/etc/nginx/conf.d/salepoint.conf` and publishes the container on loopback only. Measured on the box 2026-12-28: `:443` → docker-proxy (Azuracast), `:80` → nginx, `:8091` free. Never start a second 80/443 listener, never reload nginx without `nginx -t` first |
| App port | `127.0.0.1:${APP_PORT:-8091}:8091` — loopback only, so the only thing that can reach the container is the box nginx |
| Network | One compose network (`salepoint_default`) for db → app, plus the host nginx in front; nothing joins Edu's networks |
| CPU architecture | The instance is **Ampere ARM64** → the image is built with `docker buildx --platform linux/arm64` (same reason Edu's pipeline uses buildx) |
| Firewall | OCI security list + host firewall: open **22** (operator IPs only), **80**, **443**. Everything else closed. No 8091, no 8081, no phpMyAdmin (`phpmyadmin` is a dev service — do not deploy it) |
| Disk | Database volume plus a backup directory (block volume if available, e.g. `/mnt/backups/salepoint`), not the root disk |
| Memory | The box is shared; keep the dev-only services out of prod (no phpMyAdmin, no Playwright, no node_modules in the image) |

---

## 5. Environment — the production `.env.prod` on the VM

`/srv/salepoint/.env.prod` is written by the operator on the server, is never
committed (`.gitignore`), and is read by every command:
`docker compose --env-file .env.prod -f docker-compose.prod.yml …`. The
template with every key is `.env.prod.example`. Generate secrets with
`openssl rand -hex 24` (hex: safe in SQL, shells and compose).

| Variable | Production value | Why |
|---|---|---|
| `APP_ENV` | `prod` | Symfony environment (`when@dev` blocks apply only in dev) |
| `APP_DEBUG` | `0` | the dev compose hard-codes `APP_DEBUG: 1`; **prod must not copy that** |
| `APP_SECRET` | `openssl rand -hex 32` | framework secret; rotate loses nothing (sessions are in tenant DBs) |
| `SP_BASE_DOMAIN` | `salepoint.ng` | host → tenant suffix, apex detection, custom-domain comparison, email links |
| `SP_LANDLORD_HOSTS` | `app.salepoint.ng` | the console host (never a business) |
| `SP_BRAND` | `Salepoint` | the software's own name (never a client's) |
| `SP_DB_HOST` / `SP_DB_PORT` | `db` / `3306` | the Salepoint compose DB service |
| `SP_DB_USER` / `SP_DB_PASS` | `salepoint` / `<strong secret>` | runtime account — table-level grants on `sp_landlord`, ALL on its tenants |
| `SP_LANDLORD_DB` | `sp_landlord` | the registry database name |
| `SP_PROVISION_DB_USER` / `SP_PROVISION_DB_PASS` | `salepoint_provision` / `<strong secret>` | **dedicated account**, not root — needs `CREATE` + `GRANT OPTION` on tenant databases only (`sp\_%`) |
| `SP_DEMO_TENANT` / `SP_DEMO_DB` | `demo` / `sp_demo` | apex host resolution + homepage live-demo link (`demo.salepoint.ng`) |
| `SP_SESSION_COOKIE` | `ci_session` | sessions live in each tenant's `ci_sessions` table (unchanged format) |
| `SP_TLS_PROBE` | `1` | **new** — `app:domains:verify` looks at each custom domain's certificate |
| `SP_PLATFORM_ROOT` | `/app` | the trees baked into the image: `sql/`, `docker/initdb/02-demo.sql`, `docs/manual/` — the provisioner and the in-app manual read them from here |
| `SP_LOGO_DIR` | `/app/symfony/public/assets/img/logo` | the named volume `salepoint_logos`; nginx serves it as `/assets/img/logo/` |
| `SP_PAYSTACK_SECRET_KEY` / `SP_PAYSTACK_PUBLIC_KEY` | `sk_live_…` / `pk_live_…` | **new** — card payments stay off until the console switch `landlord_settings.online_payments` is on |
| `SP_BRANCH_SOURCE` | unset (`auto`) | branch links use the API as soon as a group link exists |
| `MYSQL_ROOT_PASSWORD` | `<strong secret>` | database container only; never reused by the app |
| `APP_PORT` | `8091` | the loopback port the host nginx proxies to; change only if 8091 is taken on the box |
| `APP_IMAGE` | written by `prod-deploy.sh` | the image last deployed — kept in `.env.prod` so cron and manual `docker compose` calls see the same image |

### 5.1 Trusted proxies — done (`framework.yaml` `when@prod`)

`symfony/config/packages/framework.yaml` now has a `when@prod` block:
`trusted_proxies: 'REMOTE_ADDR'` plus `trusted_headers: [x-forwarded-for,
x-forwarded-proto, x-forwarded-host, x-forwarded-port]`. The container port is
published on the loopback only, so the direct peer is always the box nginx — and
`when@prod` leaves the dev stack (`php -S`, no forwarded headers) and the test
suite untouched. The vhost forwards Cloudflare's `X-Forwarded-Proto` when it is
present (the app builds canonical URLs and sitemap links from the request
scheme) and falls back to `$scheme` for a direct hit on the origin.

### 5.2 Mail

`App\Mail\Mailer` hands messages to PHP `mail()` — the app has **no SMTP
settings** (ported from CI3). On a VPS there is usually no MTA, so billing
notices would be recorded in `billing_notices` with `skipped`. Options: install
a lightweight sendmail-compatible relay (e.g. `msmtp` → SMTP credentials) in the
prod image/host, or accept DB-only notices until a relay exists. Decide at
launch; do not silently assume email works.

---

## 6. First boot — one-time production bootstrap

**The dev seeds are not production bootstrap.** `docker/initdb/01-landlord.sql`
plants `admin@salepoint.local / admin123`, demo tenants `demo`/`acme` and
starter/standard/pro plans — that file is for laptops and is **not** in the
image. The production box is bootstrapped by `tools/prod-bootstrap.sh` (copied
there by the deploy workflow):

1. **`.env.prod`** — `cp .env.prod.example .env.prod`, fill every value,
   `chmod 600 .env.prod`.
2. **Nothing to install for TLS** — Cloudflare holds the platform certificate
   (§3.3). The nginx vhost is installed by the deploy workflow
   (`/etc/nginx/conf.d/salepoint.conf`, gated by `nginx -t`).
3. **One-shot bootstrap** (after the first workflow run has synced the files and
   pulled the image):
   `SEED_DEMO=1 bash /srv/salepoint/tools/prod-bootstrap.sh 'ghcr.io/pgcsc170531/saas-platform:<sha>'`
   — creates the runtime and provisioning accounts and their grants; applies
   the runtime account's **table-level** grants with the same
   `docker/initdb/05-grants.sh` dev uses (one source of truth, no drift);
   applies `sql/landlord_schema.sql` + `landlord_migrations/*` and the tenant
   pass via `tools/prod-deploy.sh`; creates the first `owner` operator
   (prompted; `OPERATOR_EMAIL` / `OPERATOR_NAME` / `OPERATOR_PASSWORD` to run
   unattended); with `SEED_DEMO=1` also provisions the demo business at
   `demo.<base>` (`app:tenant:work --tenant=<id>`) — the homepage links it and
   the deploy smoke test reads it.
4. **Plans** — create the real plans in the console (prices are an owner
   decision — never invented by an agent); the `01-landlord.sql` plans are dev
   data.
5. **Uploads** — the named volumes (`salepoint_uploads`, `salepoint_logos`) are
   created on first `up`; `tools/backup.sh` streams them out of the app
   container when the host has no assets directory.
6. **Cron** — install `tools/prod-cron.txt` with `crontab -e` (§7).

About the grants: the runtime account gets **table-level** grants on
`sp_landlord` (`landlord_audit` INSERT+SELECT only; `app_errors`/`rate_hits`
also DELETE) and ALL on each tenant database as it is created. It is **never**
granted a wildcard (`sp_%`) or `sp_landlord.*` — that pattern matches
`sp_landlord` too. The provisioning account holds
`ALL ON \`sp_%\`.* WITH GRANT OPTION` — written **unescaped** on purpose:
MariaDB only lets a grantor delegate through a database entry it treats as a
wildcard, so `sp\_%` is stored literally and `TenantSchema::grantTo()` fails
with `1044 Access denied for user 'salepoint_provision' to database 'sp_<key>'`
(measured 2026-12-28). `sp_%` therefore also matches `sp_landlord`, which is
why that password lives only in the app env and is used only by console
commands / the worker. The DB is `mariadb:10.11`, which supports
`ADD COLUMN IF NOT EXISTS`.

---

## 7. Cron on the VM

The lines are in **`tools/prod-cron.txt`** — install once with `crontab -e` on
the box. Each line runs inside the app container as www-data
(`docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T -u
www-data app php bin/console …`) and logs to `/var/log/salepoint-*.log`.
`tools/backup.sh` sources `.env.prod` and archives the upload volumes through
the app container when the host has no assets directory (production); its
restore command is in `BACKUPS.md` §Restoring.

| Schedule | Command | Purpose |
|---|---|---|
| every minute | `app:tenant:work --limit=5` | provisioning queue worker — completes signups whose inline provision failed |
| every 5 min | `app:domains:verify` | custom domains: DNS check for `pending` rows (immediate on each run), once a day for `active`; TLS probe moves `ssl_status` to `issued` (`SP_TLS_PROBE=1`) |
| daily 00:30 | `app:tenant:enforce --live` | billing ladder: paid → `past_due` (grace) → `suspended` (read-only) → resume when paid; idempotent |
| daily 07:00 | `app:tenant:dunning --live` | billing notices (recorded in `billing_notices`; mailed only if an MTA exists — §5.2) |
| optional, nightly | `app:daily-report:compile --tenant=<key> <YYYY-MM-DD>` | compile yesterday's report snapshot per active shop without waiting for a page visit |
| nightly 01:30 | `tools/backup.sh` | registry + every tenant + uploads + sha256 manifest into the off-root backup directory |

`app:tenant:migrate` is **not** a cron job — it runs in the deploy pipeline
(§9). `app:retire:check`, `app:tenant:adopt*`, `app:tenant:resync` are operator
commands; see `docs/online/CUTOVER-RUNBOOK.md`.

---

## 8. Customers' own domains (what the deployment must keep alive)

All of this is **built** (`08-CUSTOM-DOMAINS.md`, D1–D3); the launch must not
break the chain:

1. **Shop side** — Settings → Domains, add `shop.theircompany.com` (row in
   `tenant_domains`, status `pending`).
2. **Customer's DNS** — `CNAME shop.theircompany.com → <key>.salepoint.ng`
   (preferred), or `A → <ORACLE_IP>`.
3. **Verify** — the screen's "Check now" or the cron runs
   `DomainVerifier::check`: a CNAME must equal `<key>.<base>` **or** an A record
   must match an IP that `<key>.<base>` itself resolves to → status `active`.
4. **Certificate** — at the edge: Cloudflare for SaaS mints the certificate for
   a hostname outside the zone, and it asks
   `GET /api/domains/allowed?domain=<host>` first; the app answers `200` only
   for a `verified|active` business domain (never a platform host, never an
   agency). That endpoint is the whole security story — never disable it.
5. **TLS probe** — `SP_TLS_PROBE=1`; `app:domains:verify` marks
   `ssl_status=issued` after the certificate is visible. A "no" on the very
   first look is normal (the first handshake is what triggers issuance) and only
   becomes a failure after a day.
6. **Primary switch** — when the shop makes the custom domain primary **and**
   it is `active` + `ssl_status=issued`, `<key>.salepoint.ng` answers a **301**
   to the custom domain (GET/HEAD only — never a 301 on a POST).

Operational rules:

- **An agency never gets a custom domain** (owner decision 2026-12-25; enforced
  in `Registry::byHost`, `isAllowedForCertificate` and `assertSurface`).
- A customer on **Cloudflare** must keep the record **DNS-only** (grey cloud) —
  a proxied CNAME resolves to Cloudflare addresses and the verifier reports
  `points_to/other_ip`. The message the owner sees is already a sentence.
- HTTPS is required in production; plain HTTP remains only for `localhost`.
- Never create `tenant_domains` rows by hand to skip verification, and never
  widen the allow-list.

---

## 9. GitHub Actions — how a push becomes a deployment (Edu's shape, implemented)

| Step | Where | What |
|---|---|---|
| trigger | `deploy.yml` | `push` to `main`, or `workflow_dispatch` (optional `image_tag` = a commit SHA to redeploy — rollback) |
| concurrency | `deploy.yml` | `group: deploy-production`, `cancel-in-progress: false` — one deploy at a time; a newer push waits |
| `meta` | job | resolves the tag: the commit SHA, or the `image_tag` input (build skipped on a rollback) |
| `tests` | `uses: ./.github/workflows/ci.yml` | the whole CI suite (dev compose stack, lint, i18n, PHPUnit, help check) — a red commit never ships |
| `build` | login to `ghcr.io` with `GITHUB_TOKEN` (`permissions: packages: write`), QEMU + buildx, **`platforms: linux/arm64`**, `file: symfony/Dockerfile.prod`, `context: .` | pushes `ghcr.io/<owner>/saas-platform:<sha>` and `:latest`; `GIT_SHA` build-arg — **no registry secret to create** |
| sync | `appleboy/ssh-action` + `appleboy/scp-action` (the box has no git) | `mkdir -p /srv/salepoint/sql`; copies `docker-compose.prod.yml`, `docker/nginx/salepoint.conf`, `docker/initdb/05-grants.sh`, `tools/prod-deploy.sh`, `tools/prod-bootstrap.sh`, `tools/backup.sh` with paths preserved |
| edge | SSH | `sudo cp /srv/salepoint/docker/nginx/salepoint.conf /etc/nginx/conf.d/`, `nginx -t`, `systemctl reload nginx` — the test gates the reload, Edu's vhosts are never touched |
| deploy | SSH: `bash /srv/salepoint/tools/prod-deploy.sh '<user>/saas-platform:<sha>'` | pull → db up → refuse an unbootstrapped box → up `--wait` → lift `sql/` out of the image → `landlord_schema.sql` (idempotent) → unapplied `landlord_migrations/*`, tracked in `sp_landlord.landlord_migrations` (several files are NOT re-runnable) → `app:tenant:migrate` (per-tenant `schema_migrations`; skipped on an empty registry) → `cache:clear` as www-data → prune; writes the tag into `.env.prod`'s `APP_IMAGE` line |
| smoke | SSH, on the box | through the nginx vhost with the Host header the internet sends: `salepoint.ng/health` and `demo.salepoint.ng/health` → `ok:true` + `db_ok:true`; `app.salepoint.ng/landlord/login` → 200; `nope.salepoint.ng/health` → 404 |
| public check | the runner | `https://salepoint.ng/health` — **best effort** until DNS is moved to Cloudflare (§11); it warns, never fails, so a deploy is proven on the origin first |

Secrets to add in **this repo's** GitHub settings (same values as Edu):
`VPS_SSH_HOST`, `VPS_SSH_USER`, `VPS_SSH_KEY` (the Oracle box),
App secrets never live in GitHub —
they are in `/srv/salepoint/.env.prod` on the box.

**Rollback** — Actions → *CI/CD Pipeline* → *Run workflow* → `image_tag` =
the previous commit SHA. No tests, no build: the old image is deployed as-is.
Safe because every migration is additive (tenant and registry).

**Differences from Edu** (so an agent copying the Edu workflow does not invent
commands): Salepoint has no `app:landlord:update-schema` /
`app:tenant:update-schema` / `app:landlord:seed-plans` — those are Edu's.
Salepoint's equivalents are `app:tenant:migrate` and the
`sp_landlord.landlord_migrations` tracking table, applied by
`tools/prod-deploy.sh`. The image is a single-container php-fpm+nginx (not
FrankenPHP), and there is no phpMyAdmin service in production.

---

## 10. Where the config lives

| File | Purpose | In git? |
|---|---|---|
| `.github/workflows/ci.yml` | tests on PR / side branches; reusable (`workflow_call`) — the deploy's gate | yes |
| `.github/workflows/deploy.yml` | tests → ARM64 image → ghcr.io → scp stack files → nginx vhost → SSH deploy → origin smoke | yes |
| `docker-compose.yml` | the developer stack on :8091 | yes |
| `docker-compose.prod.yml` | the Oracle stack: `db`, `app` (php-fpm+nginx, `127.0.0.1:8091`), named volumes | yes |
| `symfony/Dockerfile` | dev image | yes |
| `symfony/Dockerfile.prod` | prod image: composer → php:8.2-fpm + nginx; app + `sql/` + `docker/initdb/02-demo.sql` + `docs/manual/` under `/app` | yes |
| `.dockerignore` | keeps the prod build context to what the image needs | yes |
| `docker/prod/{nginx.conf,php.ini,entrypoint.sh}` | one port 8091; upload/memory/opcache; php-fpm + nginx entrypoint | yes |
| `docker/nginx/salepoint.conf` | the edge vhost for the box's nginx: apex + `*.base`, `www` 301, proxy to `127.0.0.1:8091` | yes (no secrets inside) |
| `tools/prod-deploy.sh` | the on-box deploy (pull → up → migrations → cache → prune → APP_IMAGE) | yes |
| `tools/prod-bootstrap.sh` | one-time accounts / grants / schema / operator / demo | yes |
| `tools/prod-cron.txt` | the crontab for the box | yes |
| `.env.prod.example` | the template for `.env.prod` | yes |
| `/srv/salepoint/.env.prod` | the production environment (§5) | **no — server only** |
| `/etc/nginx/conf.d/salepoint.conf` | the installed copy of the vhost (written by the workflow) | **no — server only** |
| volumes | `salepoint_db_data`, `salepoint_uploads`, `salepoint_logos` | **no** |

---

## 11. Launch sequence — the on-box steps (operator)

> **State 2026-12-28 (measured on the box):** steps 1–11 are done — accounts,
> schema, console owner (`owner@salepoint.ng`, password in
> `/srv/salepoint/OPERATOR_LOGIN.txt`, mode 600), the demo business live at
> `demo.salepoint.ng`, the nginx vhost installed, the crontab in root's
> `/var/spool/cron`-crontab (the four Salepoint jobs plus the pre-existing
> backup line) and the pipeline green end to end
> (`tests → ARM64 image → ghcr.io → deploy → origin smoke`). What is **left**
> is step 12 — the Cloudflare DNS cutover — and the real plans / Paystack
> keys in the console.
>
1. **Done 2026-12-28** — the migration commits are on GitHub; the deploy files
   are in this tree.
2. **GitHub secrets** (this repo) — **done, and that is all of them**:
   `VPS_SSH_HOST=141.147.116.99`, `VPS_SSH_USER=opc`, `VPS_SSH_KEY` (the Oracle
   key). No registry secret exists: the image is pushed to **ghcr.io** with the
   workflow's own `GITHUB_TOKEN` (§9). One manual toggle once: make the
   `saas-platform` package **public** (repo → Packages → package settings, or
   `gh api --method PATCH /user/packages/container/saas-platform -f
   visibility=public`) so the box can pull it anonymously.
3. **Look at the box** — measured 2026-12-28: `:443` is Azuracast's
   (docker-proxy), `:80` is the host nginx that fronts `edus.ng`
   (`/etc/nginx/conf.d/edus.conf`), `:8091` is free, `opc` has passwordless
   sudo, `/srv/salepoint` exists and is owned by `opc`. That is why Salepoint
   brings no listener of its own (§4).
4. **`.env.prod`** — written on the box at `/srv/salepoint/.env.prod`
   (`chmod 600`) with the keys from `.env.prod.example`; the two DB passwords
   and `APP_SECRET` are random hex. Nothing else needs to be placed: there is
   no `certs/` any more.
5. **Push to `main`** (or Actions → *Run workflow*) — on this first run the
   workflow tests, builds, syncs the stack files, installs the nginx vhost,
   pulls the image, then stops with "run tools/prod-bootstrap.sh first" (the
   accounts do not exist yet).
6. **Bootstrap** — SSH in and run
   `SEED_DEMO=1 bash /srv/salepoint/tools/prod-bootstrap.sh '<user>/saas-platform:<sha>'`,
   answering the operator prompt.
7. **Re-run the workflow** — deploy + the origin smoke pass (apex health, demo
   health, console login 200, unknown host 404). The public-hostname check warns
   only, because DNS is still on the old host.
8. **Prove it before the switch** — from your laptop:
   `curl -fsS -H 'Host: salepoint.ng' http://141.147.116.99/health` (and the
   same with `demo.salepoint.ng`, `app.salepoint.ng/landlord/login`). To see it
   in a browser first, add a record for `salepoint.edus.ng` in the **edus.ng**
   Cloudflare zone (A → `141.147.116.99`, proxied): the vhost answers that host
   as the apex (§3.4), so the real edge is rehearsed before anything moves.
9. **DNS — last** (§3.2): move `salepoint.ng` to Cloudflare, add `@`, `*`,
   `app` (A → `141.147.116.99`, proxied) and `www` (CNAME → apex), SSL/TLS mode
   **Flexible** + Always Use HTTPS. Then `https://salepoint.ng/health` is real
   and the workflow's public check turns green.
10. **Cron** — `crontab -e`, paste `tools/prod-cron.txt`; run `tools/backup.sh`
    once by hand and rehearse one restore into a scratch database (`BACKUPS.md`).
11. **Console** — log in at `https://app.salepoint.ng/landlord/login`, create
    the real plans, add Paystack live keys to `.env.prod` + the console switch
    (`landlord_settings.online_payments`), decide the mail relay (§5.2).
12. **A real trial business** — sign up at `https://salepoint.ng/signup`; verify
    `/health`; walk one custom domain end to end on a test host (§8) — and note
    that its TLS needs Cloudflare for SaaS (§3.3).
13. **From then on: a push to `main` is a deploy.**

---

## 12. Decisions taken (the defaults applied in the files)

| # | Decision | Applied |
|---|---|---|
| 1 | Oracle host/SSH/architecture | reuse the Edu secrets; buildx `linux/arm64` |
| 2 | 80/443 on the shared box | **measured**: Edu's nginx owns :80, Azuracast owns :443 — Salepoint adds a vhost to that nginx and publishes the container on `127.0.0.1:8091`; the edge (TLS) is Cloudflare |
| 3 | Registry | **ghcr.io** with the workflow's own `GITHUB_TOKEN` — no secret to create or rotate, and Edu's Docker Hub token is never involved; image `ghcr.io/<owner>/saas-platform` (`:sha` + `:latest`). The package must be **public** so the box can pull it anonymously (the repo is public) |
| 4 | Trigger | push to `main`; `workflow_dispatch` (+ `image_tag` for rollback) |
| 5 | Web process | php-fpm + nginx in one container, one port 8091 |
| 6 | Mail | `mail()` needs an MTA on the box — notices are DB-only until a relay exists (§5.2) |
| 7 | Demo tenant | `SEED_DEMO=1` in the bootstrap creates `demo.<base>` through real provisioning |
| 8 | `www` | 301 → apex, in the origin nginx vhost |
| 9 | Backups | `BACKUP_DIR=/var/backups/salepoint` by default in the cron line; point at a block volume if present |

---

## 13. Guardrails — what an agent must not do here

1. **Never commit secrets.** `.env.prod`, passwords, keys, certs stay on the
   server and in GitHub settings. The repo only carries `.env.prod.example`.
2. **A push to `main` is a real deploy** (`deploy.yml` exists: tests → image →
   SSH → restart on the shared production box). Commit locally; push only on
   explicit instruction.
3. **Never edit files on the Oracle box by hand** (drift). Change in git,
   deploy, verify. The only server-only files are `.env.prod`, `certs/` and
   the volumes — the stack files are overwritten by the workflow's `scp` on
   every deploy.
4. **Never run the dev seeds in production** — `01-landlord.sql` plants
   `admin@salepoint.local / admin123`, demo tenants and plans.
5. **Never widen the runtime DB account.** No `sp\_%`, no `sp_landlord.*`
   except the table-level grants in `05-grants.sh`; provisioning has its own
   account; the app never runs as root.
6. **Never publish 8091**, never add a second public port, never route a tenant
   by path/query — host decides the surface.
7. **Never write a destructive migration** (`DROP`/`TRUNCATE` of business
   tables, hard-coded identity). `TenantSchema` refuses protected tables; do
   not work around it.
8. **Never remove the `/api/domains/allowed` gate** or issue a certificate for a
   host the app has not allowed; **an agency never gets a custom domain**.
9. **Never start a second listener on 80/443** — the box is shared with Edu.
   Always inspect what is listening before touching the edge.
10. **Never touch Edu's containers, volumes, project directory or secrets.**
11. **Don't "improve" the host map or domain precedence** — the precedence
    rules in `Registry::byHost` are the product's contract.
12. **Fail closed**: an unknown host is a 404; never a wildcard default.

---

## 14. Where the facts live

| Question | File |
|---|---|
| Overall measured state | `docs/STATUS.md` |
| Backups and restoring | `docs/online/BACKUPS.md` + `tools/backup.sh` |
| Custom domains (D1–D3, TLS, 301) | `symfony/config/docs/08-CUSTOM-DOMAINS.md` |
| Edge config (production) | `docker/nginx/salepoint.conf` (installed to `/etc/nginx/conf.d/` by the workflow) |
| Production stack files | `docker-compose.prod.yml`, `symfony/Dockerfile.prod`, `docker/prod/`, `tools/prod-*.sh`, `.env.prod.example` |
| The deploy pipeline | `.github/workflows/deploy.yml` (gate: `.github/workflows/ci.yml`) |
| Provisioning, grants, billing ladder | `docs/online/PROVISIONING.md` |
| Legacy cutover | `docs/online/CUTOVER-RUNBOOK.md` |
| Hard rules for the code | `symfony/AGENTS.md` |
| The CI that already exists | `.github/workflows/ci.yml` |
| Dev stack to copy values from | `docker-compose.yml`, `symfony/.env` |
| Registry DDL + migrations | `sql/landlord_schema.sql`, `sql/landlord_migrations/` |
| Tenant migrations + base dump | `sql/migrations/`, `docker/initdb/02-demo.sql` |

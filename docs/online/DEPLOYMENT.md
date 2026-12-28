# Deploying Salepoint — Oracle Compute, via GitHub Actions

**Written:** 2026-12-28. **Status:** blueprint — nothing in this document has been
executed yet, and `.github/workflows/deploy.yml` is deliberately **not written**
until the operator signs off on the decisions in §12.

**Read with:** `docs/STATUS.md` §6 item 3 · `docs/online/BACKUPS.md` ·
`docs/online/CUTOVER-RUNBOOK.md` · `docker/caddy/Caddyfile.example` ·
`symfony/AGENTS.md` · `symfony/config/docs/08-CUSTOM-DOMAINS.md` (custom domains).

---

## 0. In one paragraph

Salepoint ships as a **Docker Compose project on the Oracle Compute instance the
Edu deployment already uses**. GitHub is the single source of truth; a **push to
`main`** runs the tests (`.github/workflows/ci.yml`, already in the tree), builds
an **ARM64** image with buildx, pushes it to the registry, then **SSHs to the
Oracle box** and pulls/restarts the stack and runs the console commands — the
same shape as the Edu pipeline. The box is **shared**, so Salepoint gets its own
directory, compose project, database container and volume; **one reverse proxy
(Caddy) owns ports 80/443 on the host** and routes by hostname. The app itself
still answers on **one internal port, 8091** — never published — and the host
decides the surface: `salepoint.ng` is the website + signup, `app.salepoint.ng`
is the platform console, `*.salepoint.ng` is any business, and a customer's own
domain is served on-demand through the same edge.

---

## 1. Target architecture

```
        GitHub  pgcsc170531/symfony-multitenant-saas-starter  (branch: main)
          │
          │  push to main
          ├──► .github/workflows/ci.yml      tests (exists — no deploy)
          └──► .github/workflows/deploy.yml  tests → ARM64 image → registry → SSH
                                                        │
                                                        ▼
                               Docker Hub (same account as Edu)
                               <user>/salepoint-...:<sha>  +  :latest
                                                        │
                                                        ▼
   ┌─────────────────── Oracle Cloud VM — shared with Edu (ARM64) ───────────────────┐
   │                                                                                 │
   │   Caddy  :80 / :443   ── routes by Host header ──►  app:8091 (internal only)    │
   │     salepoint.ng          → website + /signup + /agency/signup                  │
   │     app.salepoint.ng      → platform console (/landlord/**, /api/landlord/**)   │
   │     *.salepoint.ng        → one business per label (<key>.salepoint.ng)         │
   │     <customer domain>     → on-demand TLS; ask https://salepoint.ng/api/domains/allowed
   │                                                                                 │
   │   docker compose project `salepoint`   (directory /srv/salepoint)               │
   │     app     php-fpm (or php -S with PHP_CLI_SERVER_WORKERS) — :8091 internal    │
   │     db      mariadb:10.11 — volume `salepoint_db_data` (sp_landlord + sp_<key>) │
   │     uploads named volumes: public/assets/upload + logo dir                      │
   │                                                                                 │
   │   host cron:  app:tenant:work · app:tenant:enforce · app:tenant:dunning ·       │
   │               app:domains:verify · tools/backup.sh                              │
   └─────────────────────────────────────────────────────────────────────────────────┘
```

Rules that do not change with the move (they are the product):

1. **One port, always subdomains.** The app listens on 8091 *inside* the docker
   network only. The only public ports are 80/443 at the edge. Never publish
   8091, never add a second public port, never route a tenant by path or query.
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
| `docker/caddy/Caddyfile.example` | **exists** | wildcard cert via `SP_CERT_FILE/KEY_FILE` + on-demand TLS ask |
| `tools/backup.sh` + `docs/online/BACKUPS.md` | **exists** | dumps `sp_landlord`, every `sp_<key>`, uploads; sha256 manifest |
| `sql/landlord_schema.sql` + `sql/landlord_migrations/*.sql` | **exists** | additive, idempotent registry DDL (17 migrations) |
| `sql/migrations/db_upgrade_*.sql` | **exists** | 54 additive tenant migrations, applied by `app:tenant:migrate` |
| `docker/initdb/**` | **exists** | dev boot: `00` schema loop, **`01` dev seed (known credentials)**, `02` base dump, `03` sanitise, `04` acme clone, `05` grants |
| Console commands `app:*` | **exists** | worker, migrate, enforce, dunning, adopt, resync, files, domains:verify, retire:check, branch:link |
| **`docker-compose.prod.yml`** | **to write** | no bind mounts, `APP_ENV=prod`, `APP_DEBUG=0`, named volumes, internal 8091, edge network |
| **`symfony/Dockerfile.prod`** (or multi-stage target) | **to write** | php-fpm + Caddy OR php -S with `PHP_CLI_SERVER_WORKERS`; image carries `src/`, `config/`, `public/`, `templates/`, `translations/`, `vendor/`, **and** `sql/`, `docker/initdb/02-demo.sql`, `docs/manual/` (the provisioner and the manual read them through `SP_PLATFORM_ROOT`) |
| **`.github/workflows/deploy.yml`** | **to write** (later, by instruction) | the Edu-shaped pipeline of §9 |
| **Production `.env`** on the VM | **to write at bootstrap** | never committed — see §5 |
| **Trusted-proxy config** | **to write** | Symfony must trust Caddy's `X-Forwarded-Proto` or every generated URL says `http://` — see §5.1 |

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
- `www.salepoint.ng` is **not** a tenant and will 404 in the app. Either leave it
  unregistered or redirect it to the apex at the edge (Caddy, one site block).

### 3.2 DNS records (at the registrar for `salepoint.ng`)

All point at the Oracle VM's public IP (`<ORACLE_IP>`):

| Name | Type | Value | Why |
|---|---|---|---|
| `@` | A | `<ORACLE_IP>` | apex website + signup |
| `*` | A | `<ORACLE_IP>` | every `<key>.salepoint.ng` and the on-demand custom-domain host resolution the verifier compares against |
| `app` | A | `<ORACLE_IP>` | platform console |
| optional `www` | A | `<ORACLE_IP>` | only if the edge redirects it to apex |
| optional | CAA | `0 issue "letsencrypt.org"` | keeps Let's Encrypt issuance allowed |

A customer's own domain does **not** need an A record in our zone: the customer
adds a **CNAME `shop.theircompany.com → <key>.salepoint.ng`** (preferred) or an
**A record to `<ORACLE_IP>`** at *their* DNS provider (§8).

### 3.3 Certificates

- **Platform wildcard** (`salepoint.ng` + `*.salepoint.ng`): HTTP-01 cannot
  issue a wildcard, so this is a **DNS-01** certificate issued once at the edge
  (Caddy with a DNS provider plugin, or certbot DNS-01 writing to files) and
  handed to Caddy as `SP_CERT_FILE` / `SP_KEY_FILE` — exactly what
  `docker/caddy/Caddyfile.example` expects. Renewal runs on a schedule; reload
  Caddy after renewal.
- **Customers' own domains**: **on-demand TLS** — Caddy asks
  `GET https://salepoint.ng/api/domains/allowed?domain=<host>` and issues only
  on `200`. The app answers 200 only for a `tenant_domains` row that is
  `verified`/`active`, is not a platform host and is not an agency. That ask is
  the whole security story — never disable it.
- `SP_TLS_PROBE=1` in production so `app:domains:verify` can look at the
  certificate and move `ssl_status` to `issued`.

---

## 4. The Oracle instance — shared with Edu

The Salepoint launch reuses **the same Oracle Compute instance that runs Edu**,
its GitHub secrets and its deploy shape. Everything below exists to make sure
the two never collide.

| Concern | Rule |
|---|---|
| Directory | Salepoint lives at `/srv/salepoint`; do not share directories with Edu's stack |
| Compose project | `name: salepoint` — separate from Edu's project, so `docker compose down` in one never touches the other |
| Database | Own `mariadb:10.11` container (`salepoint-db`) and named volume `salepoint_db_data`. **Never** share a database server or volume with Edu; never run two apps against one `sp_*` schema |
| Ports | The box has **one** listener on 80/443 — the edge reverse proxy. Before writing `deploy.yml`, check what Edu already runs (`docker ps`, `ss -ltnp | grep -E ':80|:443'`, the Edu compose file) and route Salepoint hostnames in **that** edge. If no shared edge exists, Caddy is the single edge: `salepoint.ng`, `*.salepoint.ng` and the on-demand block route to the salepoint app on an internal network (`edge`); Edu hostnames go to Edu's service. Two processes must never bind 80/443 |
| App port | `expose: 8091` inside the docker network only — never `ports:` on the host |
| Network | Salepoint's app joins an external docker network (e.g. `edge`) so the edge can reach it by service name; the database stays on Salepoint's private network only |
| CPU architecture | The instance is **Ampere ARM64** → the image is built with `docker buildx --platform linux/arm64` (same reason Edu's pipeline uses buildx) |
| Firewall | OCI security list + host firewall: open **22** (operator IPs only), **80**, **443**. Everything else closed. No 8091, no 8081, no phpMyAdmin (`phpmyadmin` is a dev service — do not deploy it) |
| Disk | Database volume plus a backup directory (block volume if available, e.g. `/mnt/backups/salepoint`), not the root disk |
| Memory | The box is shared; keep the dev-only services out of prod (no phpMyAdmin, no Playwright, no node_modules in the image) |

---

## 5. Environment — the production `.env` on the VM

`.env` is written by the operator on the server, is never committed, and is
read by the prod compose file. Values marked **new** are things that only
matter once we leave localhost.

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
| `SP_PLATFORM_ROOT` | `/platform` | read-only mount of the repo root: `sql/migrations/`, `docker/initdb/02-demo.sql`, `docs/manual/` — the provisioner and the in-app manual read them from here |
| `SP_LOGO_DIR` | (uploads volume) | where business logos are written; the edge serves that directory |
| `SP_PAYSTACK_SECRET_KEY` / `SP_PAYSTACK_PUBLIC_KEY` | `sk_live_…` / `pk_live_…` | **new** — card payments stay off until the console switch `landlord_settings.online_payments` is on |
| `SP_BRANCH_SOURCE` | unset (`auto`) | branch links use the API as soon as a group link exists |
| `MYSQL_ROOT_PASSWORD` | `<strong secret>` | database container only; never reused by the app |
| `SP_ACME_EMAIL`, `SP_CERT_FILE`, `SP_KEY_FILE` | email + paths | Caddy / certificate issuance (wildcard via DNS-01) |
| `PHP_CLI_SERVER_WORKERS` | `4`+ | **only if** the prod image keeps `php -S` — the branch report calls another tenant host over HTTP and deadlocks with one worker. Preferred: php-fpm |

### 5.1 Trusted proxies — required with an edge in front

Today there is no `framework.trusted_proxies` in `symfony/config/packages/framework.yaml`.
Behind Caddy, Symfony sees plain HTTP on 8091 and will generate `http://` URLs
(`page_url`, `demo_url`, the 301 target to a custom domain, cookie/secure
decisions). **Before the first deploy**, add the proxy configuration so
`X-Forwarded-Proto` (and `X-Forwarded-For` for rate-limit keys) is trusted from
the edge only. This is a small config change, committed like any other — not a
server-side edit.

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
starter/standard/pro plans — that file is for laptops. A production volume must
be built like this:

1. **Create the Salepoint database container** with a fresh volume; do **not**
   mount the dev `docker/initdb` directory.
2. **Registry DDL**: apply `sql/landlord_schema.sql`, then every
   `sql/landlord_migrations/landlord_*.sql` in filename order — the same loop
   `docker/initdb/00-landlord-schema.sh` does. They are additive and idempotent
   (`ADD COLUMN IF NOT EXISTS`), so a fresh volume and an upgraded one end alike.
3. **Grants** (adapted from `docker/initdb/05-grants.sh` — do not run the dev
   script blindly):
   - runtime user: **table-level** grants on `sp_landlord` (`landlord_audit` is
     INSERT+SELECT only; `app_errors`/`rate_hits` also DELETE), and ALL on each
     tenant database as it is created;
   - **never** grant `sp\_%` or `sp_landlord.*` to the runtime user — in MySQL
     grants `sp_landlord` matches the `sp\_%` pattern;
   - provisioning user: `CREATE` + `GRANT OPTION` on `sp\_%` only (no
     `sp_landlord`), used solely by console commands/workers.
4. **Console operator**: create the real owner (bcrypt hash produced by the app's
   own PHP, like `tools/seed-console-operator.sh` shows; roles are
   `owner|operator|billing|support` from `landlord_003`). Verify no seeded dev
   operator exists in prod.
5. **Plans**: create the real plans (prices are an owner decision — never
   invented by an agent).
6. **Demo tenant** (§3.1): provision a `demo` business — the homepage links
   `demo.salepoint.ng`, and `/health` on apex reads its database.
7. **Uploads volumes**: persist `public/assets/upload/` (products, expenses,
   shop payments, purchase orders) and the logo directory. They are included by
   `tools/backup.sh`.
8. **Cron on the host** (§7), and the nightly backup (`docs/online/BACKUPS.md`,
   with `COMPOSE_FILE=docker-compose.prod.yml`).

---

## 7. Cron on the VM

Run from the prod compose project (`docker compose -f docker-compose.prod.yml
exec -T app php bin/console …`), logging and mailing on failure like the backup
cron in `BACKUPS.md`:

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
4. **Certificate** — Caddy's on-demand TLS calls
   `GET /api/domains/allowed?domain=<host>`; the app answers `200` only for a
   `verified|active` business domain (never a platform host, never an agency) →
   Let's Encrypt issues on first handshake and renews automatically.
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

## 9. GitHub Actions — how a push becomes a deployment (the Edu pattern)

Today: `.github/workflows/ci.yml` runs on every push/PR — builds the dev
compose stack and runs syntax, twig, container lint, `app:i18n:check --strict`,
PHPUnit (178 tests), help-page check, then tears the stack down. **Nothing
deploys.**

The planned `deploy.yml` mirrors the Edu pipeline (tests → ARM64 buildx → Docker
Hub → SSH to Oracle → restart). Shape, not final YAML:

- **Trigger** — `push: branches: [main]` (plus `workflow_dispatch` for the first
  run and for a deliberate redeploy).
- **Concurrency** — one deployment at a time (`group: deploy-salepoint`,
  `cancel-in-progress: false`): never cancel a deploy mid-flight; queue the next.
- **Job `test`** — the same checks as `ci.yml` (or `workflow_run` gating on the
  CI workflow). A red commit never reaches the box.
- **Job `build-push`** — `docker buildx build --platform linux/arm64` using
  `symfony/Dockerfile.prod`, push to Docker Hub (same account/credentials as
  Edu: `DOCKERHUB_USERNAME` / `DOCKERHUB_TOKEN`), tagged `:<github.sha>` and
  `:latest`. Tags by sha are what makes rollback possible.
- **Job `deploy`** — SSH to the **existing** Oracle instance (same host secrets
  Edu uses: host, user, key). On the box:
  1. `cd /srv/salepoint`
  2. `docker compose -f docker-compose.prod.yml pull`
  3. `docker compose -f docker-compose.prod.yml up -d --remove-orphans`
  4. `docker compose -f docker-compose.prod.yml exec -T app php bin/console cache:clear`
  5. **Tenant fleet migrations**: `php bin/console app:tenant:migrate` (additive,
     one line per tenant, refuses DROP/TRUNCATE of protected tables)
  6. **New registry migrations**: loop `sql/landlord_migrations/landlord_*.sql`
     (idempotent `ADD COLUMN IF NOT EXISTS`) — or a tiny `schema_migrations`-style
     applied-list so each runs once
  7. **Smoke checks** (fail the job on any miss):
     - `curl -fsS https://salepoint.ng/health` → `ok:true` and `db_ok:true`
     - `curl -fsS https://demo.salepoint.ng/health` → `ok:true`, `db_ok:true`
     - `curl -s -o /dev/null -w '%{http_code}' https://app.salepoint.ng/landlord/login` → `200`
     - `curl -s -o /dev/null -w '%{http_code}' https://nope.salepoint.ng/health` → `404`
  8. On failure: print compose logs, stop. **No automatic rollback** — the
     operator re-runs with the previous sha tag.
- **Rollback** — redeploy the previous `:<sha>` image (compose `pull` by tag).
  Safe because every migration (tenant and registry) is additive: the older
  image still runs against the newer schema.
- **Secrets** live only in GitHub repo/environment settings. The repository
  never contains a password, token or key.

**Differences from Edu to be explicit about** (so an agent copying the Edu
workflow does not invent commands): Salepoint has no `app:landlord:update-schema`
or `app:tenant:update-schema` — those are Edu's. Salepoint's equivalents are
`app:tenant:migrate` (fleet tenant migrations) plus the `sql/landlord_migrations`
loop. Everything else — buildx arm64, registry, SSH, compose pull/up, cache
clear — is the same.

---

## 10. Where the config lives (once written)

| File | Purpose | In git? |
|---|---|---|
| `.github/workflows/ci.yml` | tests on push/PR (exists) | yes |
| `.github/workflows/deploy.yml` | tests → ARM64 image → registry → SSH deploy (**to write**) | yes |
| `docker-compose.yml` | the developer stack on :8091 (exists — untouched) | yes |
| `docker-compose.prod.yml` | the Oracle stack: no bind mounts, `APP_ENV=prod`, volumes, `expose: 8091`, `edge` network (**to write**) | yes |
| `symfony/Dockerfile` | dev image (exists) | yes |
| `symfony/Dockerfile.prod` (or build target) | the prod image with the app + `sql/` + `docker/initdb/02-demo.sql` + `docs/manual/` (**to write**) | yes |
| `docker/caddy/Caddyfile` | the real edge config, derived from `Caddyfile.example` — `salepoint.ng`, `*.salepoint.ng`, `app.*`, on-demand block, `www` redirect (**to write at bootstrap**) | yes (no secrets inside) |
| `/srv/salepoint/.env` | the production environment (§5) | **no — server only** |
| `/var/lib/...` volumes | `salepoint_db_data`, uploads | **no** |

---

## 11. Launch sequence (the order we will do it in)

1. **Done 2026-12-28** — the 143 commits are pushed to GitHub (`origin/main` =
   `8aff0c73`); CI is green on the repo. The boilerplate `deploy.yml` that lived
   on the old starter repo was removed by the same push.
2. **Confirm the Oracle facts** (§12) by looking at the box — what Edu runs,
   which proxy owns 80/443, the VM architecture, the IP.
3. **Write the prod files** — `docker-compose.prod.yml`, `Dockerfile.prod`,
   `deploy.yml`, trusted-proxy config — in one reviewed commit.
4. **Bootstrap the box** — `/srv/salepoint`, `.env`, DB init (§6), edge routing
   alongside Edu, DNS records (§3.2), wildcard certificate.
5. **First deploy** — `workflow_dispatch`; smoke checks pass.
6. **Console** — operator login, plans priced, Paystack live keys + switch on,
   mail relay decided.
7. **A real trial business** — sign up on `https://salepoint.ng/signup`, verify
   `/health`, then walk one custom domain end to end on a test host.
8. **Cron and the first backup** — plus one restore rehearsal into a scratch
   database (`BACKUPS.md` §Restoring).
9. **From then on: a push to `main` is a deploy** — same as Edu.

---

## 12. Decisions to confirm before `deploy.yml` is written

| # | Question | Default if unspoken |
|---|---|---|
| 1 | Oracle VM public IP, SSH user, key, architecture (expect ARM64) | reuse the Edu host secrets |
| 2 | What owns 80/443 on the box today (Edu's proxy? Caddy? nginx?)? | one shared edge; never start a second listener |
| 3 | Registry: same Docker Hub account as Edu? | yes — same credentials |
| 4 | Deploy trigger: push to `main` automatically, or `workflow_dispatch` only until launch day? | auto on `main`, manual for the first run |
| 5 | Prod web process: php-fpm + Caddy, or `php -S` with workers behind Caddy? | php-fpm (the Dockerfile comment already plans it) |
| 6 | Mail relay for billing notices (msmtp/postfix) — or DB-only notices for now? | decide at launch |
| 7 | Is the `demo` tenant seeded on `demo.salepoint.ng`? | yes — homepage links it and apex `/health` reads it |
| 8 | `www.salepoint.ng` → edge 301 to apex, or left unregistered (404)? | edge 301 |
| 9 | Backup target (root-disk path vs block volume) | block volume if present |

---

## 13. Guardrails — what an agent must not do here

1. **Never commit secrets.** `.env`, passwords, keys, certs stay on the server
   and in GitHub settings. The repo only carries templates with obvious
   placeholders.
2. **A push to `main` is a real deploy** once `deploy.yml` exists (tests →
   image → SSH → restart on the shared production box). Commit locally; push
   only on explicit instruction.
3. **Never edit files on the Oracle box by hand** (drift). Change in git,
   deploy, verify. The only server-only files are `.env` and the volumes.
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
8. **Never disable the on-demand TLS ask** or issue a certificate for a host the
   app has not allowed; **an agency never gets a custom domain**.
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
| Edge config source | `docker/caddy/Caddyfile.example` |
| Provisioning, grants, billing ladder | `docs/online/PROVISIONING.md` |
| Legacy cutover | `docs/online/CUTOVER-RUNBOOK.md` |
| Hard rules for the code | `symfony/AGENTS.md` |
| The CI that already exists | `.github/workflows/ci.yml` |
| Dev stack to copy values from | `docker-compose.yml`, `symfony/.env` |
| Registry DDL + migrations | `sql/landlord_schema.sql`, `sql/landlord_migrations/` |
| Tenant migrations + base dump | `sql/migrations/`, `docker/initdb/02-demo.sql` |

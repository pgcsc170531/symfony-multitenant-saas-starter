# Salepoint — start here

The application lives in **`symfony/`**. Read, in this order:

1. **`symfony/AGENTS.md`** — the working rules for this repository.
2. **`docs/STATUS.md`** — measured state of everything, and what is still open.
3. **`symfony/config/docs/`** — the design record (`00-PLAN.md` … `10-DELIVERY-AGENCIES.md`).

## Layout

| Path | What it is |
|---|---|
| `symfony/` | the application (Symfony 7.4 / PHP 8.2) |
| `docs/manual/{en,fr,ar}/` | the in-app manual — runtime content, ships with the app |
| `docs/STATUS.md`, `docs/online/` | status and operational runbooks |
| `sql/migrations/`, `sql/landlord_schema.sql` | tenant migrations and the registry DDL |
| `docker/initdb/`, `docker/nginx/` | first-boot SQL, the host nginx vhost |
| `tools/` | dev tools: `check_help.php`, `export_manual.php`, `purge-test-tenants.sh`, … |

## One port, always subdomains

| Host | Surface |
|---|---|
| `localhost:8091` | the Salepoint website (apex) + signup |
| `<shop>.localhost:8091` | a business |
| `app.localhost:8091` | the platform console |

## What is gone

The **CodeIgniter 3** application (`application/`, `system/`, its vendor and assets,
its `:8090` stack) was **deleted** in F8.2. `git tag ci3-last-tree` is the last commit
with it, and `symfony/config/docs/AGENTS-ci3-legacy.md` keeps the rules that governed
it. Do not reintroduce a second app beside `symfony/`.

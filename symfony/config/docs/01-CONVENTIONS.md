---
title: Symfony migration — the contract every screen must meet
status: binding from P0 onwards
---

## 0. The look is frozen — only the technology changes

The software has been in daily use for ten years. A cashier must not notice that a screen moved to
Symfony. Every ported view therefore reproduces the CodeIgniter screen **as it looks and behaves**:

- Same controls, in the same order, with the same labels, the same colours (`bg-accent`, the red / rose /
  green action row on the till), the same 1:2 or 3-column split, the same empty-state sentences.
- Same interaction: a modal where CI3 opened a modal, an inline dropdown where CI3 had one, the same
  buttons doing the same thing. **Never "improve" a flow while porting it.**
- The technology behind it differs, and only that: Twig + compiled Tailwind for the markup, Alpine for
  interaction, JSON endpoints for every write (`{ok, message, data, meta, errors, redirect}`).
- Copy the legacy template's classes rather than re-deriving them. When the legacy class list depends on a
  permission or a price model, port the condition too (`allow_hold` → three buttons, otherwise two).
- If something cannot be ported yet (today's-sales modal, print windows, collection sets, the offline
  engine), **leave it out** and record it — do not substitute a different control that looks similar.

# 1. The stack

| Layer | Choice | Why |
|---|---|---|
| PHP | 8.2+ (`php:8.2-fpm`) | Symfony 7.4 baseline; 7.4 CI runtime is EOL |
| Framework | Symfony 7.4 (framework-bundle, runtime, dotenv, yaml) | What the team already ships |
| Data | **DBAL first**; Doctrine ORM only for new tables | Legacy schemas have drifted (see `03` §4) |
| HTTP contract | **JSON only** for every endpoint | Owner's instruction; one shape everywhere |
| Templates | Twig — **shell only** (layout, nav, i18n payload, theme tokens) | One place owns UI logic |
| UI | **Alpine.js** + **Tailwind**, no jQuery, no server-rendered tables | Same as today's migrated screens |
| Queue | Symfony Messenger (doctrine transport) + `messenger:consume` | The engine (§7) |
| Tests | PHPUnit for domain/golden, Playwright for screens | Gates in `00-PLAN.md` §7 |

# 2. The JSON envelope (one shape, no exceptions)

Every endpoint — success, validation failure, permission failure, server error — answers JSON:

```json
{
  "ok": true,
  "message": "Saved",
  "data": {},
  "meta": { "page": 1, "per_page": 50, "total": 312 },
  "errors": { "mobile": "Enter a valid phone number" },
  "redirect": null
}
```

Rules:

1. `ok` is always boolean. `message` is always a human sentence the cashier can act on (never "Error",
   never "Network error" — see `01` §5).
2. `errors` is a flat map `field → message`, used for form validation; `message` still says what
   happened overall.
3. `meta` only for collections.
4. `redirect` is a URL when the caller should navigate, `null` otherwise. Alpine decides — the server
   never redirects an AJAX request.
5. **HTTP status is honest**: 200 ok, 201 created, 400 validation, 401 unauthenticated, 403 forbidden, 404
   missing, 409 conflict, 422 business-rule refusal, 500 unknown. The body shape never changes.
6. `Content-Type: application/json; charset=utf-8`. No HTML ever reaches a `fetch()`.
7. Errors from code that throws become `{ok:false, message}` via one listener — a stack trace never reaches
   the browser, but it always reaches the log with a correlation id returned in `meta.trace`.

Contract test: `tests/Http/EnvelopeTest.php` asserts all seven rules for every route in
`App\Http\JsonResponder`.

# 3. GET is JSON too

**Amended 2026-12-08 after reading the Edus source.** The first paint is ONE request, and the rows
are in it.

| Request | Answers |
|---|---|
| `GET /customers/view` | the page: `<html>`, nav, `<meta csrf-token>`, `window.APP` (tenant, locale, permissions, theme, i18n slice) **and the first page of rows, rendered by Twig** |
| `GET /api/customers?page=2&q=ada` | `{ok, data:{customers:[…]}, meta:{page,total}}` — for filter, search and paging only |

Why not "shell, then fetch the rows":

1. **One round trip instead of two.** On a phone at a counter the second request is a whole
   additional RTT before the first row is visible — the exact thing the owner asked to remove.
2. **No layout shift and no spinner flash.** The table is the right height on first paint.
3. **It works with JavaScript off, or while it is still loading.** A shop that loses signal mid-sale
   still sees its customers.
4. **The rows are the same markup in both paths.** The Twig include used for the first paint is the
   one the JSON path re-renders, so a row can never look different after a filter.

This is exactly what `symfony-docker-starter` (Edus) does: `tenant/finance/ledger.html.twig` renders
`{% include '_statement_rows.html.twig' %}` inside the `<tbody>`, then intercepts the filter form to
swap **only the `<tbody>`** from JSON. Edus also keeps a plain `<form method="get">` under it, so the
screen still works with no script at all.

Rules that follow:

- A screen with data renders its **first page server-side**; the JSON endpoint serves page 2+ and
  every filter afterwards.
- A screen with **no** data (login, POS idle, a form) stays a single request with no `/api` call until
  the user acts.
- Page routes keep their CI3 paths (`/customers/view`). Data routes live under `/api/` with the same
  noun, and are the only ones the Alpine code calls.
- **Never build a table by fetching everything and paginating in the browser.** A term's worth of
  sales must not be shipped to a phone so it can show 25 rows.

# 4. Alpine rules

- One component per screen, declared in `assets/js/pages/<screen>.js` as
  `Alpine.data('customersPage', ...)`; the template only wires it (`x-data="customersPage()"`).
- All state lives in the component. No `<script>` inside a Twig body with inline logic.
- Fetch through the shared client (`assets/js/api.js`) → adds CSRF, parses the envelope, throws an
  `ApiError` carrying `message`/`errors`, so every screen reports failures the same way.
- No `innerHTML` with server strings. Lists are `<template x-for>`. This is the XSS boundary.
- Moved screens keep the responsive rules: no horizontal page scroll at 390 px, wide tables scroll inside
  their own `overflow-x-auto` card, modals full-width, nav reachable from a header button.

# 5. Failure messages (the standard set, reused from today's `kyahi.js`)

Nothing generic. Each failure names what happened, whether the work was saved, and what to do:

| Situation | Message (translated) |
|---|---|
| Server unreachable | "The server could not be reached, so nothing was saved. Check your internet connection and try again." |
| Timeout | "The server took too long to answer…" |
| 401 / 403 CSRF | "Your session has expired. Sign in again…" |
| 403 permission | "Your account is not allowed to do this…" |
| 404 | "The record you were working on no longer exists…" |
| 409 | "Someone else changed this record…" |
| 422 | the server's own sentence (business refusal) |
| 5xx | "The server could not complete the action, so nothing was saved…" |

They live in one translation key group (`err_*`), so English, French and Arabic stay in step.

# 6. Tenancy in application code

- A controller **never** names a database, a connection or a tenant key. It asks `TenantContext`.
- Every query runs against the request's tenant connection; there is no "cross-tenant read" API, by
  design. The only component allowed to open another tenant's database is the **worker** (P8), through
  `TenantSchema`-equivalent privileges.
- Any new table is added to the tenant migration set (`sql/migrations/db_upgrade_*.sql`, continuing the
  numbering) — the same additive rules as today, applied by the same runner until the Symfony migration
  runner replaces it in P4.

# 7. Money, stock and ledger — the invariant services

These three rules exist in CI3 today as scattered arithmetic. In Symfony they become **services with
tests**, and every screen calls the service instead of recomputing:

| Service | Owns | Invariant test |
|---|---|---|
| `Money` | rounding (2dp, half-up), currency symbol, formatting | property test: round-trip of every price in the demo DB |
| `CustomerBalance` | `SUM(unpaid orders) + SUM(ledger debits) − SUM(ledger credits)` | equals the SQL used by CI3 on the same rows |
| `Stock` | qty changes, `daily_inventory`, movement rows | after a sale/receive/return/reassign, stock equals opening + in − out |

Screens may format money; they may not decide what it is.

# 8. Permissions and audit

- Permission keys are **unchanged** (`customers.edit`, `pos.discount`, …) so the same roles keep working.
- A Symfony voter answers `isGranted('perm', 'customers.edit')`; the shell exposes the same
  `window.APP.perms` map the Alpine code already uses.
- Every write records `created_user_id`/`updated_user_id` from the session, exactly as today.
- Audit trail: existing `sale_edits` stays; new sensitive actions (recipient change, link approve) write
  an audit row with before/after JSON and a required reason where the rule says so.

# 9. i18n

- Keys are preserved verbatim from `application/language/*/message_lang.php`; an import command converts
  them to `translations/messages.{en,fr,ar}.yaml` **once**, and the keys never change afterwards.
- The shell injects the dictionary Alpine needs as `window.APP.t` (only the keys that screen uses).
- Arabic renders `<html dir="rtl">` and every new template uses logical properties (`ps/pe/start/end`).
- `bin/console app:i18n:check` fails when a key exists in English and not in French/Arabic.

# 10. Printing

- Print views (`print_invoice`, `print_invoice_a4`, `print_hold`, `print_deposit`, returns, labels) are
  Twig templates that reproduce the current markup and CSS **exactly** — same 90 mm / A4 `@page` rules,
  same forced-bold slip, same footer.
- They are opened in a new window by the same Alpine code; the URL does not change.
- Gate: normalised HTML snapshot + PDF hash per document on a fixture tenant.

# 11. Naming map (so two codebases stay readable)

| CI3 | Symfony |
|---|---|
| `application/controllers/Customers.php` | `src/Controller/CustomersController.php` |
| `application/models/Customers_model.php` | `src/Repository/CustomersRepository.php` (DBAL) |
| `application/views/customers.php` | `templates/customers/view.html.twig` (shell) + `assets/js/pages/customers.js` |
| `application/language/english/message_lang.php` | `translations/messages.en.yaml` |
| `application/helpers/api_helper.php` (`api_response`) | `App\Http\JsonResponder` |
| `application/libraries/Tenancy/TenantContext` | `App\Tenancy\TenantContext` (+ `TenantConnection`) |
| `Constant_model::customer_balance()` | `App\Domain\Ledger\CustomerBalance` |

# 12. Definition of done for one migrated controller

- [ ] Every CI3 route of that controller exists, same path, JSON envelope on every response.
- [ ] Every screen: shell + `/api` endpoint + Alpine component; identical fields, buttons and wording.
- [ ] Golden figures match CI3 on the fixture tenant.
- [ ] Permission keys unchanged; unauthorised writes still refused server-side.
- [ ] Strings via the translator; `app:i18n:check` clean.
- [ ] 390 px and 360 px: no horizontal scroll.
- [ ] The CI3 route for that controller is switched off in `config/parity.yml`.
- [ ] A manual page exists in **English** (`docs/manual/en/screens/<slug>.md`) — English is
      the source and the only pack that is checked. A page that has no `fr`/`ar` copy is
      shown to those readers in English with a visible note (`App\Help\Manual` falls back
      per page), so a pack can be filled one page at a time; today `fr`/`ar` hold only
      `login.md`, and `tools/check_help.php` §5 prints how many pages still fall back.

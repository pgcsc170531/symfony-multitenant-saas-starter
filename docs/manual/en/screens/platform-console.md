---
title: Platform console
route: landlord/login, landlord/dashboard, landlord/tenants, landlord/domains, landlord/plans, landlord/invoices, landlord/claims, landlord/tickets, landlord/ticket, landlord/health, landlord/audit
roles: 99
summary: Salepoint's own console — operator sign-in, the overview, the businesses, the plan catalogue, the invoices and the audit trail. Not part of any business's back office.
---

# Platform console

The platform console is **Salepoint's own tool**, not part of a business's back
office. It answers on the platform host only (`app.salepoint.ng`), signs in
against its own operator table, and never opens a business database.

It is written for Salepoint's operators, so it is English only and it is hidden
from the in-app manual of every business.

## Signing in

Open `/landlord/login` on the console host.

- **Email and password** of an *operator* account (`landlord_users`). A
  business's own login does not work here, and an operator login does not open
  a business.
- The console keeps its own session cookie (`sp_sess_landlord`) for 12 hours.
  Signing in at a shop — or signing out of one — leaves it untouched.
- Every attempt is written to the audit trail: `auth.signed_in` for a success,
  `auth.failed` for a refusal (with the email, never the password), and
  `auth.signed_out` when the operator leaves.
- An operator account that is disabled (`status` not 1) is refused on the next
  request, even if its cookie is still valid.

A business host answers `404` for every console path, and the console host
answers `404` for every business path — including `/dashboard`.

## Getting around

The console has a sidebar on the left: the brand at the top, a **filter field**
under it, the screens, and the operator's name with **Sign out** at the bottom.

- **Type in the filter** and the list narrows as you go — by the section's name.
  A word that matches nothing says *No matching records found*.
- **Overview**, **Businesses**, **Provisioning**, **Plans**, **Invoices**,
  **Payment claims**, **Support**, **Health** and **Audit trail** are live links.
  Every section in the rail now opens a screen.
- On a phone the sidebar is off-canvas: the menu button in the top bar brings it
  out, and tapping the dark area behind it closes it.

## Provisioning

`/landlord/jobs` is what the platform does on its own, and what is stuck:

- **Provisioning queue** — two counters at the top (**Waiting** / **Finished**),
  then only the jobs that need a person: the business, its database, the status
  (`queued`, `processing`, `completed`, `failed`), the attempts, when it is next
  due and the **last error** in full. A queued or failed job carries **Retry**;
  **Run the worker now** drains up to five jobs immediately instead of waiting
  for cron. When nothing is waiting the card says so in one green line, and the
  finished jobs sit folded behind **Finished (n)** — open it to read them.
- **Billing ladder** — **Check what would change** reports, **Apply the ladder**
  acts. Each line names the rung: `grace` (warned, still trading), `suspend`
  (grace over, read-only), `resume` (a suspended business whose period is paid
  again) or `recovered` (a `past_due` agreement that now covers today). Nothing
  is written until you apply, and a suspended business is never suspended twice.
  The four positions are explained by a colour-coded legend under the buttons:
  `Paid` (the period covers today), `Grace` (warned, still trading), `Overdue`
  (read-only on the next run) and `No plan yet` (nothing to enforce).
- **Where every business stands today** — one row per trading business in three
  columns: the business (with its status, when it is not active), its position
  on the ladder (`Paid` with the days left, `Grace` with the date the grace
  closes, `Overdue`, or `No plan yet`) and what the next real run would do — the
  rung, or a dash when the run would change nothing. On a phone each business is
  one line instead of a table. The ladder is otherwise invisible: without this
  list an operator sees a suspension and never the week of grace that preceded
  it.
- **Let the server do it** — folded by default: the two cron lines, with the
  provisioning account named underneath.

The operator who runs it is recorded: a ladder action is an audit row
(`billing.suspend`, `billing.grace`, `billing.resume`).

## Who may do what

An operator account has a **role**, and the role decides which screens and
buttons are theirs. The rail only lists what the role may open, and a direct URL
to anything else answers **403** — the screen itself says *Not available to your
account*, and the attempt is written to the audit trail as `auth.forbidden`.

| Role | May |
|------|-----|
| `owner` | everything — the vendor's own account |
| `billing` | view businesses, and act on money |
| `support` | read only: businesses, invoices, audit trail |
| `operator` | the old default; read only, like support |

A role with no permissions configured is treated as having none: the console
refuses rather than guessing.

## Businesses

`/landlord/tenants` holds two jobs on two tabs, because they used to fight for the
same screen:

- **Businesses** (opens first) — the register itself, with its count in the tab
  label. Managing the businesses already on the platform is the everyday job;
  new ones arrive through the website's signup;
- **Register** — the form for adding one by hand. It gets the whole width, with
  nothing below it.

The tab is remembered in the URL (`?tab=register`), and submitting a filter
always lands on the list — so a refresh, a bookmark or a search never drops you
back on the form.

The register is every business on the platform: its address (`tenant_key`),
plan, period end, how many invoices are still `issued`, and its status. The
search box matches the **name**, the **address**, the **database** and any
**domain** of the business; the status list narrows it to one state. Both live
in the URL, so a filtered register can be bookmarked.

On a phone the register is **one card per business** — name, address, status,
plan, period and unpaid on the card, and the whole card opens the business.
The table is for wide screens: on a phone it would be a sideways scroll bar
hiding four of its six columns.

**Register a business.** The form at the bottom of the page takes the name, the
address (2–30 characters: lower-case letters, digits or dashes — it becomes the
database name `sp_…`), a plan, the contact details and **Start on the 14-day
trial** (ticked by default). Saving creates the row as `requested` and **queues
the provisioning job**: the business has no database until the worker runs, and
the console says so instead of pretending otherwise.

Untick the trial and the shop is provisioned as **`pending_activation`**: it
exists, its owner can sign in and read every screen and the Subscription desk,
but nothing can be saved until the first period is paid. That is the state for
a customer who agreed a plan and has not paid yet — the shop is ready for them,
and it starts selling the day the money arrives (the billing ladder switches it
on, `billing.activate`).

**Provision now** — an open business whose status is `requested` or `failed`
shows that button under its name. It runs the same provisioner the cron worker
runs, step by step: create the database, load the base schema, apply the
migrations, seed the business's identity (settings, one outlet, one
administrator), verify what a shop needs is really there, grant the runtime
account, attach its hostname, and switch it on: `active` with a 14-day trial, or
`pending_activation` when the trial was withheld. The
owner's password is generated for you and **shown once** on the page: a console
registered business has no password of its own until somebody signs in and
changes it.

The same work runs from the command line (`app:tenant:work --limit=5`, one job
per call is enough for a cron entry every minute; `app:tenant:migrate` applies
pending `db_upgrade_*.sql` to one business or every business). A business that
is already live is refused rather than wiped, so a cron left running can never
reset a working shop's owner or outlet.

**One business** — `/landlord/tenant/{id}` — is the whole lifecycle on one page:

| Panel | What it shows |
|-------|---------------|
| **Group** | Whether this business is a head office, a branch, or in no group — and the one action that applies: attach it to a head office, or detach it |
| **Health** | A read-only probe of that business's own database: products, customers, orders and the last sale, with one sentence saying whether it answered. A database that has not been created yet is reported as a fact, never as an error page |
| **Contact details** | Name, contact name, phone, email and notes. The address and the database name never change: both are the business's identity |
| **Domains** | The hostnames the business answers on, and the form that attaches another one |
| **Agreements** | Every subscription the business has been sold, with the price written on it at the time — editing a plan never re-prices an existing agreement |
| **Provisioning** | The queue row (status, attempts, last error) and every step the worker logged |
| **What changed lately** | The last 15 audit rows for this business |
| **Close business** | Closing stops the business signing in. Its data and its invoices are kept |

The buttons in the header are the lifecycle:

- **Suspend** — the business can still sign in and read, but writes are refused.
  A closed business cannot be suspended.
- **Resume** — only a suspended or failed business can be resumed.
- **Close business** — asks you to type the business **address** to confirm, and
  the button stays disabled until it matches. Closing is not a delete.

## Groups of companies

A **group** is one head office (HQ) and the branches under it. A branch is its
own business — its own database, catalogue, users and stock — not an outlet of
the HQ. What makes it a branch is one fact on its registry row: who its parent
is.

The **Group** panel on the business page says which of the three a business is:

| Badge | Means |
|-------|-------|
| **Head office** | One or more businesses are attached to it. It lists them — name, plan, period end, status — and each one opens its own page |
| **Branch** | Attached to a head office, which is named and linked. **Detach from the group** puts it back on its own |
| **Not in a group** | A plain business. Pick a head office from the list and press **Attach to this group** |

**To build a group**, open the business that will be the branch and attach it to
the head office; you do not start from the HQ. Attaching writes the group link
with a fresh API token, so the HQ's **Branches** screen can read the branch
straight away (see [Branches](help/branches)).

Two refusals say what the rule is rather than what to try next:

- a group is **one level deep** — a business that has branches of its own is a
  head office and can never become a branch;
- a branch has **one** head office — detach it before attaching it elsewhere;
- a closed business takes no part in a group.

When a branch is attached, the head office is billed for it from the next
period and the branch's own invoice stops; detaching reverses that from the
next period, and the period already paid runs to its end. Every attach and
detach is an audit row (`tenant.attached`, `tenant.detached`).

**One invoice for the group.** When the next period is near, the console
proposes **one** invoice on the head office — a line per branch, priced from that
branch's own agreement, plus one for the head office itself. Issuing it is the
same **Issue** button. Paying it settles every branch on it: each branch's period
is extended by its own line, and the head office's own period by its own. The
invoice list marks such an invoice **N head office** so a group bill is never
mistaken for a single shop's.

**When the group does not pay**, the head office goes read-only when the grace
window is over and **its branches go with it** — one decision, one bill, one
consequence. A branch suspended by hand stays suspended for its own reason, and
paying the group invoice never lifts that one.

## Domains

`/landlord/domains` is where a business's **own** hostname is attached when the
owner never logs in to do it themselves — the migrated customers, whose list
arrives in a spreadsheet or a support ticket.

- **Paste the list**, one line per domain: the hostname and the business's key
  (its address), in either order — `shopx.com  shopx` or `shopx  shopx.com`,
  separated by a space, a comma or a tab. A pasted link (`https://shopx.com/`)
  is understood. Lines starting with `#` are ignored.
- Press **Attach these domains** and read **one verdict per line**: *attached*,
  *already attached*, *no such business*, *a Salepoint address*, *belongs to
  another business*, *agencies have no domain*, *no business given*, *not a
  domain*, or *line unreadable*. A line with three columns is refused rather
  than guessed — the third word is never taken as the business.
- Nothing else in the form can go wrong quietly: **the same rules apply as on
  the owner's own screen** (a platform address can never be claimed, one domain
  belongs to one business, an agency never gets a domain).

A domain attached here is `pending`, like one the owner adds: **attaching it is
the operator writing down what was agreed, not a claim that it already works.**
The verifier checks the DNS every few minutes, the certificate follows once the
name answers, and until then the business keeps working on its Salepoint
address. The table below the form lists every attached domain with its state and
what the verifier last saw, in plain words (*No DNS record found for this domain
yet*, *The domain points to …, not to us yet*).

On a business's page, each domain of its own has three buttons:

| Button | What it does |
|--------|--------------|
| **Make main address** | That host becomes the one used in links, emails and print footers. The Salepoint address then redirects there — only once the certificate is issued |
| **Request certificate** | Asks for the certificate again after a failure. The next verifier run looks for it; the console cannot issue one itself |
| *(none)* | The platform address (`<key>.<base>`) shows no certificate chip: the platform's wildcard covers it |

Every attach, star and request is written to the audit trail
(`domain.bulk_attached`, `tenant.domain_primary`, `tenant.domain_ssl_retry`).

## Plans

`/landlord/plans` is the catalogue a **new** subscription sells at: code, name,
monthly and yearly price, the user / outlet / product limits, the features, and
how many businesses sit on each plan. **New plan** and **Edit** open the same
panel. A plan is retired (`Active` off), never deleted — the businesses on it
keep the price they were sold.

## Invoices

`/landlord/invoices` lists every platform invoice: number, business, issue and
due dates, total, what has been paid and the status. Two cards on top carry the
same figures the overview shows — what is still owed, and what was collected
this month. Search matches the invoice number or the business; the status list
narrows it to `issued`, `paid` or `void`.

An **issued** invoice offers its three moves:

- **Mark paid** — records the bank transfer. The **reference is mandatory**: a
  payment without one cannot be reconciled against a statement. Recording it
  starts (or extends) the paid term, and a business waiting for activation goes
  live. The same invoice can never be settled twice — a second attempt is
  refused, not silently doubled.
- **Void** — cancels an unpaid invoice. The number stays used and the row stays
  visible; a void invoice cannot be paid afterwards.
- **Credit note** — reduces what the invoice asks for without editing the
  document: the note is numbered (`CN-YYYY-NNNNN`), the reason is recorded, and a
  credit that covers the balance counts as paid.

A partially paid invoice shows what is still owed under its status. There is no
"overdue" status: an issued invoice past its due date is still `issued`.

## Payment claims

`/landlord/claims` is the *customer's side* of a bank transfer, answered. A
business can report “I paid this, here is the slip” — but a claim is a **report,
not a payment**. Money is only recorded when an operator confirms it against the
bank.

Each pending claim shows the business, the invoice, the amount, the method, the
reference the shop quoted, the uploaded slip (when there is one) and its note.
Two answers:

- **Confirm payment** — records the money through the same settlement as every
  other payment, so the invoice, the paid period and the business's status move
  together. The transfer reference is tagged with the claim number, so the same
transfer cannot be applied twice.
- **Decline** — needs a sentence. The shop reads it, and the invoice stays open.

The screen has two tabs, each carrying its count, so the queue is never pushed
off screen by a long history and nothing hides behind a click:

- **Waiting for confirmation** — the claims that still need a decision.
- **Already answered** — who answered each one, and why.

Both answers are written to the audit trail (`billing.claim_approved` /
`billing.claim_declined`), and the shop is emailed either way — the notice row
in `billing_notices` records whether the mail actually went out.

## Audit trail

`/landlord/audit` is every operator action, newest first, 50 to a page: when it
happened, the action (`tenant.suspended`, `plan.updated`, `auth.signed_in`…),
which operator did it, the detail line, and the browser's user agent. You can
search across those columns and filter by one action. Rows are never edited or
deleted — an audit trail that can be rewritten proves nothing. The **View all**
link on the overview's *Activity* tab opens this screen.

## The overview

`/landlord/dashboard` (also the landing point of `/console` and `/landlord`)
shows four figures, all read from the registry:

| Card | What it counts |
|------|----------------|
| **Active businesses** | Tenants with status `active`; the line under it names how many are suspended and how many are waiting for provisioning |
| **Monthly run rate** | Each tenant's latest trialing/active/past-due agreement, a yearly price divided by twelve — one figure per currency |
| **Outstanding** | Invoices with status `issued`: how many and how much |
| **Collected this month** | Invoices marked `paid` since the 1st of the month |

Then one card with two tabs, each carrying its own count in the label:

- **Ending soon** — active businesses whose paid period runs out inside a
  fortnight, soonest first, with the business key under its name and the day the
  period ends on the right.
- **Activity** — the last eight audit rows, newest first, with a **View all**
  link that opens the audit trail.

Under the tab card:

- **Fleet by status** — how many tenants sit in each state (`requested`,
  `provisioning`, `pending_activation`, `active`, `suspended`, `closed`,
  `failed`).

## Health probe

`GET /api/landlord/health` is the console's liveness check: it runs one
statement against the registry and answers the usual JSON envelope.

- `200` — `{"ok": true, "data": {"console": true, "registry": true, "time": "…"}}`
- `503` — the registry could not be reached. No counts and no credentials are
  ever in the answer.

## Related

- [Online Store (store admin)](help/online-store)
- [Business profile](help/settings-business-profile)

## Support tickets

`/landlord/tickets` is the platform's half of the support desk. A business opens a
ticket from its own **Support** screen; you answer it here. The rail shows how many are
waiting for us, and the list can be filtered to **Waiting for us**, **Answered** or
**Closed**.

On `/landlord/ticket/{id}` you read the whole thread — the business's messages and ours,
each with its author and time — then:

- **Answer the business** — writes your reply. The ticket becomes *Answered* and the
  reply appears on the business's own thread; the state flips back to *Waiting for us*
  if they write again.
- **Close ticket** — ends the thread. The business can still read it and open a new
  one; nothing is deleted.

## Health

`/landlord/health` answers one question: **what is breaking, for whom, since when**.

Every 5xx the application raises is recorded, grouped by fingerprint (exception class,
route and message) rather than per request — a fault that repeats a thousand times is
one row with a bigger count, so the other problems stay visible. Each row shows:

- the exception, the route and method, and the business it touched;
- how many times it happened, and when it was first and last seen;
- **What to do** — a plain-English next step derived from the kind of failure.

The count at the top is the last 24 hours, which is the same number the overview's
health tile shows in green (clean) or red (not). 4xx answers are deliberately not
recorded: a refused permission or a mistyped URL is the app doing its job and would
drown the real failures.

The registry tile beside it says whether the database every business's billing lives in
is reachable at all.

### "Is it fixed?" — the re-check

Each row carries **Check again**. It does not guess from an old row: it sends that same
request to that same business again and reads the HTTP status that comes back, then
prints the answer beside the button:

- **under 500** — the request no longer throws. A redirect (a page that wants a
  signed-in user) counts as an answer too, and says so.
- **500 or more** — still failing, right now. The row stays.
- **not replayed** — the row was not a `GET`. Replaying a write could book something
  twice, so the console refuses instead of risking it.

The row remembers the last check (`Checked … · HTTP …`), and the hit count is not
touched: a check is not a customer hitting the bug. Once you have confirmed a fault is
gone, **Clear this row** removes it so the count and the overview's health tile return
to green. Clearing is written to the audit trail (`health.cleared`) with the status the
check got — an untracked delete would make the health screen worthless.

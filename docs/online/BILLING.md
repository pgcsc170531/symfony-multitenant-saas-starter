# Billing — the customer-facing layer (stage S9)

> S4 built the operator's half of billing (plans, agreements, invoices, settlement). S5–S8 made a
> business exist and made the subscription bite. **S9 is the shop's half**: seeing the bill, paying
> it, proving a transfer, being reminded, and getting a document that can be filed.

Everything here follows the same rule the whole platform follows: **money is recorded in one place**
(`PlatformBilling::settle*` / `BillingInvoice::record_payment`), and status only moves because the
ledger says so.

---

## 1. What was missing, and what closed it

| Gap (vs PaySync / edus) | Closed by |
|---|---|
| The shop could not see its plan, period, invoices or receipts | `controllers/Subscription.php` + `views/subscription.php` |
| No printable invoice / receipt | `views/subscription_document.php` (one renderer for shop + operator) |
| No proof-of-payment claim | `billing_claims` + shop modal + `landlord/Claims.php` (approve / decline) |
| Settlement was all-or-nothing | `invoice_payments` ledger: partial payments, refunds, idempotent on reference |
| Invoices were one opaque number | `invoice_lines` — plan, credit, VAT, fee all itemised |
| No VAT, due-date or grace configuration | `landlord_settings` + `landlord/Billing.php` |
| No reminders at all, no mailer | `Tenancy/Dunning.php` + `Tenancy/BillingNotifier.php` + `worker dunning` |
| No ageing of what is owed | `BillingInvoice::aging()` — current, 1–30, 31–60, 61–90, 90+ |
| Plan limits were decorative | `Tenancy/PlanLimits.php` guards user / outlet / product creation |
| No online payment | `Tenancy/Paystack.php` + `subscription/pay` + `subscription/callback` + `billing/webhook` |
| No verification on documents | `invoices.verification_code` (allocated once, reused on reprint) |
| Suspension was unexplained to the shop | `SP_TENANT_REASON` + red banner in the app shell |

---

## 2. The money model

```
invoice (document: lines, tax_rate, total)
  └── invoice_payments (ledger: payment | refund, method, reference)
        → amount_paid is SUMMED from here, never typed
        → status = paid  when amount_paid >= total
        → status = issued otherwise (a void row never takes money)

billing_claims (the shop says it paid)
  └── approve → PlatformBilling::settle(amount = claim amount) → ledger row → invoice → period
  └── decline → reason recorded → shop emailed
```

- **`overdue` is derived**, not stored: `status = issued AND due_date < today`. S4 decided one truth
  per row and that still holds; the console filters and ages on the due date.
- **Idempotent by reference**: the browser callback, the Paystack webhook and an operator can all
  arrive; only the first moves the ledger (`record_payment` returns `duplicate: true` after that).
- **One settlement path**: every route into "the money arrived" ends in
  `PlatformBilling::activate_paid_invoice()`, which starts the period and lifts a billing suspension.
- **Partial payments work**: the invoice stays `issued`, `amount_paid` grows, the shop sees the
  balance. Only full settlement sells a period.

---

## 3. Settings an operator controls (no deploy)

`landlord/billing` → `landlord_settings`:

| Key | Meaning |
|---|---|
| `company_name`, `company_address`, `company_phone`, `company_email` | identity printed on every document |
| `bank_name`, `bank_account_name`, `bank_account_number` | where to pay; empty lines are omitted, never printed blank |
| `currency` | invoice currency (default `NGN`) |
| `vat_rate` | applied to the NET subtotal of **new** invoices only |
| `due_days` | invoice due date |
| `grace_days` | trading window after a period ends (the enforcer reads the subscription's own value first) |
| `trial_days` | default trial for a new business |
| `reminders_enabled` | master switch for dunning |
| `online_payments` | offer card payment — only effective when the deployment holds Paystack keys |

**Secrets are not here.** `PAYSTACK_PUBLIC_KEY` / `PAYSTACK_SECRET_KEY` and `SMTP_*` are environment
variables; the settings screen only reports which key mode is in use (`test` / `live` / `none`), so a
test key in production is visible instead of silent.

---

## 4. Reminders (`worker dunning`)

- Renewals: **T-14, T-7, T-1** before `subscriptions.period_end`.
- Trials: **T-7, T-1** before `tenants.trial_ends` (a trial has no subscription row).
- Unpaid invoices: on the due date, day 3, day 7 — `invoices.reminder_stage` advances so the same
  stage is never sent twice, and `last_reminder_at` stops a second send in the same day.
- Every attempt is a row in `billing_notices` with `sent | skipped | failed`. **With no SMTP
  configured the notice is `skipped` with the reason** — the job is honest instead of silent, and
  fixing SMTP later cannot replay a week of email.

```
php index.php worker dunning dry     # what would be sent
php index.php worker dunning live    # send + log
```

---

## 5. Online payment (Paystack)

```
shop: POST subscription/pay  → Paystack initialize (reference SP<invoice>-<token>)
      → hosted checkout
      → GET subscription/callback?invoice=..&token=..  (shop host, server-side verify)
Paystack: POST billing/webhook (apex host, HMAC-SHA512 signature)
      → both call PlatformBilling::settle_gateway()
```

- The amount is verified **server-side** against the invoice. A verified amount that does not cover
  the balance is recorded as a failed `gateway_mismatch` notice, not as money.
- Fails closed: no keys or the switch off → the button is absent and the page says to use the bank.
- The webhook lives on the apex because a provider posts to one URL; the browser return stays on the
  shop's own host where the session is.

Required environment (production):

```
PAYSTACK_PUBLIC_KEY=pk_live_…
PAYSTACK_SECRET_KEY=sk_live_…
SMTP_HOST=… SMTP_PORT=587 SMTP_USER=… SMTP_PASS=… SMTP_FROM=billing@salepoint.ng
```

Point Paystack's webhook at `https://<apex>/billing/webhook`.

---

## 6. Plan limits

`plans.max_users | max_outlets | max_products` (0 = unlimited) are enforced where a row is **created**
— `Setting::insertUser`, `Setting::insertOutlet`, `products::insertProduct` — via
`plan_limit_message()`.

A refusal names the plan and the number:

> Your Standard plan allows 2 outlets and you already have 2. Upgrade the plan or remove one first.

The check allows the write when the plan cannot be read (no plan on the tenant, registry hiccup):
blocking a shop because the registry blinked is worse than one missed limit. The console's plan
editor remains the source of truth.

---

## 7. Documents

`views/subscription_document.php` is used by the shop (`subscription/invoice/{id}`) and by the
operator (`landlord/invoices/print_invoice/{id}`): one layout, one set of numbers, one verification
code. It prints from its own window (browser print), matching every other print view in the app.

A document carries: invoice number, issue/due dates, billed-to, period, itemised lines, VAT, total,
payments received, balance, bank details + reference hint, and the verification code.

---

## 8. Grants

The runtime database user may **read and write the billing tables it needs and nothing else**
(`docker/initdb/05-grants.sh`):

```
SELECT, INSERT, UPDATE on invoice_lines, invoice_payments, billing_claims,
                          billing_notices, landlord_settings
```

`landlord_audit` stays INSERT+SELECT only. Registry `tenants`/`plans`/`subscriptions`/`invoices`
keep their narrower grants from S4.

---

## 9. Credit notes, gateway fee, and what is still manual (stage S10)

**Credit note.** `landlord/invoices/credit` (console → Invoices → *Credit*) issues a numbered note
(`CN-YYYY-NNNNN`). Rules, in `BillingInvoice::issue_credit_note()`:

- the note cannot exceed what the invoice still owes (`total - amount_paid`);
- the note is a row in `credit_notes` **and** a payment in `invoice_payments` (method
  `credit_note`, reference = the note number), so `amount_paid` is still derivable from the ledger
  alone and the same note cannot be applied twice;
- the invoice's stored total never changes — the document that was sent stays reproducible;
- a credit that covers the balance goes through `PlatformBilling::apply_credit()`, which starts the
  paid term like a transfer does.

**Gateway fee.** `Paystack::verify()` returns `fee`; `settle_gateway()` stores it in
`invoices.gateway_fee` and the document prints it as *“Card fee (absorbed by us)”*. It is never added
to the total: the shop pays the invoice, the platform pays the provider.

**Invoice without an agreement.** An invoice raised outside `sell_period()` used to settle money
without starting a term (the shop read “paid” and no period). `activate_paid_invoice()` now opens the
agreement the invoice implies — or links to the running term when the invoice covers it.

**CSRF (S10).** Every write carries a token. `assets/js/csrf.js` injects it into POST forms and into
`fetch`/jQuery bodies; `hooks/JsonBody.php` mirrors the JSON body into `$_POST` because CI3 checks
`$_POST` only. `billing/webhook` is excluded: Paystack authenticates with HMAC-SHA512.

## 10. Known limits

- **No dunning escalation to the operator** (a digest email); the console shows the queue instead.
- **Paystack is coded but off** until real keys and a test payment exist; the card button stays hidden.
- **Claims are manual by design** — approve requires a human looking at the bank.
- **No credit-note PDF** yet: the note is a console row and a ledger entry; the shop sees it on the
  invoice's payment list. A print view is the natural next step.

---
title: Daily Report
route: dailyreport, dailyreport/view, dailyreport/compile, dailyreport/sales_slip, dailyreport/pdf
permission: reports.view
summary: The end-of-day summary — compile it, read it, print or export it.
---

# Daily Report

A fixed summary of one day: sales, payments, returns, expenses and cash. It is the
document a manager signs at closing.

The page always says when it was **compiled**. A compiled day is a snapshot: the
figures do not move until you compile it again, so the time on the page is the age of
the numbers you are signing.

## Compiling it

1. Open **Daily Report** → choose the date and outlet.
2. **Compile** — the figures are calculated and stored for that date.
3. **View** to read it, **PDF** to print or send.

Compiling again for the same date refreshes the numbers. A compiled report is a
snapshot: if a sale is later edited or deleted, the report only changes when you
compile it again.

## What to check before signing

| Check | Passes when |
|---|---|
| Sales total | Matches the Sales Report for the same date and outlet |
| Sales settlement | Every tender taken — cash, transfer, POS, any other method by name — **plus** the credit handed out equals **Today's Sales**. The **Payment Methods** table foots to it; if it cannot tie, an amber **Does not reconcile with sales** line names the difference |
| Net sales | **Today's Sales** less **Returns** — what the day actually earned |
| Cash | Matches the counted drawer (the report's cash line is sale cash only — repayments and refunds are listed separately) |
| Transfers / card | Match the bank alerts and the POS slips |
| Payments received | Match the money actually handed over (including payments against earlier days' credit) |
| Expenses | Every payment made today is in, with a reason |
| Returns | Every returned item is recorded, with the goods back on the shelf |
| Outstanding Balance | Matches the total owed by customers on the Customers screen — the whole business's debt, not today's; the list under it must add up to it |
| Customer Deposits | Matches the total credit balances on the Customers screen (what the till offers as **Available Deposit**) |
| Till verification | The banner reads **All tills reported**. If it names a till, that till still holds unsynced sales and the figures are incomplete. |

Anything that does not match must be explained on the day.

## Printing the end-of-day report

**Print / PDF** produces the day's paper as a **PDF file** — A4, one document, as many
pages as the day needs. It prints the same compiled snapshot as this page, laid out as
accounting pages. The file can be printed, or kept and sent on (email, WhatsApp) exactly
as it was produced: the same day always produces the same paper.

- a **ledger** at the top, grouped into **Sales**, **Payments** and **Expenses**:
  - **Debit Sales** is the new credit you gave **today** (they took goods, they have not
    paid yet);
  - **Payments received** is the money customers actually handed over **today** — it
    covers payments against a sale from days ago as well as a deposit paid ahead;
  - **Outstanding Balance** is not a figure for the day. It is the whole business's
    receivables at the moment the report was compiled: everything every customer still
    owes, earlier days included. A credit sale today raises it, a payment today lowers
    it;
  - **Customer Deposits** is the other side of the same coin: money customers have left
    with you (advance payments) that the till spends on their next sale. It is kept on
    its own line rather than netted against the debts, because one customer's deposit
    is not another customer's payment;
- **the two lists behind those figures** — every customer who owes and every customer
  whose money is on deposit, each with their phone number, the amount, and a **Total**
  that foots to the line above. An account whose customer record was deleted still
  shows, as `#<id>`: the money is still owed;
- **tenders under their own names** — cash, transfer, POS, deposit and anything else the
  shop accepts, each on its own line, so the Payment lines plus **Debit Sales** foot to
  **Net Sales**;
- **the payments received list** shows the receipt number and the time of every payment,
  so any line can be traced back to its receipt;
- a **table for each section of the day** — items sold, stock received, payment
  methods, expenses, repayments, returns, purchase orders, top customers, cashier
  accountability — each footed with a **Total** of the rows above it. A section with
  nothing in it is still printed, marked *No records*, so nothing can be left out of
  the paper unnoticed;
- a **prepared by** and an **approved by** line at the foot of the last page, to be
  signed by hand;
- the footer of **every** page carries the software's line, **Page n of m** and a **QR
  mark**.

## Checking a printed report

The QR mark in the footer is the paper's authenticity check. Scanning it opens a public
page (no login) that answers one question: **was this report produced by this business
for this day?**

- **Genuine document** — the report is on file; the page shows the date, the outlet, when
  it was compiled and the headline figures so they can be compared with the sheet in
  hand.
- **Not verified** — the link does not match any report on file. The paper may have been
  edited, or the link mistyped.

The page never shows customer names or the full report — only that the sheet is yours
and what its totals were. Compiling the same day again produces a new code, so a sheet
printed before the recompile will no longer verify: print it again after recompiling.

## Printing the owner's sales slip

The **Print Sales Report** button (here and on the till) gives the paper a cashier or
manager hands the owner. Two forms, same figures:

- **Summary only** — an 80 mm receipt for the till's roll printer: the day's sales, cash
  / transfer / POS, items sold and orders, then opening / sold / closing.
- **With items** — an **A4 PDF** (`daily-sales-report-<date>.pdf`) that can be printed,
  mailed or sent on WhatsApp as it came off the system: the same money figures in one
  ruled block, the day's **opening / add / sold / closing** in quantity and retail value,
  and a row per product — **opening, + add, − sold, closing, days of stock, value** —
  footed to those totals. A **Prepared by / Approved by** line sits at the foot for
  hand signatures.

**Days of stock** is how long the closing quantity lasts at the product's own selling
pace over the last 7 days (`closing ÷ average daily sales`). A product that sold nothing
in that week shows a dash. It is **not** an expiry date — expiry dates live on the
Expiry report, where the column really is days until the batch expires.

A product whose figures do not balance (after a stock-take or a manual stock edit, for
example) is marked **Variance** in its row — check that line before signing.

The slip uses the same figures as this page, so what the owner reads is what you verify
here.

## Common mistakes

- Compiling at 4pm and treating it as the day — late sales will be missing.
- Compiling before the evening's repayments are recorded.
- Signing a report where cash and the drawer disagree "to sort out tomorrow".

## Related

- [Sales Report](help/sales-report)
- [Receive Payment List](help/repayment-list)
- [Manager — supervise a shift](help/manager-shift)

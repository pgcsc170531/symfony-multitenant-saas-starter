---
title: Getting Started — Your First Six Transactions
summary: A short test drive. Six transactions that touch every number in the system, with the figures you should see after each one.
---

# Getting started — your first six transactions

This is the fastest way to learn the software, and the fastest way to prove a new
install is working. You will make **six transactions**. Between them they write to
every part of the money system: sales, customer credit, payments, deposits, returns
and expenses.

After the six, the Sales list, the Sales Report, the Customer Statement, the Daily
Report and Profit & Loss must all tell the same story. If they do, the shop is set up
correctly and whoever you are training now understands how it works.

Plan for about **45 minutes**.

> Run this on a **fresh install or a copy of the database**, not on live data. If the
> day already has sales, every total below will be off by that amount.

## Before you start

Set up these three things:

| You need | How |
|---|---|
| One product | **Products → Add product.** Sugar 1kg — purchase **400**, retail **500**. |
| Stock of 10 | **Purchase Order** received, or the opening stock in the product form. Confirm **Inventory** shows **10**. |
| One customer | **Customers → Add customer.** Name: Aisha. Mobile: anything. |

### The example

Every step below uses the same product, the same customer, and the same prices, so the
figures stack up. The currency symbol comes from **Settings → System Setting**; ignore
it, the numbers are what matter.

| | |
|---|---|
| Product | Sugar 1kg |
| Purchase price | 400 |
| Selling price | 500 |
| Opening stock | 10 |
| Customer | Aisha |

## The six transactions

| # | You do | The point of it |
|---|---|---|
| 1 | Sell 2 for cash | cash sale, stock down |
| 2 | Sell 3 on credit | revenue now, money later |
| 3 | Aisha pays 1,000 | a repayment is **not** a sale |
| 4 | Aisha overpays, then spends the deposit | deposit used is **not** cash |
| 5 | Aisha returns 1 | a return reduces money, not turnover |
| 6 | Record an expense and read the day | margin vs net profit |

---

## Step 1 — A cash sale

**Do:** **POS** → choose the outlet → tap Sugar 1kg → quantity **2** → payment
method **Cash** → **Pay now** → print the receipt.

**What happened:** sale of **1,000**, paid in full. Stock dropped by 2.

**Look at:** **Sales → Sales list**, today.

| Figure | Should read |
|---|---|
| Total | 1,000 |
| Paid | 1,000 |
| Sold on credit | 0 |
| Cash | 1,000 |
| Collected today | 1,000 |

**The rule:** what the customer hands over is what the drawer holds. Nothing else moves.

### If the customer walks away mid-sale

Tap **Save to Opened Bills** instead of Pay now. A held bill is **not a sale**: nothing
leaves the stock and nothing is owed. Finish it later from **Sales → Opened Bill**.
See [Opened Bills](help/opened-bills).

## Step 2 — A credit sale

**Do:** **POS** → Sugar 1kg → quantity **3** → payment method **Debit** → select
customer **Aisha** → **Pay now**.

**What happened:** sale of **1,500** on account. Stock dropped by 3. No money came in.

**Look at:** **Sales list**.

| Figure | Should read |
|---|---|
| Total | 2,500 |
| Paid | 1,000 |
| Sold on credit | 1,500 |
| Cash | 1,000 |
| Collected today | 1,000 |

**Look at:** **Customers → Aisha → Statement**. Balance **1,500**.

**The rule:** a credit sale is *revenue now, money later*. It must never appear in Cash —
and it must never be counted as collected.

## Step 3 — Aisha pays you 1,000

**Do:** **Customers → Receive Payment** → customer **Aisha** → amount **1,000** →
method **Cash** → submit. A receipt prints showing the amount paid **and the balance
after this payment: 500**.

**Look at:** **Sales list**.

| Figure | Should read |
|---|---|
| Total | **2,500 — unchanged** |
| Cash | 2,000 |
| Repayments received | 1,000 |
| Collected today | 2,000 |
| Sold on credit | 1,500 |

**Look at:** **Customers → Aisha → Statement**.

| Figure | Should read |
|---|---|
| Payments tab total | 1,000 |
| Balance | 500 |

**The rule:** a repayment is money, not turnover. If **Total** moved after this step,
something is wrong — stop and find out what.

> **Why "Sold on credit" did not fall to 500.** That figure records how much of *those
> sales* was not paid at the till; it is a sales figure, not a debt figure. What Aisha
> still owes is on her **statement**, which is now 500. Two questions, two places.

## Step 4 — The overpayment becomes a deposit, then she spends it

**Do (part A):** **Receive Payment** → Aisha → **1,000** → Cash → submit. She owed only
500, so her balance becomes **−500**: she now has **500 of deposit** with you.

**Do (part B):** **POS** → Sugar 1kg → quantity **1** → payment **Cash** → tick
**Use Deposit** → **Pay now**.

**Look at:** **Sales list**.

| Figure | Should read |
|---|---|
| Total | 3,000 |
| Paid | 1,500 |
| Sold on credit | 1,500 |
| Deposit used | 500 |
| Cash | **2,000 — no new cash arrived** |
| Repayments received | 2,000 |
| Collected today | 2,000 |

**Look at:** **Customers → Aisha → Statement**. Balance **0**, and the Payments tab
shows a **negative line** "Deposit used for sale #…". That line is why the tab's total
is the money *received*, not a mix of money and credit.

**The rule:** an overpayment is a **liability**, not profit. Using it is not a sale either
— the sale is the sale, the deposit is just how it was paid.

## Step 5 — Aisha returns 1

**Do:** **Return Order** → customer **Aisha** → Sugar 1kg → quantity **1** → refund
method **Cash** → type a reason in **Remark** → confirm → print the return slip.

**Look at:** **Sales list**.

| Figure | Should read |
|---|---|
| Total | **3,000 — a return is not negative turnover** |
| Returns | 500 |
| Cash | 2,000 |
| Collected today | **1,500 — the refund left the drawer** |

**Look at:** **Inventory** (or the product) — stock went **up** by 1, to **5**.

**The rule:** a return gives back money *and* stock. It is shown beside turnover as
**Returns**, not netted into it, so the day's trading and the day's refunds stay
separate and both visible.

## Step 6 — Record an expense, then read the day

**Do (part A):** **Expenses → Add expense** → **click** the category **Transport** from
the search list (typing alone is not enough — you must pick it) → amount **200** →
save.

**Do (part B):** **Reports → Daily Report** → today. Check the banner at the top — with
one till in use it should tell you all tills have reported.

**Do (part C):** **Profit & Loss** → today.

| P&L figure | Should read |
|---|---|
| Grand total | 2,500 |
| Cost total | 2,000 |
| Tax total | 0 |
| Margin | 500 (**20.0%**) |
| Expenses | 200 |
| **Net profit** | **300** |

**The rule:** margin is selling price minus **purchase** price. Net profit is margin
minus the cost of running the shop. A profitable day with no cash in the bank is
possible — stock you bought and have not sold is cash gone but not an expense yet.

---

## The scoreboard

At the end of the six, one screen per row must say this. If a row is off by exactly one
of your six steps, re-read that step; it is nearly always a payment method chosen wrong
(debit instead of cash, or cash instead of deposit).

### Sales → Sales list, today

| Figure | Value |
|---|---|
| Total | 3,000 |
| Discount | 0 |
| Paid | 1,500 |
| Sold on credit | 1,500 |
| Cash | 2,000 |
| Deposit used | 500 |
| Returns | 500 |
| Repayments received | 2,000 |
| **Collected today** | **1,500** |

### Sales Report, today

| Figure | Value |
|---|---|
| Total | 3,000 |
| Returns | 500 |
| Sold on credit | 1,500 |
| Paid (settled) | 1,500 |
| Payment mix | Cash 2,000 · Deposit used 500 · everything else 0 |
| Reconciles | **yes** |
| Rows in the table | **4** — the three sales **and the return** |

### Profit & Loss, today

| Figure | Value |
|---|---|
| Grand total | 2,500 |
| Cost total | 2,000 |
| Margin | 500 (20.0%) |
| Expenses | 200 |
| **Net profit** | **300** |

### Stock

| | |
|---|---|
| Opening | 10 |
| Sold | 6 |
| Returned | 1 |
| **Closing** | **5** |

### Aisha

| | |
|---|---|
| Sales on account | 1,500 |
| Cash received | 2,000 |
| Deposit used | 500 |
| **Balance** | **0** |

## Five checks that catch real problems

Run these five at every closing. They are true on any day, in any shop, forever.

1. **Paid + Sold on credit = Total** — on the Sales Report, always.
2. **Collected today = the money you can actually count** — cash and card in the drawer,
   minus refunds. Deposit used and transfers are not in the drawer.
3. **Customer balance = unpaid sales − payments received** — a customer in credit shows a
   negative balance; that is their deposit, not an error.
4. **Opening − sold + returned = closing** — on any product, on any date.
5. **Margin % looks like your trade** — a grocery at 40% is wrong, a boutique at 4% is
   wrong. It usually means a stale purchase price.

If one of the five fails, do not adjust the report. Go and find the transaction that
caused it.

## Four figures people misread

| On screen | It is not |
|---|---|
| **Collected today** | today's sales. It is money received today — including repayments of old debts and minus refunds. |
| **Sold on credit** | the debt still outstanding. It is the unpaid part of the sales you are looking at; the customer's statement has the debt. |
| **Deposit used** | new money. It is an old balance being spent. |
| **Total** (on a day with returns) | net of returns. Returns sit in their own figure, so both stay visible. |

## Sign-off

Tick each one when the screen matched:

- [ ] Step 1 — cash sale recorded, stock down 2
- [ ] Step 2 — credit sale on Aisha's statement
- [ ] Step 3 — payment received, receipt shows balance 500, Total did not move
- [ ] Step 4 — deposit created, then used; no new cash; balance back to 0
- [ ] Step 5 — return recorded, stock back up, Collected reduced by the refund
- [ ] Step 6 — expense saved, daily report clean, net profit 300

Signed off by ____________________ Date ____________

## Where to read more

- [Signing in](help/signing-in)
- [Cashier — day at the till](help/cashier-day-at-the-till)
- [Receive Payment](help/receive-payment) · [Customer Statement](help/customer-statement)
- [Sales list](help/sales-list) · [Sales Report](help/sales-report)
- [Return Order](help/return-order) · [Expenses](help/expenses)
- [Profit & Loss](help/profit-and-loss) · [Daily Report](help/daily-report)
- [Owner — read the numbers](help/read-the-numbers) — the five figures that matter.

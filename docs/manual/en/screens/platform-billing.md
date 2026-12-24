---
title: Platform billing desk
route: landlord/billing, landlord/billing/save, landlord/billing/dunning, landlord/billing/remind
summary: The platform's own money rules — card payments, invoice dates, bank lines — and the reminders the daily job sends.
---

# Platform billing desk

`/landlord/billing` is the vendor's settings, not a shop's. Every field on it
changes what an **invoice** or a **reminder** says to the businesses on the
platform.

Only an operator whose role may manage billing sees it. A read-only operator
does not get a muted entry — the rail simply does not list it.

## The settings

| Setting | What it changes |
|---------|-----------------|
| **Card payments** | When on, a shop can pay an invoice online through the gateway. Bank transfer always works. |
| **Reminders** | When on, the daily job emails the renewal, trial and overdue-invoice notices. Off: it sends nothing at all. |
| **Due in (days)** | Days between issuing an invoice and its due date. |
| **Renewal raised (days ahead)** | How early a renewal is *proposed* for review. Nothing is sent until an operator issues it. |
| **Grace window (days)** | Days after a period ends that a shop keeps trading before the ladder suspends it. |
| **VAT (%)** | Added to every new invoice line. `0` means no tax line is printed at all. |
| **Where the money goes** | Bank, account name and account number. Printed on every invoice so a paying shop uses the right account. An empty line prints nothing. |
| **Who the invoices come from** | Company name, billing email and phone on the invoice footer. |

Settings are saved field by field: the form cannot reset a value it does not
show.

## The reminders

Three notices, and no suspensions — cutting a shop off is the ladder's job on
the Provisioning screen, never this one's.

| Notice | When |
|--------|------|
| `renewal_t14` · `renewal_t7` · `renewal_t1` | 14, 7 and 1 days before a paid period ends |
| `trial_t7` · `trial_t1` | 7 and 1 days before a free trial ends |
| `invoice_chase_1` | An issued invoice is due today |
| `invoice_chase_2` | Three days late |
| `invoice_chase_3` | A week late — the last chase |

**What would go out today** runs the job and sends nothing: the list you see is
the real queue, not an estimate. **Send the reminders** sends it.

Each notice goes out **once a day at most**, and a stage is never repeated — a
second run straight after the first says *already reminded today* rather than
emailing a shop twice. The stage is recorded even when the email cannot be
delivered, so a mail server that comes back next week does not replay a week of
chasing in one minute.

## What was said

The last notices with the business, the notice name, whether it was `sent`,
`skipped` or `failed`, and why in words — usually *No billing email on this
business* or *the mail transport refused the message*. A shop with no billing
email on file is skipped, not silently dropped: the row is the proof the job
ran.

## Send reminder, from the overview

On the **Overview**, the *Periods ending within 14 days* list carries a **Send
reminder** button on each row. It sends that one business the notice the daily
job would pick (renewal, or trial when there is no agreement) and goes through
the same once-a-day guard, so pressing it three times sends one email. If
nothing is ending on that business it says so instead of sending something
generic.

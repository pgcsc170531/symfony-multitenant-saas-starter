---
title: Starting a shop (signup)
route: signup, signup/received, signup/submit, signup/status
summary: The public form that opens a new business — six fields, one button, and a shop ready before the page reloads.
---

# Starting a shop

`/signup` is the public page where a new business is created. Nobody needs an
account to reach it: the form **is** the account.

It lives on the platform's own address only. A shop's web address never serves
it — your customers cannot stumble into a signup form from your storefront.

## What the form asks for

| Field | What it becomes |
|-------|-----------------|
| Business name | the name on the receipt, the sidebar and the shop's home page |
| Shop address | the shop's web address: `<address>.<platform>` |
| Your name | the administrator's name (the person answering the phone) |
| Phone | the business's contact number, printed on receipts |
| Email | the **sign-in name** of the first administrator |
| What do you sell? | the shop type — it only decides which screens open first |
| Password | the first administrator's password (six characters or more) |

The shop address is suggested from the business name as you type. Once you edit
it yourself, the suggestion stops and the address is yours.

Lower-case letters, numbers and dashes only. `app`, `www`, `admin`, `mail`,
`signup`, `shop`, `billing` and the other platform words are reserved.

## What happens when you press Create

1. **The job is queued** — a record that a business is owed exists before
   anything else happens, so nothing is lost if the next second goes wrong.
2. **The shop is built immediately** — database, tables, settings, one outlet,
   the administrator account and one product category. The usual answer is
   *Your shop is ready* before the page has finished reloading.
3. **You land on the waiting page** (`/signup/received?key=<address>`). It shows
   the shop's address and a **Sign in to my shop** button.

If step 2 is slow or fails, the waiting page stays put and checks again every
few seconds until the worker finishes the same job. The password you chose is
kept with the job, so when the shop appears your own password still works.

## Refusals you may see

| Message | Why |
|---------|-----|
| *Enter the name of your business.* | the name was empty or one character |
| *Enter a valid email address* | the email is the sign-in name, so it is checked first |
| *Enter a phone number we can reach you on* | digits, spaces, `+`, `-` or brackets, 7–20 characters |
| *Choose a password of at least 6 characters.* | too short |
| *The two passwords do not match.* | the repeat field differs |
| *The shop address must be 2–30 characters…* | a capital letter, a space or a symbol |
| *That address is reserved.* | it is a platform word (see above) |
| *That shop address is taken.* | another business already answers on it |
| *A shop is already registered with that email.* | one shop per sign-in name; sign in, or contact support |

## After the shop is ready

- You are the **super administrator** of the new business, not a platform
  operator. There is nothing to configure first — the shop is already usable.
- The trial starts on the day the shop is created. When it ends, a paid plan
  keeps it trading; see [Subscription & billing](help/subscription).
- The shop is empty on purpose: one category, no products. Add products from
  **Products**; see [Products](help/products).

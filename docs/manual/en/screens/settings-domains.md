---
title: Domains
route: setting/domains
permission: settings.business_profile
summary: Put your own domain on the shop — the one DNS record to create, the check, and the main address.
---

# Domains

Your shop always answers on its **Salepoint address** (`your-shop.salepoint.ng`).
This screen puts **your own domain** on top of it — `shop.example.com` — without
anybody else having to do anything for you.

## Your Salepoint address

Always on, never removed. It is the address that keeps working whatever happens
to your domain's DNS.

## Add a domain

Type the domain you own (a pasted link is fine: `https://shop.example.com/` is
understood) and press **Add a domain**. The domain is added as **Waiting for
DNS** — it does **not** serve your shop yet, so nobody lands on a half-working
page.

Three refusals, each with its own sentence:

| Message | What it means |
|---------|---------------|
| *That does not look like a domain* | It must be a hostname with a dot: `shop.example.com` |
| *That address belongs to Salepoint* | A Salepoint address can never be your domain |
| *That domain is already attached to another business* | One domain belongs to exactly one business |

## What to put in your DNS

Under the domain the screen shows **one record** to create at your domain
provider:

| Type | Name | Value |
|------|------|-------|
| `CNAME` | `shop` | `your-shop.salepoint.ng` |
| `A` | `@` | the server's IP address (for an apex like `example.com`) |

Press **Copy** for the exact line, or send the three lines to your provider's
support — they add it for you.

## Checking it

Press **Check now** (the platform also checks every few minutes). We say what we
saw:

- **The domain answers correctly** — it is live;
- *The domain points to …, not to us yet* — the record exists but points
  elsewhere;
- *No DNS record found for this domain yet* — DNS can take a few hours.

A domain that was live and then stops answering for three checks in a row reads
**Not answering**, and the shop falls back to its Salepoint address until it
answers again.

## The padlock (HTTPS)

You do not buy, upload or paste anything: the certificate is issued for you the
first time your domain answers over HTTPS, usually within a few minutes of the
name starting to work. Next to the domain you will see one of:

| Chip | What it means |
|------|---------------|
| **Secure (HTTPS)** | The padlock is on — customers can buy without a browser warning |
| **Certificate pending** | The name works; the certificate is on its way. Nothing to do but wait |
| **No certificate** | It did not arrive. Nothing is lost — your Salepoint address still serves the shop. Tell support the domain name and they will ask for it again |

## The main address

Once a domain is active, **Make this the main address** makes it the one used in
links, emails and printed footers. Your Salepoint address keeps working, but a
visitor who types it is sent on to the main address — and only once the padlock
is on, so nobody is ever bounced to an address their browser would warn about.

## Related

- [Business profile](help/settings-business-profile)
- [Branches](help/branches)

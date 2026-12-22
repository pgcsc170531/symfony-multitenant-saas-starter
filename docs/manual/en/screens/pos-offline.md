---
title: Selling offline (till queue and devices)
route: pos/devices, pos/offline_queue, pos/offline_imports, pos/offline_conflicts
summary: When the internet drops the till keeps selling — the sales are held on the device and upload themselves when the line returns. Here is where to see them, sync them, and which tills reported.
---

# Selling offline (till queue and devices)

A till does **not** stop selling when the internet drops. The sale is saved on
the device, a receipt is printed for the customer, and the sale uploads itself
the moment the line returns. Nothing has to be typed again, and no sale is lost.

The till's top bar shows the state:

| Pill | Meaning |
|---|---|
| *(nothing)* | Online, and every sale has reached the server. |
| **Offline POS** (amber) | The line is down. Sales are being held on this device. |
| **NOT SYNCED** with a number (emerald) | Online again, and that many sales are still uploading. |

## What is paused while offline

Some money rules need the server to be sure, so they are refused offline and
the till says why:

- **Credit sales** (Debit) — the customer's balance cannot be checked.
- **Customer deposits** — the deposit balance would be out of date.
- **Gift cards** — the card balance cannot be verified.
- **Resuming an opened bill** — opened bills live on the server only.

Cash, transfer and POS-card sales carry on unchanged. Everything else on the
screen keeps working, including the cached catalogue and the customer search.

## Pending Sync (`/pos/offline_queue`)

What is still held on **this device**. Open it from the till when the pill shows
a number.

- Each line is a queued sale with its **offline reference** and total.
- **Sync Now** uploads everything immediately — the till also does this by
  itself on a timer and whenever the line returns.
- **Export Queue** writes the queue to a file. Keep it if this machine is about
  to be replaced or cleared: the sales live only in this browser until they
  upload.
- Do **not** clear the browser data of a till that is holding sales.

A failed line stays in the list with the reason the server gave (**Retry** tries
it again).

## Offline Imports (`/pos/offline_imports`)

Every sale that was recorded while a till had no internet, once it has reached
the server — with the device, the offline reference and the time it arrived.

- **Imported** — written as a normal sale.
- **Duplicate** — the same offline reference arrived twice; only one sale was
  written (this is the safety net, not an error).
- **Error** — the server refused it; the message says why.

A yellow **flag** means the sale needs a look:

| Flag | What happened |
|---|---|
| Stock went negative | The item ran out while the till was offline. |
| Device clock was wrong | The till's clock disagreed with the server; the sale is dated by arrival. |
| Credit taken offline | A credit sale slipped through on an old cache — review the customer's balance. |
| Deposit used offline | A deposit was spent offline — review the customer's deposit. |

## Conflicts (`/pos/offline_conflicts`)

Offline imports that were written **with a flag** — the same list as above,
filtered to the ones that need attention. Nothing here is silently dropped.

## POS Devices (`/pos/devices`)

Every till that has opened the POS, and when it last checked in.

- A till registers itself the first time it opens the POS.
- **Last seen** / **Last sync** tell you whether a till is still talking to the
  server; a till that stops reporting means that day's figures may be
  incomplete.
- **Rename** gives the till a name you recognise ("Front counter").
- **Retire** takes a till out of the list (the reason is kept as an audit note).
  A retired till cannot push a queue. **Restore** brings it back.
- A till is shown as **Not reporting** after the number of minutes on the
  screen (default 15, set in the settings).

## Related

- [Point of sale](help/pos)
- [Opened bills](help/opened-bills)
- [Edit sale and audit](help/sale-edit-audit)

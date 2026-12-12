---
title: Settings — Business Profile
route: setting/business_profile, setting/system_setting
permission: settings.business_profile
summary: The business identity and the switches that change how the whole system behaves.
---

# Business Profile

The one screen that decides what the software does. Everything here affects every
user, so it is restricted to admins.

## The first run

A brand-new shop lands here instead of the dashboard. The page says so at the top,
and its button reads **Finish setup** rather than **Save**: pressing it stores the
profile and drops you on the dashboard. Nothing else is blocked — the menu works
throughout, so you can still add products or users first if you prefer.

Once the profile has been saved, the page behaves like a normal settings screen and
saves you back onto itself.

## The accent colour

One colour, used for the rail highlight, primary buttons and links; everything else
stays neutral grey. It is stored with the business, so each shop can have its own
— and a value that is not a proper `#RRGGBB` colour is refused rather than saved,
because a broken colour would break every control on every page.

## Identity

| Field | Where it shows |
|---|---|
| **Business name** | Sidebar, login screen, POS header, receipts |
| **Logo** | Receipts, invoices, this manual's printed pages |
| **Owner name, phone, address** | Printed documents |
| **Currency, tax** | Every amount and tax column |

**Logo:** JPG, PNG or JPEG under 5 MB. Choosing a file replaces the shop logo when
you save; leaving the file box empty keeps the current logo exactly as it is. An
upload that is not an image, or is too large, is refused with the reason (nothing
is half-saved).

> The software's own icons (the tab icon, the installed-app icon) are generated
> separately and are never taken from the logo you upload here — and this screen
> never touches them.

## Switches that change behaviour

| Setting | Effect when on |
|---|---|
| **Business type** | Shows or hides whole groups of features (pharmacy expiry, wholesale pricing, restaurant running cost…). |
| **Price model** | Which price fields the product form offers, and which one the POS sells at. |
| **Expiry tracking** | Adds expiry dates to products and the *Expiring soon* list. |
| **Discounts** | Lets the till apply discounts at all. |
| **Collection sale (sets)** | Adds the Sets menu and the set tiles on the POS. |
| **Restaurant mode** | Adds Running Cost. |
| **Low stock threshold** | When the dashboard starts warning you. |
| **Online store** | Turns the customer-facing shop on, with its delivery and stock options. |
| **Offline POS** | Lets the till queue sales when the internet drops. |
| **Hide dashboard figures on load** | *Yes* keeps the money cards masked until someone presses the eye icon. *No* shows every figure as soon as the dashboard opens. |

> The dashboard switch is a default, not a lock: whoever is looking can still
> press the eye on any card to reveal or hide that one figure.

> Turning a switch off hides the feature; it does not delete the data behind it.
> Turning it back on brings the data back.

## Language and format

- **Default language** — English, French or Arabic. Arabic switches the whole
  interface right-to-left.
- **Date format** — used on every screen and document.
- **Timezone** — determines what "today" means for every report.

## Common mistakes

- Changing timezone mid-day: today's figures move by an hour's worth of sales.
- Turning off Offline POS while tills are running offline — queued sales still sync,
  but new ones are refused.
- Uploading a logo that is mostly white text: it vanishes on a white receipt.
  Check a test print.

## Related

- [Setup a new business](help/setup-new-business)
- [Settings — Users](help/settings-users)
- [Settings — Roles](help/settings-roles)

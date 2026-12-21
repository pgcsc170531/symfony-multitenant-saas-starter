# Salepoint homepage — design and build notes

> The marketing homepage is the product's own front door. It belongs to **Salepoint the software**,
> not to any subscribing business, and it is the only public page in the hosted edition.

---

## 1. Where it lives

| Piece | File |
|---|---|
| Controller (`/` and `/home`) | `application/controllers/Home.php` |
| View (all copy and markup) | `application/views/marketing/home.php` |
| Route selection | `application/config/routes.php` — `default_controller` |
| Brand mark used in the header | `assets/img/logo/favicon.svg` |
| Share image (OG/Twitter) | `assets/img/logo/icon-512.png` |

### Host map (one job per host)

| Host | Serves | Set by |
|---|---|---|
| `salepoint.ng` (apex / bare) | **this homepage** | `SP_IS_DEMO` → `Home` |
| `<shop>.salepoint.ng` | that business's app | tenant resolve → `Auth` (login) |
| `app.salepoint.ng` | platform console | `SP_LANDLORD_HOSTS` → `Console` |

`Home::__construct()` calls `show_404()` whenever `SP_TENANT_KEY` is set, so `/home` can never
render an advert inside a shop's own domain. The apex is currently classified as *demo* by
`TenantContext`; when the apex is moved into `SP_LANDLORD_HOSTS` for production, this route
selection must be revisited (see §8).

---

## 2. What the page is for

A shop owner arrives with one question — *"will this fix my till and my credit book?"* — and one
fear — *"will I have to relearn my business?"*. The page answers both before it asks for anything:

1. **Name the three leaks** every shop recognises (stock you cannot see, credit in a notebook,
   a day you cannot explain).
2. **Show the counter**, not a feature list, as the first thing on the screen.
3. **Make customer credit the differentiator.** PaySync sells payroll compliance; Salepoint sells
   a balance a shopkeeper can defend to a customer.
4. **Only then** ask for contact — and ask for a *demo*, not a sign-up, because there is no
   self-service registration flow yet.

---

## 3. Design language

Copied from the app itself and from PaySync's marketing page (same structure, different product).

| Token | Value | Use |
|---|---|---|
| `brand-700` | `#0f766e` | The S mark, primary buttons, eyebrow text |
| `brand-400` | `#2dd4bf` | Primary button **on dark** surfaces only |
| `ink-900` / `ink-950` | `#0A0F1B` / `#060A12` | Hero, how-it-works, footer, mock "today" card |
| `gray-50` / `white` | — | Alternating content sections |
| `emerald` | status only | settled / paid |
| `amber` | status only | owing / on credit |
| `rose` | status only | overdue / a problem |

Rules inherited from `AGENTS.md` §3.1 and enforced here:

- **One accent.** The marketing page uses the product teal; it must **never** include
  `views/includes/theme_tokens.php` (that file paints a subscriber's chosen `primary_color`).
- **Navy is a surface, never a button.** Buttons are brand colour, white-on-dark, or outlined.
- **No fourth status colour.** Emerald/amber/rose mean state, not decoration.
- **No fake proof.** No invented testimonials, client logos, prices or years of operation.
- Type scale: `text-[2rem]` → `sm:text-4xl` → `lg:text-[3.15rem]` for H1; `text-3xl sm:text-4xl`
  for section headings; body `text-[17px] leading-8` for lead paragraphs, `text-sm leading-6/7`
  for card copy. Eyebrows are `text-[11px] uppercase tracking-[.18em]` in `brand-700`.

---

## 4. Page structure

| # | Section | Job | Notes |
|---|---|---|---|
| 1 | Header (sticky) | Trust + navigation | Desktop links, mobile drawer (Alpine), `Platform sign in`, `Book a demo` |
| 2 | Hero | The promise + the product | Dark grid, headline, two CTAs, four micro-proofs, markup mock of the till |
| 3 | Proof strip | Three facts | 200+ shops · every outlet · 3 languages |
| 4 | The daily reality | Recognition | Three leaks, each with the Salepoint answer in the card footer |
| 5 | Features | Breadth | 12 cards: till, stock, credit, purchases, expenses, P&L, barcodes/photos, outlets, roles, linked branches, daily-report verification, notifications (+ "also inside" line) |
| 6 | How it works | Effort | 4 steps: set up → sell → collect → close the day, plus "for owner / cashier / customer" |
| 7 | Customer credit | Differentiation | Copy + real receipt layout from `print_ledger_receipt.php` |
| 8 | Multi-outlet | Scale | Outlet selector mock, owner-vs-branch view, linked branches (own database/staff), stock transfers and supply from head office |
| 9 | Your shop type | Fit | The six business types from `AGENTS.md` §7.4, phrased as *what the screens show* (restaurant includes the daily running-cost sheet) |
| 10 | Questions | Objections | `<details>` FAQ — works with no JavaScript |
| 11 | Closing CTA | Conversion | WhatsApp demo + live demo |
| 12 | Footer | Contact + separation of identity | Phone, WhatsApp, console link, "your shop keeps its own name, logo and prices" |

### The two mock screens

Both are **pure markup** — no images, no fake data from the database, no screenshots of a real
client. They exist so the page can be read without a download and stays crisp on a 390 px phone.

- **Counter mock** (hero): current sale, total, `Take payment` / `Put on credit`, today's takings,
  customers' outstanding balance, and a "receipt printed · stock updated" chip.
- **Receipt mock** (§7): receipt no, date, received from, method, received by, amount paid, and the
  amber `Account balance` band — the same fields the real print view produces.

If the receipt's fields change in `views/print_ledger_receipt.php`, change the mock in the same
commit.

---

## 5. Calls to action — why they go where they go

| CTA | Target | Reason |
|---|---|---|
| Start free trial | `/signup` | The primary action since S6: 14 days, no card, live in one request |
| Open the live demo | `demo.<base>/` | The seeded demo business is the honest demo; no sign-up wall |
| Book a demo | `wa.me/2348066620283` | WhatsApp is how this market actually talks; no form to fill |
| Platform sign in | `<console>/landlord/login` | Operators only; kept in the footer and drawer, not a primary button |
| Call | `tel:+2348066620283` | Same number printed on every receipt |

The primary CTA is **Start free trial** because self-registration now exists (`Signup`, stage S6).
It stays a two-CTA page on purpose: people who want to talk first still get WhatsApp one click away,
and the demo shop remains the fastest way to see the counter without creating anything.

---

## 6. Responsive, accessibility, SEO

Verified in a browser at **1280**, **896**, **390** and **360** px:

- No horizontal page scroll at any width (`scrollWidth ≤ innerWidth`).
- Hero is one column below `lg`; the mock is `max-w-md` and centred.
- Feature/shop-type grids: 1 → 2 (`sm`) → 3 (`lg`) columns; how-it-works: 1 → 2 → 4.
- Mobile navigation is a panel under the header, opened by a 44 × 44 button, every row ≥ 44 px;
  `aria-expanded` and `aria-controls` are wired; the panel also renders without JS (`noscript`).
- FAQ uses `<details>`/`<summary>` — keyboard- and screen-reader-friendly by default, no script.
- Skip link to `#main`, `<html lang="en">`, landmarks (`header`/`nav`/`main`/`footer`),
  `alt=""` on decorative marks.
- `prefers-reduced-motion` disables smooth scrolling.
- Head: unique title, description, canonical, Open Graph + Twitter card, `theme-color`, and
  `SoftwareApplication` JSON-LD. `robots: index, follow` is correct here and **only** here — every
  authenticated screen stays out of search.
- `@media print` hides the header and the mobile panel.

---

## 7. Copy rules

1. **Describe the counter, not the codebase.** "Take payment", "put on credit", "close the day" —
   the words a shopkeeper already uses.
2. **Every claim must be a shipped feature.** Current true claims: offline selling with review,
   barcodes/labels/price list/product photos, expiry alerts, stock take, purchase orders + returns,
   supplier ledger, expenses + expense orders, P&L, multi-outlet, linked branches (own database/staff,
   stock transfers, supply), roles, gift cards, held bills, returns, notifications, restaurant
   running-cost sheets, daily-report PDF with signed QR verification, three languages with RTL,
   installable web app, one database per business.
3. **No unshipped promises.** Restaurant tables/kitchen, product variants and unit conversions are
   explicitly deferred by `AGENTS.md` §7.4 — the homepage says "counter-first ordering", not "table
   management".
4. **Naira first**, `₦` with `tabular-nums` on every figure.
5. **Never name a client.** The receipt mock uses "Demo Store", "Mama Ngozi", "Ada".
6. Language is English only for now — see §8.

---

## 8. Known gaps / next design steps

| # | Gap | Suggested next step |
|---|---|---|
| 1 | No pricing page | Build `marketing/pricing.php` from the `plans` table **only after** public prices are decided; never invent a figure |
| 2 | ~~No public sign-up~~ | ✅ **Built (S6)** — `/signup` + `signup/received`, primary CTA switched. See `PROVISIONING.md` |
| 3 | English only | Add `marketing/{en,fr,ar}/` copies with the same structure; the app already has fr/ar packs and RTL |
| 4 | Share image is the app icon | Draw a 1200 × 630 OG image in `tools/make-icons.ps1` so it regenerates like the rest of the marks |
| 5 | No real product screenshots | Optional; if added, use seeded demo data and the accent picker at its default, and re-shoot when a screen changes |
| 6 | Apex is classified as *demo* | When the apex becomes the production entry point, add it to `SP_LANDLORD_HOSTS` **or** introduce an explicit `SP_IS_MARKETING` flag so the route does not depend on demo mode |
| 7 | No analytics or consent | Decide before launch; the page currently loads nothing third-party except the local Tailwind runtime and Alpine |
| 8 | No help link | The in-app manual (`Help`) is for signed-in users; a public "How it works" page could reuse `docs/manual/en/playbooks/` later |

---

## 9. Languages (English · French · Arabic)

The page ships in three languages and the choice follows the visitor.

- **Switcher** — English / Français / العربية in the header (and in the mobile drawer), linking to
  `?lang=english|french|arabic`. The value is stored in the session as `home_lang`.
- **Mechanism** — the English page is the source. `Home::translate_page()` walks **text nodes only**
  (plus whole-sentence `content`/`title` attributes) and replaces them with the phrase book entry, so
  class names and markup can never be rewritten. A missing entry stays English: never a blank or a
  broken layout.
- **Phrase books** — `application/language/{french,arabic}/marketing_home.php`, keyed on the exact
  English text as rendered. Brand sentences are keyed with the brand inside (`Salepoint is the
  counter…`) because the view joins them into one text node — a sentence split around a `<span>`
  cannot be translated as a whole.
- **Arabic is RTL** — `<html lang="ar" dir="rtl">`, and spacing uses logical utilities
  (`ps-`/`pe-`/`start-`/`end-`) so the same markup flips. Decorative blurs keep physical positions.
- **Drift guard** — `php tools/check_home_i18n.php` renders the real page through CodeIgniter and
  reports missing *and* stale keys; CI fails on either. Run it after any copy edit.

## 10. Maintenance checklist

- [ ] Copy changed → check §7 ("is this shipped?").
- [ ] Feature added → add it to the grid only if a shop owner would recognise it as a daily job.
- [ ] Receipt/print view changed → update the receipt mock.
- [ ] New nav link in the app → no change here, but check the footer still points at the right host.
- [ ] Phone number changes → `application/controllers/Home.php` (`phone`, `whatsapp_url`) **and** the
      printed-document footer, which is the source of truth for the number.
- [ ] Re-check 390 px and 360 px after any edit; the constraints are in §6.

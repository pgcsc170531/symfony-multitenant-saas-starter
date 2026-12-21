<?php
/**
 * Salepoint — marketing homepage.
 *
 * Layout language copied from PaySync's marketing/home.php (hero -> proof strip
 * -> problem -> capability grid -> how it works -> differentiator -> closing
 * call to action), because that structure has already been reviewed for this
 * product family. The CONTENT is Salepoint's own: a counter, stock and a
 * customer-credit ledger — not payroll.
 *
 * Rules kept from the app itself:
 *   - one accent (brand teal, the colour of the S mark), navy only as a surface
 *   - status colours mean status: emerald settled, amber owing, red overdue
 *   - no fake clients, no fake quotes, no invented prices
 *
 * @var string $brand
 * @var int    $year
 * @var string $page_url
 * @var string $social_image
 * @var string $demo_url
 * @var string $console_url
 * @var string $phone
 * @var string $whatsapp_url
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $brand . ' — Point of sale, stock and customer credit for growing shops'; ?></title>
    <meta name="description" content="Salepoint is the point-of-sale, stock and customer-credit system for growing shops. Sell at the counter, keep every carton and piece counted, and collect the credit you gave out — without the notebook.">
    <meta name="author" content="<?php echo $brand; ?>.ng">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <meta name="theme-color" content="#0A0F1B">
    <link rel="canonical" href="<?php echo $page_url; ?>">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?php echo $brand; ?>">
    <meta property="og:title" content="<?php echo $brand . ' — Point of sale, stock and customer credit'; ?>">
    <meta property="og:description" content="Sell at the counter, keep stock honest and know exactly who owes you. Salepoint is the shop system for growing businesses.">
    <meta property="og:url" content="<?php echo $page_url; ?>">
    <meta property="og:image" content="<?php echo $social_image; ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo $brand . ' — Point of sale, stock and customer credit'; ?>">
    <meta name="twitter:description" content="Sell at the counter, keep stock honest and know exactly who owes you.">
    <meta name="twitter:image" content="<?php echo $social_image; ?>">

    <link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="<?=base_url()?>assets/img/logo/favicon.svg">
    <link rel="icon" type="image/png" href="<?=base_url()?>assets/img/logo/favicon.png" sizes="64x64">
    <link rel="apple-touch-icon" href="<?=base_url()?>apple-touch-icon.png">

    <?php require __DIR__ . '/_tokens.php'; ?>
    <script defer src="<?=base_url()?>assets/js/alpine.min.js"></script>

    <style>
        [x-cloak] { display: none !important; }
        html { scroll-behavior: smooth; }
        [id] { scroll-margin-top: 5rem; }
        @media (prefers-reduced-motion: reduce) { html { scroll-behavior: auto; } }

        /* Hero: a faint engineering grid on the ink surface — texture, not decoration. */
        .hero-grid {
            background-color: #0A0F1B;
            background-image:
                linear-gradient(rgba(255,255,255,.055) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.055) 1px, transparent 1px);
            background-size: 44px 44px;
        }
        .eyebrow { letter-spacing: .18em; }
        .soft-glow { box-shadow: 0 20px 60px rgba(15, 118, 110, .10); }

        details > summary { list-style: none; cursor: pointer; }
        details > summary::-webkit-details-marker { display: none; }
        details[open] .faq-mark { transform: rotate(45deg); }
        .faq-mark { transition: transform .18s ease; }

        @media print {
            header, #mobile-nav, .no-print { display: none !important; }
            body { background: #fff; }
        }
    </style>

    <script type="application/ld+json">
    <?php echo json_encode(array(
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => $brand,
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web, Android, iOS',
        'description' => 'Point of sale, stock and customer-credit software for growing shops.',
        'url' => $page_url,
        'image' => $social_image,
        'areaServed' => 'NG',
        'creator' => array('@type' => 'Organization', 'name' => $brand . '.ng', 'url' => $page_url),
    ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG); ?>
    </script>
</head>
<body class="min-h-screen bg-white text-gray-900 antialiased">

<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-ink-900">Skip to content</a>

<header x-data="{ open: false }" class="sticky top-0 z-40 border-b border-white/10 bg-ink-950/90 text-white backdrop-blur">
    <nav class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-3 px-5 lg:px-8" aria-label="Main">
        <a href="<?php echo $page_url; ?>" class="flex items-center gap-2.5">
            <img src="<?=base_url()?>assets/img/logo/favicon.svg" alt="" class="h-9 w-9 shrink-0" width="36" height="36">
            <span class="text-[17px] font-bold tracking-tight"><?php echo $brand; ?></span>
        </a>

        <div class="hidden items-center gap-7 text-sm text-white/70 lg:flex">
            <a href="#features" class="transition hover:text-white">Features</a>
            <a href="#how-it-works" class="transition hover:text-white">How it works</a>
            <a href="#credit" class="transition hover:text-white">Customer credit</a>
            <a href="#shop-types" class="transition hover:text-white">Your shop type</a>
            <a href="#faq" class="transition hover:text-white">Questions</a>
        </div>

        <div class="hidden items-center gap-3 text-sm lg:flex">
            <div class="flex items-center gap-0.5 rounded-lg border border-white/15 p-0.5 text-[12px]">
                <?php foreach ($lang_switch as $code => $label) { ?>
                <a href="?lang=<?php echo $code; ?>" hreflang="<?php echo substr($code, 0, 2); ?>"
                   class="rounded-md px-2 py-1.5 transition <?php echo $home_lang === $code ? 'bg-white/15 font-semibold text-white' : 'text-white/60 hover:text-white'; ?>"><?php echo $label; ?></a>
                <?php } ?>
            </div>
            <a href="<?php echo $console_url; ?>" class="text-white/70 transition hover:text-white">Platform sign in</a>
            <a href="<?=base_url('signup')?>" class="inline-flex min-h-10 items-center justify-center rounded-lg bg-brand-400 px-4 font-bold text-ink-950 transition hover:bg-brand-300">
                Start free trial
            </a>
        </div>

        <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="mobile-nav"
                class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-white/20 text-white lg:hidden">
            <span class="sr-only">Menu</span>
            <svg x-show="!open" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            <svg x-show="open" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </nav>

    <div id="mobile-nav" x-show="open" x-cloak x-transition.opacity class="border-t border-white/10 bg-ink-950 px-5 pb-6 pt-3 lg:hidden">
        <nav class="flex flex-col text-[15px]" aria-label="Mobile">
            <a href="#features" @click="open = false" class="flex min-h-11 items-center border-b border-white/10 text-white/80">Features</a>
            <a href="#how-it-works" @click="open = false" class="flex min-h-11 items-center border-b border-white/10 text-white/80">How it works</a>
            <a href="#credit" @click="open = false" class="flex min-h-11 items-center border-b border-white/10 text-white/80">Customer credit</a>
            <a href="#shop-types" @click="open = false" class="flex min-h-11 items-center border-b border-white/10 text-white/80">Your shop type</a>
            <a href="#faq" @click="open = false" class="flex min-h-11 items-center border-b border-white/10 text-white/80">Questions</a>
            <div class="flex items-center gap-2 py-3 text-[13px]">
                <?php foreach ($lang_switch as $code => $label) { ?>
                <a href="?lang=<?php echo $code; ?>" hreflang="<?php echo substr($code, 0, 2); ?>"
                   class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border <?php echo $home_lang === $code ? 'border-white/40 bg-white/15 font-semibold text-white' : 'border-white/15 text-white/70'; ?>"><?php echo $label; ?></a>
                <?php } ?>
            </div>
            <a href="<?php echo $console_url; ?>" class="flex min-h-11 items-center text-white/60">Platform sign in</a>
            <div class="mt-3 grid gap-2">
                <a href="<?=base_url('signup')?>" class="inline-flex min-h-12 items-center justify-center rounded-lg bg-brand-400 px-4 font-bold text-ink-950">Start free trial</a>
                <a href="<?php echo $demo_url; ?>" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-white/20 px-4 font-semibold text-white">Open the live demo</a>
            </div>
        </nav>
    </div>
</header>

<main id="main">

    <!-- Hero ============================================================ -->
    <section class="relative overflow-hidden hero-grid text-white">
        <div class="pointer-events-none absolute -left-24 top-0 h-80 w-80 rounded-full bg-brand-500/15 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -right-16 top-40 h-72 w-72 rounded-full bg-brand-400/10 blur-3xl" aria-hidden="true"></div>

        <div class="relative mx-auto grid max-w-7xl gap-12 px-5 pb-16 pt-14 lg:grid-cols-[1.05fr_.95fr] lg:items-center lg:gap-14 lg:px-8 lg:pb-24 lg:pt-20">
            <div>
                <p class="eyebrow text-[11px] font-bold uppercase text-brand-300">Point of sale · Stock · Customer credit</p>
                <h1 class="mt-5 text-[2rem] font-bold leading-[1.12] tracking-tight sm:text-4xl lg:text-[3.15rem]">
                    Run the whole shop from one screen —<br class="hidden sm:block">
                    and know exactly who owes you.
                </h1>
                <p class="mt-5 max-w-xl text-[17px] leading-7 text-white/75">
                    <?php echo $brand . ' is the counter, the store room and the credit book in one system. Sell at the till, keep every carton and piece counted, and collect what customers owe you — without hunting through a notebook.'; ?>
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                    <a href="<?=base_url('signup')?>" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-brand-400 px-6 font-bold text-ink-950 transition hover:bg-brand-300">
                        Start free trial
                    </a>
                    <a href="<?php echo $demo_url; ?>" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-white/25 px-6 font-semibold text-white transition hover:bg-white/10">
                        Open the live demo
                    </a>
                </div>
                <p class="mt-3 text-[13px] text-white/50">
                    14 days free, no card. Prefer to talk first?
                    <a href="<?php echo $whatsapp_url; ?>" class="font-semibold text-brand-300 hover:text-brand-200">WhatsApp us</a>.
                </p>

                <ul class="mt-8 grid gap-2 text-[13px] text-white/60 sm:grid-cols-2">
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-300">✓</span>Works on phone, tablet and laptop</li>
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-300">✓</span>Keeps selling when the network drops</li>
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-300">✓</span>Naira, VAT and multi-outlet ready</li>
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-300">✓</span>Your shop name, logo and prices</li>
                </ul>
            </div>

            <!-- Product mock: the counter as the customer sees it, drawn in markup -->
            <div class="relative mx-auto w-full max-w-md lg:max-w-none">
                <div class="absolute -inset-6 -z-10 rounded-[2rem] bg-brand-400/10 blur-2xl" aria-hidden="true"></div>

                <div class="rounded-2xl border border-white/15 bg-white p-3 shadow-2xl shadow-black/50 sm:p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5" aria-hidden="true">
                            <span class="h-2.5 w-2.5 rounded-full bg-red-400"></span>
                            <span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                            <span class="h-2.5 w-2.5 rounded-full bg-emerald-400"></span>
                        </div>
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-semibold text-gray-600">Counter 2 · Ada</span>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-3">
                        <div class="flex items-center justify-between">
                            <p class="text-[10px] font-bold uppercase tracking-wide text-gray-500">Current sale</p>
                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Cash</span>
                        </div>
                        <ul class="mt-1 divide-y divide-gray-100 text-[12px]">
                            <li class="flex items-center justify-between gap-2 py-1.5">
                                <span class="truncate text-gray-700">Rice 5kg <span class="text-gray-400">× 2</span></span>
                                <span class="font-semibold tabular-nums text-gray-900">₦14,000</span>
                            </li>
                            <li class="flex items-center justify-between gap-2 py-1.5">
                                <span class="truncate text-gray-700">Cooking oil 1L <span class="text-gray-400">× 1</span></span>
                                <span class="font-semibold tabular-nums text-gray-900">₦3,500</span>
                            </li>
                            <li class="flex items-center justify-between gap-2 py-1.5">
                                <span class="truncate text-gray-700">Sachet water <span class="text-gray-400">× 12</span></span>
                                <span class="font-semibold tabular-nums text-gray-900">₦2,400</span>
                            </li>
                        </ul>
                        <div class="mt-2 flex items-end justify-between border-t border-dashed border-gray-200 pt-2">
                            <span class="text-[10px] font-bold uppercase tracking-wide text-gray-500">Total</span>
                            <span class="text-lg font-bold tabular-nums text-ink-900">₦19,900</span>
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <span class="rounded-lg bg-brand-700 px-3 py-2 text-center text-[11px] font-bold text-white">Take payment</span>
                            <span class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-center text-[11px] font-bold text-amber-800">Put on credit</span>
                        </div>
                    </div>

                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-ink-900 p-3 text-white">
                            <p class="text-[10px] uppercase tracking-wide text-white/50">Today</p>
                            <p class="mt-1 text-base font-bold tabular-nums">₦248,500</p>
                            <p class="text-[10px] text-brand-300">₦52,200 on credit</p>
                        </div>
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3">
                            <p class="text-[10px] uppercase tracking-wide text-amber-700">Customers owe</p>
                            <p class="mt-1 text-base font-bold tabular-nums text-amber-900">₦84,300</p>
                            <p class="text-[10px] text-amber-700">12 customers</p>
                        </div>
                    </div>
                </div>

                <div class="absolute -bottom-5 -right-2 hidden rounded-xl border border-gray-200 bg-white px-3 py-2 shadow-xl sm:block">
                    <p class="text-[9px] font-bold uppercase tracking-wide text-gray-400">Just now</p>
                    <p class="text-[11px] font-semibold text-gray-800">Receipt printed · stock updated ✓</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Proof strip ===================================================== -->
    <section class="border-b border-gray-200 bg-white">
        <div class="mx-auto grid max-w-7xl gap-6 px-5 py-8 text-center sm:grid-cols-3 sm:text-start lg:px-8">
            <div class="sm:border-r sm:border-gray-200 sm:pe-6">
                <p class="text-2xl font-bold tracking-tight text-ink-900">200+ shops</p>
                <p class="mt-1 text-sm text-gray-500"><?php echo 'already run the daily counter on ' . $brand; ?></p>
            </div>
            <div class="sm:border-r sm:border-gray-200 sm:px-6">
                <p class="text-2xl font-bold tracking-tight text-ink-900">Every outlet</p>
                <p class="mt-1 text-sm text-gray-500">one sign-in, stock and sales kept per branch</p>
            </div>
            <div class="sm:ps-6">
                <p class="text-2xl font-bold tracking-tight text-ink-900">3 languages</p>
                <p class="mt-1 text-sm text-gray-500">English, French and Arabic — right to left included</p>
            </div>
        </div>
    </section>

    <!-- The problem ===================================================== -->
    <section class="bg-gray-50">
        <div class="mx-auto max-w-7xl px-5 py-16 sm:py-20 lg:px-8 lg:py-24">
            <div class="max-w-3xl">
                <p class="eyebrow text-[11px] font-bold uppercase text-brand-700">The daily reality</p>
                <h2 class="mt-4 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">
                    A busy shop loses money in the gaps between the counter, the store room and the notebook.
                </h2>
                <p class="mt-5 text-[17px] leading-8 text-gray-600">
                    None of it is a selling problem. It is a recording problem — three things that
                    are always out of step by closing time.
                </p>
            </div>

            <div class="mt-12 grid gap-5 md:grid-cols-3">
                <article class="soft-glow rounded-2xl border border-gray-200 bg-white p-6">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-rose-50 text-lg font-bold text-rose-600" aria-hidden="true">!</div>
                    <h3 class="mt-5 text-lg font-bold text-ink-900">Stock you cannot see</h3>
                    <p class="mt-3 leading-7 text-gray-600">
                        Two cartons left or twenty? You count at midnight, and the shelf still
                        disagrees with the paper.
                    </p>
                    <p class="mt-4 border-t border-gray-100 pt-4 text-sm font-semibold text-brand-800">
                        Every sale moves stock as it is rung up, so the shelf and the system tell one story.
                    </p>
                </article>

                <article class="soft-glow rounded-2xl border border-gray-200 bg-white p-6">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-amber-50 text-lg font-bold text-amber-600" aria-hidden="true">₦</div>
                    <h3 class="mt-5 text-lg font-bold text-ink-900">Credit living in a notebook</h3>
                    <p class="mt-3 leading-7 text-gray-600">
                        A customer's balance depends on who served them, which page it went on,
                        and whether the book came back that evening.
                    </p>
                    <p class="mt-4 border-t border-gray-100 pt-4 text-sm font-semibold text-brand-800">
                        One running balance per customer, printed on every receipt.
                    </p>
                </article>

                <article class="soft-glow rounded-2xl border border-gray-200 bg-white p-6">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-lg font-bold text-brand-700" aria-hidden="true">◆</div>
                    <h3 class="mt-5 text-lg font-bold text-ink-900">A day you cannot explain</h3>
                    <p class="mt-3 leading-7 text-gray-600">
                        Takings counted, expenses guessed, and no way to say which counter or
                        which product actually made money.
                    </p>
                    <p class="mt-4 border-t border-gray-100 pt-4 text-sm font-semibold text-brand-800">
                        Sales, purchases, expenses and profit — per outlet, per period.
                    </p>
                </article>
            </div>
        </div>
    </section>

    <!-- Features ======================================================== -->
    <section id="features" class="bg-white">
        <div class="mx-auto max-w-7xl px-5 py-16 sm:py-20 lg:px-8 lg:py-24">
            <div class="grid gap-8 lg:grid-cols-[.9fr_1.1fr] lg:items-end">
                <div>
                    <p class="eyebrow text-[11px] font-bold uppercase text-brand-700">One system, every job</p>
                    <h2 class="mt-4 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">
                        Everything the counter actually needs.
                    </h2>
                </div>
                <p class="text-[17px] leading-8 text-gray-600">
                    <?php echo $brand . ' was built in real shops, one screen at a time — the till, the store room, the credit book, the supplier and the month-end question. Nothing here is a demo feature; each one is somebody\'s daily job.'; ?>
                </p>
            </div>

            <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <?php
                $features = array(
                    array('Counter selling', 'Search or scan a product, hold a bill, take cash or transfer — or send the whole sale to the customer’s credit.', 'Sale · hold · receipt'),
                    array('Stock that counts itself', 'Every sale deducts stock. Stock take, low stock, out of stock and expiry alerts keep the store room honest.', 'Inventory'),
                    array('Customer credit ledger', 'Credit sales and repayments in one running balance per customer, with a receipt that shows what is still owed.', 'Debit · credit'),
                    array('Purchases &amp; suppliers', 'Raise a purchase order, receive it into stock, return what arrived damaged, and see what each supplier is owed.', 'Purchase orders'),
                    array('Expenses', 'Rent, fuel, repairs, staff — recorded under your own categories, so “profit” means something.', 'Costs'),
                    array('Profit &amp; loss', 'Sales minus cost minus expenses, per outlet and per period, without opening a spreadsheet.', 'Reports'),
                    array('Barcodes &amp; labels', 'Print barcodes, shelf price tags and the full price list straight from the product list, and give every product a photo.', 'Printing'),
                    array('Multi-outlet', 'Choose the outlet when you sign in; sales, stock and staff stay with the branch they belong to.', 'Branches'),
                    array('Roles &amp; staff', 'Cashiers sell, managers approve, owners see margins. Each person gets the screen their job needs.', 'Permissions'),
                    array('Linked branches', 'Link a branch as its own business — its own books, products and staff — then move stock between branches or supply it from head office.', 'Branch network'),
                    array('A day you can verify', 'Close the day into a PDF on your letterhead. Every printed copy carries a signed QR code that opens a verification page.', 'Daily report'),
                    array('Alerts that find you', 'Low-stock, high-expense and end-of-day alerts land in a bell and a notification feed you can open from any screen.', 'Notifications'),
                );
                ?>
                <?php foreach ($features as $f): ?>
                    <article class="group rounded-2xl border border-gray-200 bg-white p-6 transition hover:border-brand-200 hover:bg-brand-50/40">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-brand-700"><?php echo $f[2]; ?></p>
                        <h3 class="mt-3 text-base font-bold text-ink-900"><?php echo $f[0]; ?></h3>
                        <p class="mt-2 text-sm leading-6 text-gray-600"><?php echo $f[1]; ?></p>
                    </article>
                <?php endforeach; ?>
            </div>

            <p class="mt-6 text-sm leading-6 text-gray-500">
                Also inside: return orders, gift cards, held bills, a supplier ledger, expense orders,
                restaurant running-cost sheets and an optional online storefront for your customers.
            </p>
        </div>
    </section>

    <!-- How it works ==================================================== -->
    <section id="how-it-works" class="bg-ink-950 text-white">
        <div class="mx-auto max-w-7xl px-5 py-16 sm:py-20 lg:px-8 lg:py-24">
            <div class="max-w-3xl">
                <p class="eyebrow text-[11px] font-bold uppercase text-brand-300">How it works</p>
                <h2 class="mt-4 text-3xl font-bold tracking-tight sm:text-4xl">
                    From an empty screen to a closed day, in four moves.
                </h2>
                <p class="mt-5 text-[17px] leading-8 text-white/70">
                    You do not need a consultant to start. Load your products, sell the first
                    receipt, and the rest of the system fills itself in as you trade.
                </p>
            </div>

            <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <?php
                $steps = array(
                    array('01', 'Set up your shop', 'Business name, logo, currency, tax and the colour you want to see every day. Add products with purchase, wholesale and retail prices.', 'Business profile'),
                    array('02', 'Sell at the counter', 'Scan or search, pick retail or wholesale, take the payment — or post the sale to the customer’s credit in one tap.', 'The till'),
                    array('03', 'Collect what you are owed', 'Receive a payment from any customer and print a receipt that answers the only question that matters: how much is left?', 'Credit ledger'),
                    array('04', 'Close the day', 'Sales, cash, credit, expenses and profit for the day — per outlet, per cashier — printed as a PDF on your letterhead with a QR code that verifies it, before you switch off the light.', 'Reports'),
                );
                ?>
                <?php foreach ($steps as $s): ?>
                    <article class="relative rounded-2xl border border-white/10 bg-white/[.06] p-5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-bold text-brand-300"><?php echo $s[0]; ?></span>
                            <span class="rounded-full border border-white/15 px-2 py-1 text-[9px] font-semibold uppercase tracking-wide text-white/60"><?php echo $s[3]; ?></span>
                        </div>
                        <h3 class="mt-7 text-base font-bold"><?php echo $s[1]; ?></h3>
                        <p class="mt-2.5 text-sm leading-6 text-white/65"><?php echo $s[2]; ?></p>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="mt-10 grid gap-5 border-t border-white/10 pt-8 sm:grid-cols-3">
                <div>
                    <p class="text-sm font-bold text-brand-300">For the owner</p>
                    <p class="mt-2 text-sm leading-6 text-white/65">Profit per outlet, what is owed to you and what you owe — without phoning the shop to ask.</p>
                </div>
                <div>
                    <p class="text-sm font-bold text-brand-300">For the cashier</p>
                    <p class="mt-2 text-sm leading-6 text-white/65">A fast till with the customer's name on the credit button, so the right person is charged.</p>
                </div>
                <div>
                    <p class="text-sm font-bold text-brand-300">For the customer</p>
                    <p class="mt-2 text-sm leading-6 text-white/65">A printed receipt that states the amount paid and the balance remaining, every time.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- The differentiator: customer credit ============================= -->
    <section id="credit" class="bg-white">
        <div class="mx-auto max-w-7xl px-5 py-16 sm:py-20 lg:px-8 lg:py-24">
            <div class="grid gap-12 lg:grid-cols-2 lg:items-center lg:gap-16">
                <div>
                    <p class="eyebrow text-[11px] font-bold uppercase text-brand-700">The part most systems get wrong</p>
                    <h2 class="mt-4 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">
                        Credit is not a debt note. It is one balance, kept honestly.
                    </h2>
                    <p class="mt-5 text-[17px] leading-8 text-gray-600">
                        <?php echo 'Shops rarely lose money because they gave credit. They lose it because the record of it scattered — a page in a book, a note in a phone, a memory of who promised what. ' . $brand . ' keeps one ledger per customer: every credit sale adds to it, every payment reduces it, and the receipt says the rest out loud.'; ?>
                    </p>

                    <ul class="mt-8 space-y-4">
                        <li class="flex gap-3">
                            <span class="mt-0.5 text-brand-600" aria-hidden="true">✓</span>
                            <span class="text-sm leading-6 text-gray-700"><b class="text-ink-900">One balance per customer.</b> Credit sales and repayments in a single running total, not a pile of invoices to reconcile.</span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-0.5 text-brand-600" aria-hidden="true">✓</span>
                            <span class="text-sm leading-6 text-gray-700"><b class="text-ink-900">A receipt that answers the question.</b> Amount paid now, and the outstanding balance underneath — printed, not remembered.</span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-0.5 text-brand-600" aria-hidden="true">✓</span>
                            <span class="text-sm leading-6 text-gray-700"><b class="text-ink-900">A statement you can hand over.</b> Print a customer's full history the moment they ask for it.</span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-0.5 text-brand-600" aria-hidden="true">✓</span>
                            <span class="text-sm leading-6 text-gray-700"><b class="text-ink-900">Repayments today.</b> See who paid, who is still owing and who has gone quiet — before it becomes a loss.</span>
                        </li>
                    </ul>

                    <a href="<?php echo $demo_url; ?>" class="mt-9 inline-flex min-h-11 items-center gap-2 text-sm font-bold text-brand-800 transition hover:text-brand-600">
                        See the ledger in the live demo <span aria-hidden="true">→</span>
                    </a>
                </div>

                <!-- Receipt mock: mirrors views/print_ledger_receipt.php -->
                <div class="relative mx-auto w-full max-w-sm">
                    <div class="absolute -inset-4 -z-10 rounded-[1.5rem] bg-brand-50" aria-hidden="true"></div>
                    <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-xl shadow-brand-900/10">
                        <div class="text-center">
                            <p class="text-sm font-bold tracking-tight text-ink-900">Demo Store</p>
                            <p class="mt-1 text-[9px] font-semibold uppercase tracking-[0.3em] text-gray-500">Payment receipt</p>
                        </div>
                        <div class="my-3 border-t border-dashed border-gray-300"></div>

                        <dl class="space-y-1.5 text-[11px]">
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Receipt no</dt><dd class="font-semibold text-gray-900">RC-10482</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Date</dt><dd class="font-semibold text-gray-900">05 Dec <?php echo $year; ?>, 10:42 AM</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Received from</dt><dd class="text-end font-semibold text-gray-900">Mama Ngozi</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Method</dt><dd class="font-semibold text-gray-900">Transfer</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Received by</dt><dd class="font-semibold text-gray-900">Ada</dd></div>
                        </dl>

                        <div class="mt-3 rounded-lg bg-gray-50 px-3 py-2">
                            <div class="flex items-end justify-between gap-3">
                                <span class="text-[10px] font-bold uppercase tracking-wide text-gray-500">Amount paid</span>
                                <span class="text-lg font-bold tabular-nums text-ink-900">₦15,000.00</span>
                            </div>
                        </div>

                        <div class="mt-2 rounded-lg border border-dashed border-amber-300 bg-amber-50 px-3 py-2">
                            <div class="flex items-end justify-between gap-3">
                                <span class="text-[10px] font-bold uppercase tracking-wide text-amber-800">Account balance</span>
                                <span class="text-sm font-bold tabular-nums text-amber-900">₦18,400.00</span>
                            </div>
                            <p class="mt-1 text-[10px] font-medium text-amber-700">Still outstanding on this account</p>
                        </div>

                        <p class="mt-3 text-center text-[10px] text-gray-500">Thank you for your payment.</p>

                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <span class="rounded-lg bg-brand-700 px-3 py-2 text-center text-[11px] font-bold text-white">Print</span>
                            <span class="rounded-lg border border-gray-300 px-3 py-2 text-center text-[11px] font-bold text-gray-700">Share</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Multi-outlet ==================================================== -->
    <section class="border-y border-brand-100 bg-brand-50/60">
        <div class="mx-auto grid max-w-7xl gap-10 px-5 py-16 sm:py-20 lg:grid-cols-2 lg:items-center lg:px-8 lg:py-24">
            <div>
                <p class="eyebrow text-[11px] font-bold uppercase text-brand-700">More than one shop</p>
                <h2 class="mt-4 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">
                    One sign-in. Every branch, kept apart.
                </h2>
                <p class="mt-5 text-[17px] leading-8 text-gray-700">
                    Pick the outlet when you sign in and everything that follows belongs to it: the
                    sales, the stock, the cash drawer, the credit book and the staff on duty. A branch
                    that keeps its own books can be linked as its own business — its own database,
                    products and staff — with stock transfers, supply from head office and one
                    combined report for the owner.
                </p>
                <ul class="mt-7 grid gap-2 text-sm text-gray-700 sm:grid-cols-2">
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-700">✓</span>Stock moved per branch</li>
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-700">✓</span>Separate cash and credit per outlet</li>
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-700">✓</span>Branch-level staff and roles</li>
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-700">✓</span>Branches linked as their own business</li>
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-700">✓</span>Stock transfers and supply from head office</li>
                    <li class="flex items-start gap-2"><span class="mt-0.5 text-brand-700">✓</span>One combined report for the owner</li>
                </ul>
            </div>

            <div class="rounded-2xl border border-gray-200 bg-white p-3 shadow-sm sm:p-4">
                <p class="px-2 pb-2 pt-1 text-[10px] font-bold uppercase tracking-wide text-gray-500">Choose an outlet</p>
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-brand-700 px-3 py-3 text-white">
                        <div class="flex items-center gap-3">
                            <span class="grid h-8 w-8 place-items-center rounded-lg bg-white/15 text-[11px] font-bold">MS</span>
                            <div>
                                <p class="text-[12px] font-bold">Main shop</p>
                                <p class="text-[10px] text-white/70">Kano · 4 tills</p>
                            </div>
                        </div>
                        <span class="text-[11px] font-semibold tabular-nums">₦248,500</span>
                    </div>
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-gray-200 px-3 py-3">
                        <div class="flex items-center gap-3">
                            <span class="grid h-8 w-8 place-items-center rounded-lg bg-gray-100 text-[11px] font-bold text-gray-600">MB</span>
                            <div>
                                <p class="text-[12px] font-bold text-ink-900">Market branch</p>
                                <p class="text-[10px] text-gray-500">Kano · 2 tills</p>
                            </div>
                        </div>
                        <span class="text-[11px] font-semibold tabular-nums text-gray-700">₦96,200</span>
                    </div>
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-gray-200 px-3 py-3">
                        <div class="flex items-center gap-3">
                            <span class="grid h-8 w-8 place-items-center rounded-lg bg-gray-100 text-[11px] font-bold text-gray-600">WH</span>
                            <div>
                                <p class="text-[12px] font-bold text-ink-900">Warehouse</p>
                                <p class="text-[10px] text-gray-500">Stock only · no till</p>
                            </div>
                        </div>
                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[9px] font-bold text-emerald-700">Receiving</span>
                    </div>
                </div>
                <p class="mt-3 px-2 pb-1 text-[10px] leading-4 text-gray-500">
                    Today across all outlets: <b class="text-ink-900">₦344,700</b> sold · <b class="text-ink-900">₦84,300</b> on credit
                </p>
            </div>
        </div>
    </section>

    <!-- Shop types ====================================================== -->
    <section id="shop-types" class="bg-white">
        <div class="mx-auto max-w-7xl px-5 py-16 sm:py-20 lg:px-8 lg:py-24">
            <div class="max-w-3xl">
                <p class="eyebrow text-[11px] font-bold uppercase text-brand-700">Your shop type</p>
                <h2 class="mt-4 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">
                    Set up for what you sell — not for what some other shop sells.
                </h2>
                <p class="mt-5 text-[17px] leading-8 text-gray-600">
                    Choose your trade once, in Settings. It only changes what the screens show you:
                    which price fields appear, which alerts matter, which reports open first. Your
                    products and your records never change shape.
                </p>
            </div>

            <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <?php
                $types = array(
                    array('General merchant', 'Every feature, unchanged — the default for a mixed shop.', 'Provisions · household'),
                    array('Pharmacy', 'Expiry and batch visibility, low-stock alerts and purchase returns brought forward.', 'Health'),
                    array('Wholesale &amp; distribution', 'Wholesale price first, customer credit and supplier balances in front.', 'Trade'),
                    array('Restaurant &amp; food', 'Counter-first ordering and a daily running-cost sheet and report, so service never waits for a table plan.', 'Food service'),
                    array('Fashion boutique', 'Flat product entry with barcodes and shelf labels — one item, one price.', 'Retail'),
                    array('Building materials', 'Large-ticket selling with the same simple product entry.', 'Construction'),
                );
                ?>
                <?php foreach ($types as $t): ?>
                    <article class="rounded-2xl border border-gray-200 bg-white p-5">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-brand-700"><?php echo $t[2]; ?></p>
                        <h3 class="mt-2 text-base font-bold text-ink-900"><?php echo $t[0]; ?></h3>
                        <p class="mt-2 text-sm leading-6 text-gray-600"><?php echo $t[1]; ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Questions ======================================================= -->
    <section id="faq" class="bg-gray-50">
        <div class="mx-auto max-w-4xl px-5 py-16 sm:py-20 lg:px-8 lg:py-24">
            <div>
                <p class="eyebrow text-[11px] font-bold uppercase text-brand-700">Before you ask</p>
                <h2 class="mt-4 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">Straight answers.</h2>
            </div>

            <div class="mt-10 divide-y divide-gray-200 border-y border-gray-200">
                <?php
                $faqs = array(
                    array(
                        'Does it stop working when the internet drops?',
                        'No. The counter keeps taking sales offline and sends them once the connection returns. If two devices changed the same record, the difference is shown to you for review instead of being silently overwritten.'
                    ),
                    array(
                        'Can I use it on a phone?',
                        'Yes. It is a web app, so it runs in any modern browser on a phone, tablet or laptop — and it can be installed on the home screen so it opens like the rest of your apps.'
                    ),
                    array(
                        'Is my shop’s data mixed with other shops?',
                        'No. Every business runs in its own database, under its own address, with its own staff accounts. Two shops on the platform never share a table.'
                    ),
                    array(
                        'Can my branches keep their own books?',
                        'Yes. A branch can be its own business on the platform — its own database, products and staff — linked to head office for stock transfers and supply. The owner still gets one combined report.'
                    ),
                    array(
                        'Can a cashier see my profit?',
                        'Only if you give that role the permission. Cashiers get the till; owners get margins, expenses and profit. Roles are yours to define.'
                    ),
                    array(
                        'Do I have to price things differently?',
                        'No. Purchase, wholesale and retail prices are separate fields. You decide which ones your screens show and which one the till starts from.'
                    ),
                    array(
                        'Does it work in French and Arabic?',
                        'Yes — English, French and Arabic, with the Arabic screens laid out right to left. Amounts stay in the format you already use.'
                    ),
                    array(
                        'What does it cost?',
                        'One monthly subscription per shop, agreed before you start; there are no per-sale charges. Every new shop starts with 14 days free — create it here and see for yourself, then tell us the plan size that fits.'
                    ),
                );
                ?>
                <?php foreach ($faqs as $q): ?>
                    <details class="group py-1">
                        <summary class="flex min-h-14 items-center justify-between gap-4 py-4 text-[15px] font-semibold text-ink-900">
                            <?php echo $q[0]; ?>
                            <span class="faq-mark grid h-7 w-7 shrink-0 place-items-center rounded-full border border-gray-300 text-gray-500" aria-hidden="true">+</span>
                        </summary>
                        <p class="pb-5 pe-10 text-sm leading-7 text-gray-600"><?php echo $q[1]; ?></p>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Closing call to action ========================================== -->
    <section class="px-5 pb-16 pt-4 sm:pb-20 lg:px-8 lg:pb-24">
        <div class="mx-auto max-w-7xl overflow-hidden rounded-3xl bg-gradient-to-br from-brand-800 via-brand-900 to-ink-900 px-6 py-12 text-center sm:px-12 lg:py-16">
            <p class="eyebrow text-[11px] font-bold uppercase text-brand-200">Start with today’s sales</p>
            <h2 class="mx-auto mt-4 max-w-2xl text-3xl font-bold tracking-tight text-white sm:text-4xl">
                Give your shop a counter you can actually trust.
            </h2>
            <p class="mx-auto mt-5 max-w-xl text-[15px] leading-7 text-white/75">
                Tell us about your shop and we will set it up with you — products, prices and the
                first receipt — then you take it from there.
            </p>
            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <a href="<?=base_url('signup')?>" class="inline-flex min-h-12 items-center justify-center rounded-lg bg-white px-6 font-bold text-brand-800 transition hover:bg-brand-50">
                    Start free trial
                </a>
                <a href="<?php echo $demo_url; ?>" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-white/30 px-6 font-semibold text-white transition hover:bg-white/10">
                    Open the live demo
                </a>
            </div>
            <p class="mt-6 text-[12px] text-white/50">
                Or call <?php echo $phone; ?> — the same number on every printed receipt.
            </p>
        </div>
    </section>
</main>

<footer class="bg-ink-950 text-white/60">
    <div class="mx-auto max-w-7xl px-5 py-12 lg:px-8">
        <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2 lg:col-span-1">
                <div class="flex items-center gap-2.5 text-white">
                    <img src="<?=base_url()?>assets/img/logo/favicon.svg" alt="" class="h-9 w-9" width="36" height="36">
                    <span class="text-[17px] font-bold tracking-tight"><?php echo $brand; ?></span>
                </div>
                <p class="mt-4 max-w-xs text-sm leading-6">
                    Point of sale, stock and customer credit for growing shops.
                </p>
            </div>

            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-white/40">Product</p>
                <ul class="mt-3 space-y-2 text-sm">
                    <li><a href="#features" class="transition hover:text-white">Features</a></li>
                    <li><a href="#credit" class="transition hover:text-white">Customer credit</a></li>
                    <li><a href="#how-it-works" class="transition hover:text-white">How it works</a></li>
                    <li><a href="#shop-types" class="transition hover:text-white">Shop types</a></li>
                </ul>
            </div>

            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-white/40">Get started</p>
                <ul class="mt-3 space-y-2 text-sm">
                    <li><a href="<?=base_url('signup')?>" class="transition hover:text-white">Start free trial</a></li>
                    <li><a href="<?php echo $demo_url; ?>" class="transition hover:text-white">Live demo</a></li>
                    <li><a href="<?php echo $whatsapp_url; ?>" class="transition hover:text-white">Book a demo</a></li>
                    <li><a href="<?php echo $console_url; ?>" class="transition hover:text-white">Platform sign in</a></li>
                </ul>
            </div>

            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-white/40">Contact</p>
                <ul class="mt-3 space-y-2 text-sm">
                    <li><a href="tel:+2348066620283" class="transition hover:text-white"><?php echo $phone; ?></a></li>
                    <li><a href="<?php echo $whatsapp_url; ?>" class="transition hover:text-white">WhatsApp</a></li>
                    <li class="text-white/40">Kano, Nigeria</li>
                </ul>
            </div>
        </div>

        <div class="mt-10 flex flex-col gap-3 border-t border-white/10 pt-6 text-[12px] sm:flex-row sm:items-center sm:justify-between">
            <p>© <span><?php echo $year; ?></span> <?php echo $brand . '.ng — made for shops that count.'; ?></p>
            <p class="text-white/40"><?php echo $brand . ' is the software. Your shop keeps its own name, logo and prices.'; ?></p>
        </div>
    </div>
</footer>

<noscript>
    <style>#mobile-nav[x-cloak] { display: block !important; }</style>
</noscript>

</body>
</html>

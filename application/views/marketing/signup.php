<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Public signup (stage S6).
 *
 * One screen, six fields, one button. Everything asked for is used by the
 * provisioning step: the name becomes the business, the address becomes its
 * host, the email its administrator, the password its first credential, and the
 * shop type decides which screens open first.
 *
 * @var string $brand
 * @var string $base
 * @var string $port
 * @var string $home_url
 * @var int    $year
 * @var string $phone
 * @var string $whatsapp
 * @var array  $types
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Start your shop &middot; <?php echo $brand; ?></title>
    <meta name="description" content="Create your shop on <?php echo $brand; ?>: point of sale, stock and customer credit. 14 days free, no card required.">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="<?=base_url('signup')?>">
    <link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="<?=base_url()?>assets/img/logo/favicon.svg">
    <link rel="apple-touch-icon" href="<?=base_url()?>apple-touch-icon.png">
    <meta name="theme-color" content="#0A0F1B">

    <?php require __DIR__ . '/_tokens.php'; ?>
    <?php require __DIR__ . '/../includes/error_lang.php'; ?>
    <script defer src="<?=base_url()?>assets/js/kyahi.js"></script>
    <script defer src="<?=base_url()?>assets/js/alpine.min.js"></script>
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased">

<header class="border-b border-white/10 bg-ink-950 text-white">
    <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-3 px-5 lg:px-8">
        <a href="<?php echo $home_url; ?>" class="flex items-center gap-2.5">
            <img src="<?=base_url()?>assets/img/logo/favicon.svg" alt="" class="h-9 w-9" width="36" height="36">
            <span class="text-[17px] font-bold tracking-tight"><?php echo $brand; ?></span>
        </a>
        <a href="<?php echo $home_url; ?>" class="text-sm text-white/70 transition hover:text-white">
            ← Back
        </a>
    </div>
</header>

<main class="mx-auto grid max-w-6xl gap-10 px-5 py-10 lg:grid-cols-[.9fr_1.1fr] lg:gap-16 lg:px-8 lg:py-16">

    <!-- What you get ===================================================== -->
    <div class="lg:pt-4">
        <p class="eyebrow text-[11px] font-bold uppercase tracking-[.18em] text-brand-700">Start free</p>
        <h1 class="mt-4 text-[2rem] font-bold leading-tight tracking-tight sm:text-4xl">
            Your shop, live in minutes.
        </h1>
        <p class="mt-4 text-[17px] leading-8 text-gray-600">
            Tell us the shop's name and the address you want. We create the database, load the
            catalogue structure and sign you in — no installer, no consultant, no card.
        </p>

        <ul class="mt-8 space-y-3 text-sm text-gray-700">
            <li class="flex gap-3">
                <span class="mt-0.5 text-brand-600" aria-hidden="true">✓</span>
                <span><b class="text-ink-900">14 days free.</b> No payment details, no automatic charge when it ends.</span>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 text-brand-600" aria-hidden="true">✓</span>
                <span><b class="text-ink-900">Your own address.</b> <span class="text-gray-500">your-shop.<?php echo $base; ?></span> and your own database.</span>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 text-brand-600" aria-hidden="true">✓</span>
                <span><b class="text-ink-900">Counter, stock and credit.</b> One system from the first receipt.</span>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 text-brand-600" aria-hidden="true">✓</span>
                <span><b class="text-ink-900">Yours to keep.</b> Your products, customers and sales stay yours — export them any time.</span>
            </li>
        </ul>

        <div class="mt-8 rounded-xl border border-gray-200 bg-white p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Need help?</p>
            <p class="mt-1 text-sm leading-6 text-gray-600">
                WhatsApp <a href="<?php echo $whatsapp; ?>" class="font-semibold text-brand-800 hover:underline"><?php echo $phone; ?></a>
                — the same number printed on every receipt.
            </p>
        </div>
    </div>

    <!-- The form ========================================================= -->
    <div x-data="signupForm()" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-7">

        <h2 class="text-lg font-bold text-ink-900">Create your shop</h2>
        <p class="mt-1 text-sm text-gray-500">All fields are required except the shop address, which we suggest for you.</p>

        <div x-show="error" x-cloak class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" x-text="error"></div>

        <form class="mt-5 space-y-4" @submit.prevent="submit()">

            <div>
                <label for="business_name" class="mb-1 block text-sm font-medium text-gray-700">Business name</label>
                <input id="business_name" type="text" x-model="form.business_name" @input="suggestKey()"
                       required autocomplete="organization" placeholder="Hilltop Stores"
                       class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
            </div>

            <div>
                <label for="tenant_key" class="mb-1 block text-sm font-medium text-gray-700">Shop address</label>
                <div class="flex items-stretch">
                    <input id="tenant_key" type="text" x-model="form.tenant_key" @input="keyTouched = true"
                           autocomplete="off" spellcheck="false" placeholder="hilltop"
                           class="h-11 min-w-0 flex-1 rounded-l-lg border border-gray-300 px-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                    <span class="inline-flex items-center rounded-r-lg border border-l-0 border-gray-300 bg-gray-50 px-3 text-[12px] text-gray-500">
                        .<?php echo htmlspecialchars($base, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <p class="mt-1 text-[11px] text-gray-400">Lower-case letters, numbers and dashes. This becomes your shop's web address.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="owner_name" class="mb-1 block text-sm font-medium text-gray-700">Your name</label>
                    <input id="owner_name" type="text" x-model="form.owner_name" autocomplete="name" placeholder="Ada Okafor"
                           class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
                <div>
                    <label for="phone" class="mb-1 block text-sm font-medium text-gray-700">Phone</label>
                    <input id="phone" type="tel" x-model="form.phone" required autocomplete="tel" placeholder="0806 662 0283"
                           class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
            </div>

            <div>
                <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email (your sign-in name)</label>
                <input id="email" type="email" x-model="form.email" required autocomplete="email" placeholder="you@shop.com"
                       class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
            </div>

            <div>
                <label for="business_type" class="mb-1 block text-sm font-medium text-gray-700">What do you sell?</label>
                <select id="business_type" x-model="form.business_type"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                    <?php foreach ($types as $value => $label): ?>
                        <option value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="mt-1 text-[11px] text-gray-400">This only changes which screens open first. You can change it in Settings.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="password" class="mb-1 block text-sm font-medium text-gray-700">Password</label>
                    <input id="password" type="password" x-model="form.password" required minlength="6"
                           autocomplete="new-password" placeholder="At least 6 characters"
                           class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
                <div>
                    <label for="password_confirm" class="mb-1 block text-sm font-medium text-gray-700">Repeat password</label>
                    <input id="password_confirm" type="password" x-model="form.password_confirm" required minlength="6"
                           autocomplete="new-password" placeholder="Same again"
                           class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20">
                </div>
            </div>

            <!-- Honeypot: hidden from people, filled by bots. -->
            <div class="hidden" aria-hidden="true">
                <label for="website">Website</label>
                <input id="website" type="text" x-model="form.website" tabindex="-1" autocomplete="off">
            </div>

            <button type="submit" :disabled="busy"
                    class="inline-flex h-12 w-full items-center justify-center rounded-lg bg-brand-700 text-[15px] font-bold text-white transition hover:bg-brand-800 disabled:opacity-60">
                <span x-show="!busy">Create my shop</span>
                <span x-show="busy" x-cloak>Creating your shop…</span>
            </button>

            <p class="text-center text-[11px] leading-5 text-gray-400">
                By creating a shop you agree to be contacted about your trial.
                No card, no automatic charge.
            </p>
        </form>
    </div>
</main>

<footer class="border-t border-gray-200 bg-white">
    <div class="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-6 text-[12px] text-gray-500 sm:flex-row sm:items-center sm:justify-between lg:px-8">
        <p>© <?php echo $year; ?> <?php echo $brand; ?>.ng</p>
        <p><a href="<?php echo $home_url; ?>" class="hover:text-gray-800">Home</a></p>
    </div>
</footer>

<script>
    function signupForm() {
        return {
            busy: false,
            error: '',
            keyTouched: false,

            form: {
                business_name: '',
                tenant_key: '',
                owner_name: '',
                phone: '',
                email: '',
                business_type: 'general_merchant',
                password: '',
                password_confirm: '',
                website: ''
            },

            suggestKey: function () {
                if (this.keyTouched) {
                    return;
                }

                this.form.tenant_key = this.form.business_name
                    .toLowerCase()
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '')
                    .slice(0, 26);
            },

            submit: async function () {
                if (this.busy) {
                    return;
                }

                this.error = '';

                if (this.form.password !== this.form.password_confirm) {
                    this.error = 'The two passwords do not match.';
                    return;
                }

                this.busy = true;

                try {
                    const data = await Kyahi.postJSON('<?php echo base_url('signup/submit'); ?>', this.form);

                    if (data.success && data.redirect) {
                        window.location = data.redirect;
                        return;
                    }

                    this.error = data.message || Kyahi.msg('unknown');
                } catch (e) {
                    this.error = 'The request failed. Check your connection and try again.';
                } finally {
                    this.busy = false;
                }
            }
        };
    }
</script>

</body>
</html>

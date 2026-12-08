<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * "Your shop is being prepared" (stage S6).
 *
 * Reached straight after signup. When provisioning finished inline the shop is
 * already live and this page says so; when it did not, the page polls
 * signup/status until the worker finishes, so the visitor never has to guess
 * whether to refresh or give up.
 *
 * @var string      $brand
 * @var string      $base
 * @var string      $home_url
 * @var int         $year
 * @var string      $phone
 * @var string      $whatsapp
 * @var object|null $tenant
 * @var string      $key
 * @var string      $host
 * @var string      $state  requested | provisioning | active | failed | unknown
 */
$live = ($state === 'active');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $live ? 'Your shop is ready' : 'Preparing your shop'; ?> &middot; <?php echo $brand; ?></title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="<?=base_url()?>assets/img/logo/favicon.svg">
    <link rel="apple-touch-icon" href="<?=base_url()?>apple-touch-icon.png">
    <meta name="theme-color" content="#0A0F1B">

    <?php require __DIR__ . '/_tokens.php'; ?>
    <script defer src="<?=base_url()?>assets/js/kyahi.js"></script>
    <script defer src="<?=base_url()?>assets/js/alpine.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased">

<header class="border-b border-white/10 bg-ink-950 text-white">
    <div class="mx-auto flex h-16 max-w-4xl items-center justify-between gap-3 px-5 lg:px-8">
        <a href="<?php echo $home_url; ?>" class="flex items-center gap-2.5">
            <img src="<?=base_url()?>assets/img/logo/favicon.svg" alt="" class="h-9 w-9" width="36" height="36">
            <span class="text-[17px] font-bold tracking-tight"><?php echo $brand; ?></span>
        </a>
        <span class="text-[11px] font-semibold uppercase tracking-[.18em] text-brand-300">New shop</span>
    </div>
</header>

<main class="mx-auto max-w-2xl px-5 py-12 lg:px-8 lg:py-16"
      x-data="signupStatus('<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>', '<?php echo $live ? 'active' : htmlspecialchars($state, ENT_QUOTES, 'UTF-8'); ?>')">

    <?php if ($key === ''): ?>
        <!-- Someone opened this page directly. -->
        <div class="rounded-2xl border border-gray-200 bg-white p-6 text-center">
            <h1 class="text-xl font-bold text-ink-900">Nothing to show here</h1>
            <p class="mt-2 text-sm leading-6 text-gray-600">
                This page shows a shop while it is being created. Start from the form.
            </p>
            <a href="<?=base_url('signup')?>" class="mt-5 inline-flex min-h-11 items-center rounded-lg bg-brand-700 px-5 text-sm font-bold text-white hover:bg-brand-800">
                Create your shop
            </a>
        </div>

    <?php else: ?>

        <div class="text-center">
            <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl transition-colors"
                 :class="state === 'active' ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600'">
                <template x-if="state === 'active'">
                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m5 13 4 4L19 7"/>
                    </svg>
                </template>
                <template x-if="state !== 'active'">
                    <svg class="h-7 w-7 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                        <path d="M21 12a9 9 0 1 1-6.219-8.56"/>
                    </svg>
                </template>
            </div>

            <h1 class="mt-5 text-2xl font-bold tracking-tight text-ink-900 sm:text-3xl"
                x-text="state === 'active' ? 'Your shop is ready.' : 'We are preparing your shop…'"></h1>

            <p class="mx-auto mt-3 max-w-md text-[15px] leading-7 text-gray-600"
               x-text="state === 'active'
                    ? 'Sign in with the email and password you chose. Your catalogue starts empty — add your first product and sell.'
                    : 'Creating the database, loading the catalogue structure and setting up your administrator. This usually takes a few seconds.'"></p>
        </div>

        <!-- The address -------------------------------------------------- -->
        <div class="mt-8 rounded-2xl border border-gray-200 bg-white p-5">
            <p class="text-[11px] font-bold uppercase tracking-wide text-gray-400">Your shop address</p>
            <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center">
                <code class="min-w-0 flex-1 truncate rounded-lg bg-gray-50 px-3 py-2.5 text-[13px] text-gray-800">
                    <span x-text="host"><?php echo htmlspecialchars((string) $host, ENT_QUOTES, 'UTF-8'); ?></span>
                </code>
                <button type="button" @click="copy()"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                </button>
            </div>

            <p class="mt-3 text-[12px] leading-5 text-gray-500">
                Bookmark it. This is where you and your staff sign in — there is no shared login page.
            </p>
        </div>

        <!-- Next steps --------------------------------------------------- -->
        <div class="mt-4 rounded-2xl border border-gray-200 bg-white p-5">
            <p class="text-sm font-bold text-ink-900">What happens next</p>
            <ol class="mt-3 space-y-2 text-[13px] leading-6 text-gray-600">
                <li class="flex gap-2"><span class="text-brand-600">1.</span> Add your first products — name, purchase price, retail price.</li>
                <li class="flex gap-2"><span class="text-brand-600">2.</span> Sell at the counter and print a receipt.</li>
                <li class="flex gap-2"><span class="text-brand-600">3.</span> Give credit to a customer and watch one balance stay correct.</li>
            </ol>
        </div>

        <div class="mt-6 flex flex-col gap-3 sm:flex-row">
            <a :href="shopUrl" x-show="state === 'active'" x-cloak
               class="inline-flex min-h-12 flex-1 items-center justify-center rounded-lg bg-brand-700 px-6 font-bold text-white transition hover:bg-brand-800">
                Open my shop →
            </a>
            <a href="<?php echo $whatsapp; ?>"
               class="inline-flex min-h-12 flex-1 items-center justify-center rounded-lg border border-gray-300 px-6 font-semibold text-gray-700 transition hover:bg-gray-50">
                WhatsApp us
            </a>
        </div>

        <p class="mt-6 text-center text-[12px] text-gray-400">
            <span x-show="state !== 'active'">Waiting for your shop to finish…</span>
            <span x-show="state === 'active'" x-cloak>Signed in on this device? Go to the address above.</span>
        </p>

        <p x-show="reason" x-cloak class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-center text-[12px] text-amber-800" x-text="reason"></p>
    <?php endif; ?>
</main>

<footer class="border-t border-gray-200 bg-white">
    <div class="mx-auto flex max-w-4xl flex-col gap-2 px-5 py-6 text-[12px] text-gray-500 sm:flex-row sm:items-center sm:justify-between lg:px-8">
        <p>© <?php echo $year; ?> <?php echo $brand; ?>.ng</p>
        <p>Call <?php echo $phone; ?></p>
    </div>
</footer>

<script>
    function signupStatus(key, initial) {
        return {
            key: key,
            state: initial,
            host: <?php echo json_encode((string) $host); ?>,
            reason: '',
            copied: false,
            timer: null,

            get shopUrl() {
                return this.host ? ('<?php echo $scheme; ?>://' + this.host + '<?php echo $port; ?>/') : '#';
            },

            init: function () {
                if (!this.key || this.state === 'active' || this.state === 'failed') {
                    return;
                }

                this.timer = setInterval(this.check.bind(this), 4000);
            },

            check: async function () {
                try {
                    const data = await Kyahi.postJSON('<?php echo base_url('signup/status'); ?>?key=' + encodeURIComponent(this.key), {});

                    if (!data || !data.success || !data.data) {
                        return;
                    }

                    this.state  = data.data.state;
                    this.host   = data.data.host || this.host;
                    this.reason = data.data.reason || '';

                    if (this.state === 'active' || this.state === 'failed') {
                        clearInterval(this.timer);
                    }
                } catch (e) {
                    // A polling failure is not an error worth showing; try again.
                }
            },

            copy: async function () {
                try {
                    await navigator.clipboard.writeText(this.host);
                    this.copied = true;
                    setTimeout(() => { this.copied = false; }, 2000);
                } catch (e) {
                    this.copied = false;
                }
            }
        };
    }
</script>

</body>
</html>

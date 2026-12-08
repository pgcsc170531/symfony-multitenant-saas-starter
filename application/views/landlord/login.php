<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Console sign-in &middot; <?php echo APP_BRAND; ?></title>
    <link rel="stylesheet" href="<?php echo base_url('assets/css/tailwind.build.css?v=' . @filemtime(FCPATH.'assets/css/tailwind.build.css')); ?>">
    <style>[x-cloak]{display:none!important}</style>
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-50 px-4 text-gray-900 antialiased">

<div class="w-full max-w-sm" x-data="llLogin()">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#0f766e] text-sm font-bold text-white">S</span>
        <span>
            <span class="block text-sm font-semibold leading-tight"><?php echo APP_BRAND; ?></span>
            <span class="block text-xs text-gray-500">Platform console</span>
        </span>
    </div>

    <form @submit.prevent="submit()" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <h1 class="mb-1 text-lg font-semibold">Sign in</h1>
        <p class="mb-5 text-sm text-gray-500">Operator accounts only. This console is separate from every business login.</p>

        <div class="mb-4">
            <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
            <input id="email" type="email" x-model="email" autocomplete="username" required
                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
        </div>

        <div class="mb-4">
            <label for="password" class="mb-1 block text-sm font-medium text-gray-700">Password</label>
            <input id="password" type="password" x-model="password" autocomplete="current-password" required
                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
        </div>

        <p x-show="error" x-cloak class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" x-text="error"></p>

        <button type="submit" :disabled="busy"
                class="w-full rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">
            <span x-show="!busy">Sign in</span>
            <span x-show="busy" x-cloak>Signing in…</span>
        </button>
    </form>

    <p class="mt-4 text-center text-xs text-gray-400">Every sign-in attempt is recorded in the audit trail.</p>
</div>

<script>
    function llLogin() {
        return {
            email: '',
            password: '',
            busy: false,
            error: '',
            async submit() {
                this.busy = true;
                this.error = '';

                try {
                    const res = await fetch('<?php echo base_url('landlord/login'); ?>', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ email: this.email, password: this.password })
                    });

                    const data = await res.json();

                    if (data.success) {
                        window.location.href = data.redirect || '<?php echo base_url('landlord/dashboard'); ?>';
                        return;
                    }

                    this.error = data.message || 'Sign-in failed.';
                } catch (e) {
                    this.error = 'Could not reach the server. Try again.';
                }

                this.busy = false;
            }
        };
    }
</script>
<script defer src="<?php echo base_url('assets/js/alpine.min.js'); ?>"></script>
</body>
</html>

<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Platform console chrome (landlord tier, stage S4).
 *
 * Tailwind + Alpine, no jQuery and no Bootstrap — same stack as the business
 * app after migration. Neutral greys, white cards, one accent (#0f766e).
 * The client's own logo and name never appear here: this is the software's
 * console, not a business's back office.
 */
$titles = array(
    'dashboard' => 'Overview',
    'tenants'   => 'Businesses',
    'jobs'      => 'Provisioning',
    'plans'     => 'Plans',
    'invoices'  => 'Invoices',
    'claims'    => 'Payment claims',
    'billing'   => 'Billing',
    'audit'     => 'Audit trail',
);
$title = isset($titles[$page]) ? $titles[$page] : 'Console';

$nav = array(
    'dashboard' => array('Overview', 'landlord/dashboard'),
    'tenants'   => array('Businesses', 'landlord/tenants'),
    'jobs'      => array('Provisioning', 'landlord/jobs'),
    'plans'     => array('Plans', 'landlord/plans'),
    'invoices'  => array('Invoices', 'landlord/invoices'),
    'claims'    => array('Payment claims', 'landlord/claims'),
    'billing'   => array('Billing', 'landlord/billing'),
    'audit'     => array('Audit trail', 'landlord/audit'),
);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo APP_BRAND; ?> console</title>
    <link rel="stylesheet" href="<?php echo base_url('assets/css/tailwind.build.css?v=' . @filemtime(FCPATH.'assets/css/tailwind.build.css')); ?>">
    <style>[x-cloak]{display:none!important}</style>
    <meta name="csrf-token" content="<?php echo $this->security->get_csrf_hash(); ?>" />
    <script src="<?=base_url()?>assets/js/csrf.js"></script>
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased"
      x-data="{ navOpen: false }"
      :class="navOpen ? 'overflow-hidden' : ''">
<div class="flex min-h-screen">

    <!-- Sidebar, desktop only -->
    <aside class="hidden w-60 shrink-0 border-r border-gray-200 bg-white lg:block">
        <div class="flex items-center gap-3 px-4 py-4">
            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#0f766e] text-sm font-bold text-white">S</span>
            <span>
                <span class="block text-sm font-semibold leading-tight"><?php echo APP_BRAND; ?></span>
                <span class="block text-xs text-gray-500">Platform console</span>
            </span>
        </div>
        <nav class="px-2 pb-4">
            <?php foreach ($nav as $key => $item): ?>
                <a href="<?php echo base_url($item[1]); ?>"
                   class="mb-1 flex items-center rounded-lg px-3 py-2 text-sm <?php echo ($page === $key)
                        ? 'bg-gray-900 font-medium text-white'
                        : 'text-gray-600 hover:bg-gray-100'; ?>">
                    <?php echo $item[0]; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <!-- Side drawer, phones and tablets: the same menu, off-canvas -->
    <div x-show="navOpen" x-cloak class="fixed inset-0 z-50 lg:hidden">
        <div class="absolute inset-0 bg-gray-900/40"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click="navOpen = false"></div>

        <aside id="console-menu"
               class="absolute inset-y-0 left-0 flex w-64 max-w-[85%] flex-col bg-white shadow-xl"
               x-transition:enter="transition ease-out duration-200"
               x-transition:enter-start="-translate-x-full"
               x-transition:enter-end="translate-x-0"
               x-transition:leave="transition ease-in duration-150"
               x-transition:leave-start="translate-x-0"
               x-transition:leave-end="-translate-x-full"
               @keydown.escape.window="navOpen = false">
            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-4">
                <div class="flex items-center gap-3">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#0f766e] text-sm font-bold text-white">S</span>
                    <span>
                        <span class="block text-sm font-semibold leading-tight"><?php echo APP_BRAND; ?></span>
                        <span class="block text-xs text-gray-500">Platform console</span>
                    </span>
                </div>
                <button type="button" @click="navOpen = false"
                        class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
                        aria-label="Close menu">&times;</button>
            </div>

            <nav class="flex-1 overflow-y-auto px-2 py-3">
                <?php foreach ($nav as $key => $item): ?>
                    <a href="<?php echo base_url($item[1]); ?>"
                       @click="navOpen = false"
                       class="mb-1 flex items-center rounded-lg px-3 py-2.5 text-sm <?php echo ($page === $key)
                            ? 'bg-gray-900 font-medium text-white'
                            : 'text-gray-600 hover:bg-gray-100'; ?>">
                        <?php echo $item[0]; ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="border-t border-gray-100 px-4 py-3">
                <p class="truncate text-xs text-gray-500"><?php echo htmlspecialchars($operator->email, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
        </aside>
    </div>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="border-b border-gray-200 bg-white">
            <div class="flex items-center justify-between gap-3 px-4 py-3">
                <div class="flex min-w-0 items-center gap-2">
                    <button type="button" @click="navOpen = true"
                            class="-ml-1 rounded-lg p-2 text-gray-600 hover:bg-gray-100 lg:hidden"
                            aria-label="Open menu" aria-controls="console-menu" :aria-expanded="navOpen ? 'true' : 'false'">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <p class="text-xs uppercase tracking-wide text-gray-400">Platform console</p>
                        <h1 class="truncate text-base font-semibold"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="hidden text-sm text-gray-500 sm:inline"><?php echo htmlspecialchars($operator->email, ENT_QUOTES, 'UTF-8'); ?></span>
                    <a href="<?php echo base_url('landlord/logout'); ?>"
                       class="rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-50">Sign out</a>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-6">

<?php
    $site_lang = isset($site_lang) ? $site_lang : 'english';
    $dir = (isset($dir) && $dir === 'rtl') ? 'rtl' : 'ltr';
    $title = isset($site_name) ? $site_name : 'Online Store';
    $current = isset($current) ? $current : '';

    // Mobile drawer: the side and the inner border follow the writing direction,
    // so Arabic (RTL) slides in from the right. Kept explicit instead of relying
    // on logical utilities, which vary between Tailwind builds.
    $drawer_side = ($dir === 'rtl') ? 'right-0' : 'left-0';
    $drawer_edge = ($dir === 'rtl') ? 'border-l' : 'border-r';
?>
<!DOCTYPE html>
<html lang="<?php echo $site_lang; ?>" dir="<?php echo $dir; ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo APP_BRAND; ?></title>

	<!-- Application icons: the Salepoint S (tools/make-icons.ps1). The store name is
	     on screen in the header; the tab carries the software brand. -->
	<link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.svg" type="image/svg+xml" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.png" type="image/png" sizes="64x64" />
	<link rel="apple-touch-icon" href="<?=base_url()?>apple-touch-icon.png" />

	<?php require __DIR__ . '/../../includes/pwa.php'; ?>
	<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
	<style>[x-cloak]{display:none!important}</style>

	<?php require __DIR__ . '/../../includes/error_lang.php'; ?>
	<script defer src="<?=base_url()?>assets/js/kyahi.js"></script>
	<script defer src="<?=base_url()?>assets/js/alpine.min.js"></script>
    <meta name="csrf-token" content="<?php echo $this->security->get_csrf_hash(); ?>" />
    <script src="<?=base_url()?>assets/js/csrf.js?v=<?php echo @filemtime(FCPATH.'assets/js/csrf.js'); ?>"></script>
</head>

<body class="min-h-screen bg-gray-50 text-gray-800 antialiased">
	<div class="flex min-h-screen" x-data="{ nav: false }" @keydown.escape.window="nav = false">

		<!-- Backdrop: phones only, closes the drawer -->
		<div x-show="nav" x-cloak x-transition.opacity.duration.200ms @click="nav = false"
			class="fixed inset-0 z-30 bg-black/50 md:hidden"></div>

		<!--
		  Phones  : fixed off-canvas drawer, toggled by the hamburger in the header.
		  md+     : back to a normal static column (md:static + md:block always win).
		-->
		<aside
			class="fixed inset-y-0 <?php echo $drawer_side; ?> z-40 w-64 max-w-[82vw] overflow-y-auto <?php echo $drawer_edge; ?> border-gray-200 bg-white md:static md:z-auto md:w-56 md:max-w-none md:shrink-0"
			:class="nav ? 'block' : 'hidden md:block'">
			<div class="flex items-start justify-between gap-2 border-b border-gray-100 px-4 py-4">
				<div>
					<a href="<?=base_url()?>shopadmin" class="text-sm font-semibold text-gray-900"><?php echo $title; ?></a>
					<p class="mt-0.5 text-xs text-gray-500">Online Store Admin</p>
				</div>
				<button type="button" @click="nav = false" aria-label="Close menu"
					class="rounded p-1 text-lg leading-none text-gray-400 hover:text-gray-700 md:hidden">&times;</button>
			</div>
			<nav class="p-2 text-sm">
				<a href="<?=base_url()?>dashboard" @click="nav = false" class="block rounded-lg px-3 py-2.5 text-gray-600 hover:bg-gray-100 md:py-2">Back to POS</a>
				<a href="<?=base_url()?>shopadmin" @click="nav = false" class="block rounded-lg px-3 py-2.5 <?php echo ($current === 'orders') ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'; ?> md:py-2">Incoming orders</a>
				<a href="<?=base_url()?>shopadmin/payments" @click="nav = false" class="block rounded-lg px-3 py-2.5 <?php echo ($current === 'payments') ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'; ?> md:py-2">Payments</a>
				<a href="<?=base_url()?>shopadmin/access_requests" @click="nav = false" class="block rounded-lg px-3 py-2.5 <?php echo ($current === 'access') ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'; ?> md:py-2">Access requests</a>
				<a href="<?=base_url()?>shopadmin/customers" @click="nav = false" class="block rounded-lg px-3 py-2.5 <?php echo ($current === 'customers') ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'; ?> md:py-2">Store customers</a>
				<a href="<?=base_url()?>shopadmin/shipping" @click="nav = false" class="block rounded-lg px-3 py-2.5 <?php echo ($current === 'shipping') ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'; ?> md:py-2">Shipping</a>
			</nav>
		</aside>

		<div class="flex min-w-0 flex-1 flex-col">
			<header class="sticky top-0 z-20 flex flex-wrap items-center justify-between gap-x-2 gap-y-1.5 border-b border-gray-200 bg-white px-3 py-2.5 md:px-6 md:py-3">
				<div class="flex items-center gap-2">
					<!-- Hamburger: phones only -->
					<button type="button" @click="nav = !nav" aria-label="Menu"
						class="rounded-lg border border-gray-300 p-2 text-gray-700 hover:bg-gray-50 md:hidden">
						<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
							<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
						</svg>
					</button>
					<p class="text-xs text-gray-500 md:text-sm"><?php echo date('Y-m-d H:i'); ?></p>
				</div>
				<div class="flex items-center gap-2 md:gap-3">
					<div class="flex items-center gap-0.5 rounded-lg border border-gray-200 p-0.5 text-xs md:gap-1 md:p-1">
						<a href="<?=base_url()?>langSwitch/switchLanguage/english" class="rounded px-1.5 py-1 <?php echo ($site_lang === 'english') ? 'bg-gray-900 text-white' : 'text-gray-600'; ?>">EN</a>
						<a href="<?=base_url()?>langSwitch/switchLanguage/french" class="rounded px-1.5 py-1 <?php echo ($site_lang === 'french') ? 'bg-gray-900 text-white' : 'text-gray-600'; ?>">FR</a>
						<a href="<?=base_url()?>langSwitch/switchLanguage/arabic" class="rounded px-1.5 py-1 <?php echo ($site_lang === 'arabic') ? 'bg-gray-900 text-white' : 'text-gray-600'; ?>">AR</a>
					</div>
					<a href="<?=base_url()?>auth/logout" class="text-xs text-gray-500 hover:text-gray-800 md:text-sm">Logout</a>
				</div>
			</header>

			<main class="min-w-0 flex-1 p-3 md:p-6">

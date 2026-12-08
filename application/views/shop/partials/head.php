<?php
    $site_lang = isset($site_lang) ? $site_lang : 'english';
    $dir = (isset($dir) && $dir === 'rtl') ? 'rtl' : 'ltr';
    $title = isset($site_name) ? $site_name : 'Online Store';
    $is_customer = function_exists('shop_customer_logged_in') && shop_customer_logged_in();
    $is_login_page = (isset($this->router) && $this->router->method === 'login');
?>
<!DOCTYPE html>
<html lang="<?php echo $site_lang; ?>" dir="<?php echo $dir; ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<!-- The storefront is the CLIENT's shop, so their name leads and ours follows:
	     it keeps their search listing intact and still puts the software brand in
	     the tab for every shopper. -->
	<title><?php echo $title; ?> — <?php echo APP_BRAND; ?></title>

	<!-- Application icons: the Salepoint S (tools/make-icons.ps1). -->
	<link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.svg" type="image/svg+xml" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.png" type="image/png" sizes="64x64" />
	<link rel="apple-touch-icon" href="<?=base_url()?>apple-touch-icon.png" />
	<meta name="description" content="Online store powered by Salepoint.ng — a product of Mu'ammil Web Services, Katsina. Point of Sale and online store software." />
	<meta name="generator" content="Salepoint.ng" />

	<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
	<style>[x-cloak]{display:none!important}</style>

	<?php require __DIR__ . '/../../includes/error_lang.php'; ?>
	<script defer src="<?=base_url()?>assets/js/kyahi.js"></script>
	<script defer src="<?=base_url()?>assets/js/alpine.min.js"></script>
    <meta name="csrf-token" content="<?php echo $this->security->get_csrf_hash(); ?>" />
    <script src="<?=base_url()?>assets/js/csrf.js?v=<?php echo @filemtime(FCPATH.'assets/js/csrf.js'); ?>"></script>
</head>

<body class="flex min-h-screen flex-col bg-gray-50 text-gray-800 antialiased" style="background-image: url('<?=base_url()?>assets/img/shop_bg.svg'); background-size: cover; background-position: center; background-attachment: fixed;">
	<header class="border-b border-gray-200 bg-white">
		<div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3">
			<a href="<?=base_url()?>shop" class="text-lg font-semibold text-gray-900"><?php echo $title; ?></a>
			<div class="flex items-center gap-2">
				<div class="flex items-center gap-1 rounded-lg border border-gray-200 bg-white p-1 text-xs">
					<a href="<?=base_url()?>langSwitch/switchLanguage/english" class="rounded px-2 py-1 <?php echo ($site_lang === 'english') ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">EN</a>
					<a href="<?=base_url()?>langSwitch/switchLanguage/french" class="rounded px-2 py-1 <?php echo ($site_lang === 'french') ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">FR</a>
					<a href="<?=base_url()?>langSwitch/switchLanguage/arabic" class="rounded px-2 py-1 <?php echo ($site_lang === 'arabic') ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">AR</a>
				</div>

				<a href="<?=base_url()?>admin" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-100">Admin</a>

				<?php if ($is_customer) { ?>
				<div class="relative" x-data="notifBell()" @click.outside="open = false">
					<button type="button" @click="toggle()" class="relative rounded-lg border border-gray-300 px-2.5 py-1.5 text-gray-600 transition hover:bg-gray-100" aria-label="Notifications">
						<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
							<path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
						</svg>
						<span x-show="unread > 0" x-cloak class="absolute -right-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white" x-text="unread"></span>
					</button>

					<div x-show="open" x-cloak class="absolute right-0 z-50 mt-2 w-80 rounded-xl border border-gray-200 bg-white shadow-lg">
						<div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
							<p class="text-sm font-semibold text-gray-900">Notifications</p>
							<button type="button" @click="markRead()" class="text-xs text-gray-500 hover:text-gray-800">Mark all read</button>
						</div>
						<div class="max-h-96 overflow-y-auto">
							<template x-if="notifications.length === 0">
								<p class="px-4 py-6 text-center text-sm text-gray-400">No notifications yet.</p>
							</template>
							<template x-for="n in notifications" :key="n.id">
								<div class="flex items-start gap-3 border-b border-gray-50 px-4 py-3 transition hover:bg-gray-50">
									<a :href="n.order_id ? '<?=base_url()?>shop/order/' + n.order_id : '#'" @click="markOne(n)" class="flex flex-1 items-start gap-3">
										<span class="mt-1 h-2 w-2 shrink-0 rounded-full" :class="n.read ? 'bg-gray-200' : 'bg-blue-500'"></span>
										<div>
											<p class="text-sm text-gray-800" x-text="n.message"></p>
											<p class="mt-0.5 text-xs text-gray-400" x-text="n.created_datetime"></p>
										</div>
									</a>
									<button x-show="!n.read" type="button" @click.stop.prevent="markOne(n)" class="mt-0.5 text-gray-400 transition hover:text-green-600" title="Mark as read">
										<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-4 w-4">
											<path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
										</svg>
									</button>
								</div>
							</template>
						</div>
					</div>
				</div>
				<?php } ?>

				<?php if ($is_customer) { ?>
					<a href="<?=base_url()?>shop/logout" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-100">Logout</a>
				<?php } elseif (!$is_login_page) { ?>
					<a href="<?=base_url()?>shop/login" class="rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-gray-700">Login</a>
				<?php } ?>
			</div>
		</div>
	</header>

	<?php if ($is_customer) { ?>
	<div x-data="notifyPrompt()" x-show="show" x-cloak class="border-b border-gray-200 bg-gray-900 px-4 py-3 text-white">
		<div class="mx-auto flex max-w-6xl flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
			<p class="text-sm"><span class="font-semibold">Get order updates.</span> Allow notifications so we can tell you when your order moves to the next stage.</p>
			<div class="flex gap-2">
				<button type="button" @click="enable()" class="rounded-lg bg-white px-3 py-1.5 text-xs font-medium text-gray-900 hover:bg-gray-100">Enable notifications</button>
				<button type="button" @click="dismiss()" class="rounded-lg border border-gray-500 px-3 py-1.5 text-xs font-medium text-gray-200 hover:bg-gray-800">Not now</button>
			</div>
		</div>
	</div>
	<?php } ?>

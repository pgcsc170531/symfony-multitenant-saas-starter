<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full">
	<h1 class="mb-6 text-2xl font-semibold text-gray-900"><?php echo $lang_business_profile; ?></h1>

	<?php require_once 'includes/alert.php'; ?>

	<div x-data="businessProfile()" class="space-y-5">
		<!-- Quick section navigation: jump straight to the field group you need. -->
		<nav class="flex flex-wrap gap-2">
			<a href="#business-information" class="rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-600 transition hover:border-gray-400 hover:text-gray-900"><?php echo $lang_business_information; ?></a>
			<a href="#business-preferences" class="rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-600 transition hover:border-gray-400 hover:text-gray-900"><?php echo $lang_business_preferences; ?></a>
			<a href="#system-settings" class="rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-600 transition hover:border-gray-400 hover:text-gray-900"><?php echo $lang_system_settings; ?></a>
			<a href="#pos-display" class="rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-600 transition hover:border-gray-400 hover:text-gray-900"><?php echo $lang_pos_display_settings; ?></a>
		</nav>

		<form x-ref="form" action="<?=base_url()?>setting/save_business_profile" method="post" enctype="multipart/form-data" @submit.prevent="submit()"
			class="space-y-5">

			<!-- Business Information -->
			<section id="business-information" class="scroll-mt-6 rounded-xl border border-gray-200 bg-white shadow-sm">
				<div class="flex items-start gap-3 border-b border-gray-100 px-6 py-4">
					<span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600">
						<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5">
							<path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z" />
						</svg>
					</span>
					<div>
						<h2 class="text-base font-semibold text-gray-900"><?php echo $lang_business_information; ?></h2>
						<p class="text-xs text-gray-500"><?php echo $lang_business_information_hint; ?></p>
					</div>
				</div>
				<div class="grid grid-cols-1 gap-4 p-6 md:grid-cols-2">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_business_name; ?></label>
					<input type="text" name="site_name" value="<?php echo $site_name; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>

				<div class="md:col-span-2">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_primary_color; ?></label>
					<div class="flex flex-wrap items-center gap-2">
						<input type="color" name="primary_color" x-model="primary" value="<?php echo htmlspecialchars($primary_color, ENT_QUOTES, 'UTF-8'); ?>"
							class="h-10 w-14 cursor-pointer rounded-lg border border-gray-300 bg-white p-1"
							aria-label="<?php echo htmlspecialchars($lang_primary_color, ENT_QUOTES, 'UTF-8'); ?>">
						<?php foreach (array('#0F766E', '#2563EB', '#059669', '#D97706', '#E11D48', '#7C3AED') as $swatch) { ?>
							<button type="button" @click="primary = '<?php echo $swatch; ?>'"
								class="h-8 w-8 rounded-full ring-1 ring-black/10 transition hover:scale-110"
								style="background-color: <?php echo $swatch; ?>"
								title="<?php echo $swatch; ?>" aria-label="<?php echo $swatch; ?>"></button>
						<?php } ?>
					</div>
					<p class="mt-1 text-xs text-gray-500"><?php echo $lang_primary_color_hint; ?></p>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_business_type; ?></label>
					<select name="business_type"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="general_merchant" <?php if ($business_type == 'general_merchant') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('general_merchant'); ?></option>
						<option value="pharmacy" <?php if ($business_type == 'pharmacy') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('pharmacy'); ?></option>
						<option value="wholesale_distributor" <?php if ($business_type == 'wholesale_distributor') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('wholesale_distributor'); ?></option>
						<option value="restaurant_food" <?php if ($business_type == 'restaurant_food') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('restaurant_food'); ?></option>
						<option value="fashion_boutique" <?php if ($business_type == 'fashion_boutique') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('fashion_boutique'); ?></option>
						<option value="building_materials" <?php if ($business_type == 'building_materials') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('building_materials'); ?></option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_owner_name; ?></label>
					<input type="text" name="owner_name" value="<?php echo $owner_name; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_business_phone; ?></label>
					<input type="text" name="business_phone" value="<?php echo $business_phone; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>

				<div class="md:col-span-2">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_business_address; ?></label>
					<input type="text" name="business_address" value="<?php echo $business_address; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>

				<div class="md:col-span-2">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_logo; ?></label>
					<div class="flex items-center gap-3">
						<input type="file" name="uploadFile" accept=".jpg,.png,.jpeg"
							class="w-full max-w-xs rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none" />
						<?php if (!empty($site_logo)) { ?>
							<img src="<?php echo $this->Constant_model->logo_url($site_logo); ?>" alt="Logo" class="h-16 w-16 rounded-lg border border-gray-200 object-cover" />
						<?php } ?>
					</div>
				</div>
			</div>
			</section>

			<!-- Business Preferences -->
			<section id="business-preferences" class="scroll-mt-6 rounded-xl border border-gray-200 bg-white shadow-sm">
				<div class="flex items-start gap-3 border-b border-gray-100 px-6 py-4">
					<span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600">
						<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5">
							<path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
						</svg>
					</span>
					<div>
						<h2 class="text-base font-semibold text-gray-900"><?php echo $lang_business_preferences; ?></h2>
						<p class="text-xs text-gray-500"><?php echo $lang_business_preferences_hint; ?></p>
					</div>
				</div>
				<div class="grid grid-cols-1 gap-4 p-6 md:grid-cols-2">

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_default_language; ?></label>
					<select name="default_language"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="english" <?php if ($default_language == 'english') { echo 'selected="selected"'; } ?>>English</option>
						<option value="french" <?php if ($default_language == 'french') { echo 'selected="selected"'; } ?>>Français</option>
						<option value="arabic" <?php if ($default_language == 'arabic') { echo 'selected="selected"'; } ?>>العربية</option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_price_model; ?></label>
					<select name="price_model"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="purchase_retail" <?php if ($price_model == 'purchase_retail') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('price_purchase_retail'); ?></option>
						<option value="purchase_retail_adjust" <?php if ($price_model == 'purchase_retail_adjust') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('price_purchase_retail_adjust'); ?></option>
						<option value="purchase_wholesale_retail" <?php if ($price_model == 'purchase_wholesale_retail') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('price_purchase_wholesale_retail'); ?></option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_expiry_tracking; ?></label>
					<select name="expiry_tracking"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="0" <?php if ($expiry_tracking == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
						<option value="1" <?php if ($expiry_tracking == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_auto_product_code; ?></label>
					<select name="auto_product_code"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="0" <?php if ($auto_product_code == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
						<option value="1" <?php if ($auto_product_code == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_show_percentage; ?></label>
					<select name="show_percentage"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="0" <?php if ($show_percentage == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
						<option value="1" <?php if ($show_percentage == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_discount_enabled; ?></label>
					<select name="discount_enabled"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="0" <?php if ($discount_enabled == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
						<option value="1" <?php if ($discount_enabled == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
					</select>
					<p class="mt-1 text-xs text-gray-500"><?php echo $lang_discount_enabled_hint; ?></p>
				</div>

                                <div>
                                        <label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_dashboard_values_hidden; ?></label>
                                        <select name="dashboard_values_hidden"
                                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
                                                <option value="1" <?php if ($values_hidden == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
                                                <option value="0" <?php if ($values_hidden == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
                                        </select>
                                        <p class="mt-1 text-xs text-gray-500"><?php echo $lang_dashboard_values_hidden_hint; ?></p>
                                </div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('collection_sale'); ?></label>
					<select name="collection_sale"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="0" <?php if ($collection_sale == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
						<option value="1" <?php if ($collection_sale == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
					</select>
					<p class="mt-1 text-xs text-gray-500"><?php echo $this->lang->line('collection_sale_hint'); ?></p>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('restaurant_mode'); ?></label>
					<select name="restaurant_mode"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="0" <?php if ($restaurant_mode == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
						<option value="1" <?php if ($restaurant_mode == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
					</select>
					<p class="mt-1 text-xs text-gray-500"><?php echo $this->lang->line('restaurant_mode_hint'); ?></p>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('low_stock_threshold'); ?></label>
					<input type="number" min="0" step="1" name="low_stock_threshold"
						value="<?php echo (int) $low_stock_threshold; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					<p class="mt-1 text-xs text-gray-500"><?php echo $this->lang->line('low_stock_threshold_hint'); ?></p>
				</div>
			</div>
			</section>

			<!-- Offline POS (PWA) -->
			<section id="offline-pos" class="scroll-mt-6 rounded-xl border border-gray-200 bg-white shadow-sm">
				<div class="flex items-start gap-3 border-b border-gray-100 px-6 py-4">
					<span class="mt-0.5 flex h-8 w-8 items-center justify-center rounded-lg bg-gray-100 text-gray-700">⇄</span>
					<div>
						<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('offline_pos'); ?></h2>
						<p class="mt-0.5 text-xs text-gray-500"><?php echo $this->lang->line('offline_pos_section_hint'); ?></p>
					</div>
				</div>
				<div class="grid grid-cols-1 gap-5 px-6 py-5 sm:grid-cols-2">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('pos_always_online'); ?></label>
						<select name="pos_always_online"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="auto" <?php if ($pos_always_online == 'auto') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('pos_always_online_auto'); ?></option>
							<option value="yes" <?php if ($pos_always_online == 'yes') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('pos_always_online_yes'); ?></option>
							<option value="no" <?php if ($pos_always_online == 'no') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('pos_always_online_no'); ?></option>
						</select>
						<p class="mt-1 text-xs text-gray-500"><?php echo $this->lang->line('pos_always_online_hint'); ?></p>
						<?php if (!empty($pos_always_online_active)) { ?>
						<p class="mt-1 text-xs font-medium text-amber-700"><?php echo $this->lang->line('pos_always_online_active'); ?></p>
						<?php } ?>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('offline_pos_enabled'); ?></label>
						<select name="offline_pos_enabled"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="0" <?php if ($offline_pos_enabled == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
							<option value="1" <?php if ($offline_pos_enabled == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
						</select>
						<p class="mt-1 text-xs text-gray-500"><?php echo $this->lang->line('offline_pos_enabled_hint'); ?></p>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('offline_stale_minutes'); ?></label>
						<input type="number" min="1" max="1440" step="1" name="offline_stale_minutes"
							value="<?php echo (int) $offline_stale_minutes; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
						<p class="mt-1 text-xs text-gray-500"><?php echo $this->lang->line('offline_stale_minutes_hint'); ?></p>
					</div>

					<!--
						db_upgrade_039. Fast load and "hold a sale the server never
						saw" are two different things: the first is kept on every
						deployment, the second is only useful when the server is far
						away. Default 'auto' = decide from where the server lives.
					-->
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('pos_offline_sales'); ?></label>
						<select name="pos_offline_sales"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="auto" <?php if ($pos_offline_sales == 'auto') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('pos_offline_sales_auto'); ?></option>
							<option value="yes" <?php if ($pos_offline_sales == 'yes') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('pos_offline_sales_yes'); ?></option>
							<option value="no" <?php if ($pos_offline_sales == 'no') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('pos_offline_sales_no'); ?></option>
						</select>
						<p class="mt-1 text-xs text-gray-500"><?php echo $this->lang->line('pos_offline_sales_hint'); ?></p>
						<p class="mt-1 text-xs font-medium text-gray-700">
							<?php echo $this->lang->line('pos_offline_sales_now'); ?>
							<strong><?php echo !empty($pos_offline_sales_active) ? $this->lang->line('pos_offline_sales_yes') : $this->lang->line('pos_offline_sales_no'); ?></strong>
							<?php if (!empty($pos_local_server)) { ?>
							<span class="text-gray-500">— <?php echo $this->lang->line('pos_offline_sales_local'); ?></span>
							<?php } ?>
						</p>
					</div>
				</div>

				<!--
					The honest caveat: the server cannot know HOW MANY sales are
					waiting on an unreachable till — only which till went quiet.
					Say it here so nobody expects a number that cannot exist.
				-->
				<div class="mx-6 mb-5 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs leading-relaxed text-sky-900">
					<?php echo $this->lang->line('offline_devices_note'); ?>
					<strong><?php echo (int) $offline_stale_minutes; ?> <?php echo $this->lang->line('offline_minutes'); ?></strong>.
					<?php echo $this->lang->line('offline_caveat'); ?>
				</div>

				<?php if (!empty($offline_devices)) { ?>
				<div class="border-t border-gray-100 px-6 py-4">
					<div class="mb-2 flex flex-wrap items-center justify-between gap-2">
						<h3 class="text-sm font-semibold text-gray-900"><?php echo $this->lang->line('offline_devices'); ?></h3>
						<a href="<?=base_url()?>pos/devices" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('offline_manage_devices'); ?></a>
					</div>
					<ul class="space-y-1 text-xs text-gray-600">
						<?php foreach ($offline_devices as $d) { ?>
						<li class="flex flex-wrap items-center gap-x-3">
							<span class="font-medium text-gray-800"><?php echo htmlspecialchars($d->device_label); ?></span>
							<span><?php echo $this->lang->line('offline_last_seen'); ?>: <?php echo $d->last_seen_datetime ? htmlspecialchars($d->last_seen_datetime) : $this->lang->line('never'); ?></span>
							<?php if ((int) $d->pending_count > 0) { ?>
							<span class="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800"><?php echo (int) $d->pending_count; ?> <?php echo $this->lang->line('offline_pending_count'); ?></span>
							<?php } ?>
							<?php if ((int) $d->status === 0) { ?>
							<span class="rounded bg-gray-200 px-2 py-0.5 font-semibold text-gray-600"><?php echo $this->lang->line('offline_device_retired'); ?></span>
							<?php } ?>
						</li>
						<?php } ?>
					</ul>
					<a href="<?=base_url()?>pos/offline_imports" class="mt-3 inline-block text-xs font-medium text-blue-700 hover:underline"><?php echo $this->lang->line('offline_imports'); ?> →</a>
				</div>
				<?php } ?>
			</section>

			<!-- System Settings -->
			<section id="system-settings" class="scroll-mt-6 rounded-xl border border-gray-200 bg-white shadow-sm">
				<div class="flex items-start gap-3 border-b border-gray-100 px-6 py-4">
					<span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600">
						<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5">
							<path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
							<path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
						</svg>
					</span>
					<div>
						<h2 class="text-base font-semibold text-gray-900"><?php echo $lang_system_settings; ?></h2>
						<p class="text-xs text-gray-500"><?php echo $lang_system_settings_hint; ?></p>
					</div>
				</div>
				<div class="grid grid-cols-1 gap-4 p-6 md:grid-cols-2">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_system_timezone; ?></label>
						<select name="timezone"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<?php foreach ($timezones as $tz) { ?>
								<option value="<?php echo $tz->timezone; ?>" <?php if ($tz->timezone == $timezone) { echo 'selected="selected"'; } ?>><?php echo $tz->timezone; ?></option>
							<?php } ?>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pagination_per_page; ?></label>
						<select name="pagination"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<?php foreach (array('10', '20', '50', '100') as $pg) { ?>
								<option value="<?php echo $pg; ?>" <?php if ($pg == $pagination) { echo 'selected="selected"'; } ?>><?php echo $pg; ?></option>
							<?php } ?>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_tax; ?> (%)</label>
						<input type="text" name="tax" value="<?php echo $tax; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_currency; ?></label>
						<select name="currency"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<?php foreach ($currencies as $cur) {
                            $sym = isset($cur->symbol) && $cur->symbol !== '' ? $cur->symbol : $cur->iso; ?>
							<option value="<?php echo $cur->iso; ?>" <?php if ($cur->iso == $currency) { echo 'selected="selected"'; } ?>><?php echo $sym; ?> — <?php echo $cur->name; ?></option>
							<?php } ?>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_system_date_format; ?></label>
						<select name="datetime_format"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<?php
                                $date_formats = array(
                                    'Y-m-d' => 'yyyy-mm-dd', 'Y.m.d' => 'yyyy.mm.dd', 'Y/m/d' => 'yyyy/mm/dd',
                                    'm-d-Y' => 'mm-dd-yyyy', 'm.d.Y' => 'mm.dd.yyyy', 'm/d/Y' => 'mm/dd/yyyy',
                                    'd-m-Y' => 'dd-mm-yyyy', 'd.m.Y' => 'dd.mm.yyyy', 'd/m/Y' => 'dd/mm/yyyy',
                                );
                                foreach ($date_formats as $df => $df_label) {
                                    ?>
								<option value="<?php echo $df; ?>" <?php if ($df == $datetime_format) { echo 'selected="selected"'; } ?>><?php echo $df_label; ?></option>
							<?php } ?>
						</select>
					</div>
				</div>
			</section>

			<!-- POS Display -->
			<section id="pos-display" class="scroll-mt-6 rounded-xl border border-gray-200 bg-white shadow-sm">
				<div class="flex items-start gap-3 border-b border-gray-100 px-6 py-4">
					<span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600">
						<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5">
							<path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25m18 0A2.25 2.25 0 0 0 18.75 3H5.25A2.25 2.25 0 0 0 3 5.25m18 0V12a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 12V5.25" />
						</svg>
					</span>
					<div>
						<h2 class="text-base font-semibold text-gray-900"><?php echo $lang_pos_display_settings; ?></h2>
						<p class="text-xs text-gray-500"><?php echo $lang_pos_display_settings_hint; ?></p>
					</div>
				</div>
				<div class="grid grid-cols-1 gap-4 p-6 md:grid-cols-2">

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pos_display_product; ?></label>
						<select name="display_product"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="1" <?php if ($display_product == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_name; ?></option>
							<option value="2" <?php if ($display_product == '2') { echo 'selected="selected"'; } ?>><?php echo $lang_photo; ?></option>
							<option value="3" <?php if ($display_product == '3') { echo 'selected="selected"'; } ?>><?php echo $lang_both; ?></option>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pos_display_keyboard; ?></label>
						<select name="display_keyboard"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="1" <?php if ($display_keyboard == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
							<option value="0" <?php if ($display_keyboard == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pos_default_customer; ?></label>
						<select name="default_customer_id"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<?php foreach ($customers as $cust) { ?>
								<option value="<?php echo $cust->id; ?>" <?php if ($cust->id == $default_customer_id) { echo 'selected="selected"'; } ?>><?php echo $cust->fullname; ?></option>
							<?php } ?>
						</select>
					</div>
				</div>
			</section>

			<!-- Online Store -->
			<section id="online-store" class="scroll-mt-6 rounded-xl border border-gray-200 bg-white shadow-sm">
				<div class="flex items-start gap-3 border-b border-gray-100 px-6 py-4">
					<span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600">
						<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5">
							<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
						</svg>
					</span>
					<div>
						<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('online_store'); ?></h2>
						<p class="text-xs text-gray-500"><?php echo $this->lang->line('online_store_hint'); ?></p>
					</div>
				</div>
				<div class="grid grid-cols-1 gap-4 p-6 md:grid-cols-2">

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('online_store_enable'); ?></label>
						<select name="ecommerce_enabled"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="0" <?php if ($ecommerce_enabled == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
							<option value="1" <?php if ($ecommerce_enabled == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('online_store_outlet'); ?></label>
						<select name="ecommerce_outlet_id"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="0"><?php echo $this->lang->line('first_active_outlet'); ?></option>
							<?php foreach ($outlets as $out) { ?>
								<option value="<?php echo $out->id; ?>" <?php if ($out->id == $ecommerce_outlet_id) { echo 'selected="selected"'; } ?>><?php echo $out->name; ?></option>
							<?php } ?>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('delivery_fee'); ?></label>
						<input type="text" name="ecommerce_delivery_fee" value="<?php echo $ecommerce_delivery_fee; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('free_delivery_threshold'); ?></label>
						<input type="text" name="ecommerce_free_delivery_threshold" value="<?php echo $ecommerce_free_delivery_threshold; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('low_stock_threshold'); ?></label>
						<input type="text" name="ecommerce_low_stock_threshold" value="<?php echo $ecommerce_low_stock_threshold; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('checkout_stock_policy'); ?></label>
						<select name="ecommerce_checkout_stock_policy"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="block" <?php if ($ecommerce_checkout_stock_policy == 'block') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('checkout_stock_block'); ?></option>
							<option value="allow_backorder" <?php if ($ecommerce_checkout_stock_policy == 'allow_backorder') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('checkout_stock_backorder'); ?></option>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('online_store_show_images'); ?></label>
						<select name="ecommerce_show_images"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="0" <?php if ($ecommerce_show_images == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_no; ?></option>
							<option value="1" <?php if ($ecommerce_show_images == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_yes; ?></option>
						</select>
						<p class="mt-1 text-xs text-gray-400"><?php echo $this->lang->line('online_store_show_images_hint'); ?></p>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('landing_page'); ?></label>
						<select name="ecommerce_landing_page"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="shop" <?php if ($ecommerce_landing_page == 'shop') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('landing_page_shop'); ?></option>
							<option value="customer_login" <?php if ($ecommerce_landing_page == 'customer_login') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('landing_page_customer_login'); ?></option>
							<option value="admin_login" <?php if ($ecommerce_landing_page == 'admin_login') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('landing_page_admin_login'); ?></option>
						</select>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('online_store_price_mode'); ?></label>
						<select name="ecommerce_price_mode"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
							<option value="retail" <?php if ($ecommerce_price_mode == 'retail') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('price_mode_retail'); ?></option>
							<option value="wholesale" <?php if ($ecommerce_price_mode == 'wholesale') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('price_mode_wholesale'); ?></option>
						</select>
						<p class="mt-1 text-xs text-gray-400"><?php echo $this->lang->line('online_store_price_mode_hint'); ?></p>
					</div>

					<div class="md:col-span-2">
						<h3 class="text-sm font-semibold text-gray-900"><?php echo $this->lang->line('payment_guidelines'); ?></h3>
						<p class="text-xs text-gray-500"><?php echo $this->lang->line('payment_guidelines_hint'); ?></p>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('payment_whatsapp_number'); ?></label>
						<input type="text" name="payment_whatsapp_number" value="<?php echo $payment_whatsapp_number; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
						<p class="mt-1 text-xs text-gray-400"><?php echo $this->lang->line('payment_whatsapp_hint'); ?></p>
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('payment_bank_name'); ?></label>
						<input type="text" name="payment_bank_name" value="<?php echo $payment_bank_name; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('payment_account_name'); ?></label>
						<input type="text" name="payment_account_name" value="<?php echo $payment_account_name; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('payment_account_number'); ?></label>
						<input type="text" name="payment_account_number" value="<?php echo $payment_account_number; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					</div>

					<div class="md:col-span-2">
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('welcome_title'); ?></label>
						<input type="text" name="ecommerce_welcome_title" value="<?php echo $ecommerce_welcome_title; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					</div>

					<div class="md:col-span-2">
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('welcome_message'); ?></label>
						<textarea name="ecommerce_welcome_message" rows="3"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400"><?php echo $ecommerce_welcome_message; ?></textarea>
					</div>
				</div>
			</section>

			<div class="flex justify-end">
				<button type="submit" :disabled="loading"
					class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white transition hover:bg-accent-dark disabled:opacity-60">
					<span x-show="!loading"><?php echo $lang_save; ?></span>
					<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
				</button>
			</div>
		</form>
	</div>
</div>

<script>
	function businessProfile() {
		return {
			loading: false,
			primary: '<?php echo htmlspecialchars($primary_color, ENT_QUOTES, 'UTF-8'); ?>',
			async submit() {
				this.loading = true;
				try {
					const form = this.$refs.form;
					const fd = new FormData(form);
					const res = await fetch(form.action, {
						method: 'POST',
						body: fd,
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alertAndGo('success', data.message, data.redirect || '<?=base_url()?>dashboard');
					} else {
						Kyahi.alert('error', data.message);
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.loading = false;
				}
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>

<?php
    $settingResult = $this->db->get_where('site_setting');
    $settingData = $settingResult->row();

    $setting_site_name = $settingData->site_name;
    $setting_timezone = $settingData->timezone;

    date_default_timezone_set("$setting_timezone");

    $site_lang = $this->session->userdata('site_lang');
    if (empty($site_lang)) {
        $site_lang = 'english';
    }
    $dir = ($site_lang === 'arabic') ? 'rtl' : 'ltr';
?>
<!DOCTYPE html>
<html lang="<?php echo $site_lang; ?>" dir="<?php echo $dir; ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo APP_BRAND; ?></title>

	<!-- Application icons: the Salepoint S (tools/make-icons.ps1). The heading below
	     stays the client's business name. -->
	<link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.svg" type="image/svg+xml" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.png" type="image/png" sizes="64x64" />
	<link rel="apple-touch-icon" href="<?=base_url()?>apple-touch-icon.png" />
 <?php require __DIR__ . '/includes/pwa.php'; ?>
	<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
	<?php $primary_color = isset($settingData->primary_color) ? $settingData->primary_color : '#0F766E'; require __DIR__ . '/includes/theme_tokens.php'; ?>
	<style>[x-cloak]{display:none!important}</style>

	<?php require __DIR__ . '/includes/error_lang.php'; ?>
	<script defer src="<?=base_url()?>assets/js/kyahi.js"></script>
	<script defer src="<?=base_url()?>assets/js/alpine.min.js"></script>
    <meta name="csrf-token" content="<?php echo $this->security->get_csrf_hash(); ?>" />
    <script src="<?=base_url()?>assets/js/csrf.js?v=<?php echo @filemtime(FCPATH.'assets/js/csrf.js'); ?>"></script>
</head>

<body class="min-h-screen bg-gray-50 text-gray-800 antialiased">
	<div class="flex min-h-screen flex-col">
		<div class="flex items-center justify-end px-6 pt-6">
			<div class="flex items-center gap-1 rounded-lg border border-gray-200 bg-white p-1 text-sm shadow-sm">
				<a href="<?=base_url()?>langSwitch/switchLanguage/english" class="rounded px-3 py-1.5 <?php echo ($site_lang === 'english') ? 'bg-accent text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">English</a>
				<a href="<?=base_url()?>langSwitch/switchLanguage/french" class="rounded px-3 py-1.5 <?php echo ($site_lang === 'french') ? 'bg-accent text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">Français</a>
				<a href="<?=base_url()?>langSwitch/switchLanguage/arabic" class="rounded px-3 py-1.5 <?php echo ($site_lang === 'arabic') ? 'bg-accent text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">العربية</a>
			</div>
		</div>

		<div class="flex flex-1 items-center justify-center px-4 py-10">
			<div class="w-full max-w-md">
				<div class="rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
					<div class="mb-8 text-center">
						<h1 class="text-xl font-semibold text-gray-900"><?php echo $setting_site_name; ?></h1>
						<p class="mt-1 text-sm text-gray-500"><?php echo $this->lang->line('point_of_sales'); ?></p>
					</div>

					<?php require_once 'includes/alert.php'; ?>

					<div x-data="loginForm()">
						<form action="<?=base_url()?>auth/login" method="post" @submit.prevent="submit()" class="space-y-4">
							<div>
								<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('email'); ?></label>
								<input type="email" name="email" x-model="email" autofocus autocomplete="on" required
									class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
							</div>
							<div>
								<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('password'); ?></label>
								<input type="password" name="password" x-model="password" required autocomplete="off"
									class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
							</div>
							<button type="submit" :disabled="loading"
								class="w-full rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white transition hover:bg-accent-dark disabled:opacity-60">
								<span x-show="!loading"><?php echo $this->lang->line('login'); ?></span>
								<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
							</button>
						</form>
					</div>
				</div>

				<p class="mt-6 text-center text-xs text-gray-400"><span class="inline-flex items-center gap-1.5"><img src="<?=base_url()?>assets/img/logo/favicon.svg" alt="" class="h-4 w-4" />Powered by <?php echo APP_BRAND; ?>.ng | 08066620283</span></p>
			</div>
		</div>
	</div>

	<script>
		function loginForm() {
			return {
				email: '',
				password: '',
				loading: false,
				async submit() {
					this.loading = true;
					try {
						const res = await Kyahi.postJSON('<?=base_url()?>auth/login', {
							email: this.email,
							password: this.password
						});
						if (res.success) {
							window.location.href = res.redirect || '<?=base_url()?>dashboard';
						} else {
							Kyahi.alert('error', res.message || 'Login failed.');
						}
					} catch (e) { Kyahi.netError(e); } finally {
						this.loading = false;
					}
				}
			};
		}
	</script>
</body>
</html>

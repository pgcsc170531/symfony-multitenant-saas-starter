<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
        </main>

        <footer class="border-t border-gray-200 bg-white px-4 py-3">
            <p class="text-xs text-gray-400">
                <?php echo APP_BRAND; ?> platform console &middot; operator actions are audited and cannot be deleted.
            </p>
        </footer>
    </div>
</div>

<?php require_once APPPATH . 'views/includes/alert.php'; ?>

<?php require APPPATH . 'views/includes/error_lang.php'; ?>
<script defer src="<?php echo base_url('assets/js/kyahi.js?v=' . @filemtime(FCPATH . 'assets/js/kyahi.js')); ?>"></script>
<script defer src="<?php echo base_url('assets/js/alpine.min.js'); ?>"></script>
</body>
</html>

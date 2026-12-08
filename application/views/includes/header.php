<?php
/**
 * Compatibility shim.
 *
 * A handful of views have not been migrated to the Tailwind layout yet and
 * still call `require_once 'includes/header.php'`. The original legacy
 * Bootstrap layout file was removed during the migration, which left those
 * pages returning a fatal 500. This shim keeps them usable by rendering the
 * current application shell until each view is migrated.
 *
 * Do not add new code here — migrate the legacy view instead.
 */
require_once __DIR__ . '/tailwind_header.php';

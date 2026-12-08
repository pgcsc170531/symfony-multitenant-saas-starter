<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Marketing palette (the product's own colours).
 *
 * Included by every public page: home, signup, signup received. Deliberately
 * NOT views/includes/theme_tokens.php — that file paints a BUSINESS's chosen
 * accent, and these pages belong to the software, not to a subscriber.
 *
 * One accent (brand teal, the colour of the S mark), navy as a surface only,
 * status colours (emerald/amber/red) for status only.
 *
 * The `brand` and `ink` palettes are compiled into assets/css/tailwind.build.css
 * (see tailwind.config.js), so this file now only loads the stylesheet.
 */
?>
<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">

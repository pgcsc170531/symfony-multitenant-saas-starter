<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Accent tokens — include this immediately AFTER assets/css/tailwind.build.css.
 *
 * One stored colour (site_setting.primary_color) is turned into the four values
 * the spare CSS needs. The compiled stylesheet's `accent` palette reads these
 * variables, so views write `bg-accent`, `hover:bg-accent-dark`,
 * `text-accent-dark` and never a hard-coded blue again — and changing a
 * business's colour needs no rebuild.
 *
 * The include expects `$primary_color` to be set by the caller.
 */
$theme = theme_tokens(isset($primary_color) ? $primary_color : '#0F766E');
?>
<style>
    :root {
        --accent: <?php echo $theme['base']; ?>;
        --accent-dark: <?php echo $theme['dark']; ?>;
        --accent-soft: <?php echo $theme['soft']; ?>;
        --accent-rgb: <?php echo $theme['rgb']; ?>;
    }

    /* The rail surface: a neutral near-black two shades bluer than ink, with a
       shallow top-to-bottom gradient and a wide, faint accent glow at the top.
       Same construction as the edus tenant rail; the glow colour follows the
       business's own accent. Nothing here is a state signal. */
    #tenant-sidebar {
        background-color: #0D1526;
        background-image:
            radial-gradient(140% 38% at 50% 0%, rgba(<?php echo $theme['rgb']; ?>, 0.18), rgba(<?php echo $theme['rgb']; ?>, 0) 70%),
            linear-gradient(180deg, #16223C 0%, #0D1526 55%, #0A0F1B 100%);
    }
    #tenant-sidebar nav { scrollbar-width: thin; scrollbar-color: rgba(255,255,255,.18) transparent; }
    #tenant-sidebar nav::-webkit-scrollbar { width: 6px; }
    #tenant-sidebar nav::-webkit-scrollbar-track { background: transparent; }
    #tenant-sidebar nav::-webkit-scrollbar-thumb { background-color: rgba(255,255,255,.18); border-radius: 3px; }
</style>

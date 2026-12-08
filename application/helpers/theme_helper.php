<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Theme helpers — one stored colour, every derived shade.
 *
 * The business chooses ONE primary colour (site_setting.primary_color). Everything
 * else — the hover shade, the translucent active background, the sidebar's
 * accent glow — is computed here, so the database never holds three values that
 * can drift apart. Same idea as the edus design tokens, reduced to one input.
 *
 * Why derive in PHP rather than CSS `color-mix()`: the Tailwind runtime needs a
 * concrete colour at class-generation time, and Safari < 16.2 has no color-mix.
 *
 * The default is the Salepoint brand green (#0F766E) — the colour of the app
 * mark — so a fresh install already looks like the product instead of adopting
 * an unrelated blue.
 */

if (!function_exists('theme_accent_hex')) {
    /**
     * Normalise a stored value to #RRGGBB; anything malformed falls back to the
     * default accent rather than emitting broken CSS.
     *
     * @param mixed $value
     * @return string
     */
    function theme_accent_hex($value)
    {
        $value = is_string($value) ? trim($value) : '';

        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return strtoupper($value);
        }

        return '#0F766E';
    }
}

if (!function_exists('theme_mix')) {
    /**
     * Mix a colour toward black (negative) or white (positive).
     *
     * @param string $hex
     * @param float  $ratio -1.0 .. 1.0
     * @return string
     */
    function theme_mix($hex, $ratio)
    {
        $hex = ltrim(theme_accent_hex($hex), '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        if ($ratio < 0) {
            $factor = 1 + max(-1.0, $ratio);
            $target = 0;
        } else {
            $factor = 1 - $ratio;
            $target = 255;
        }

        $r = (int) round($r * $factor + $target * (1 - $factor));
        $g = (int) round($g * $factor + $target * (1 - $factor));
        $b = (int) round($b * $factor + $target * (1 - $factor));

        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }
}

if (!function_exists('theme_tokens')) {
    /**
     * Everything the views need, from one stored colour.
     *
     * @param mixed $value
     * @return array{base:string,dark:string,soft:string,rgb:string}
     */
    function theme_tokens($value)
    {
        $base = theme_accent_hex($value);
        $hex  = ltrim($base, '#');

        return array(
            'base' => $base,
            'dark' => theme_mix($base, -0.12),   // hover / pressed
            'soft' => 'rgba(' . hexdec(substr($hex, 0, 2)) . ',' . hexdec(substr($hex, 2, 2)) . ',' . hexdec(substr($hex, 4, 2)) . ',0.12)',
            'rgb'  => hexdec(substr($hex, 0, 2)) . ',' . hexdec(substr($hex, 2, 2)) . ',' . hexdec(substr($hex, 4, 2)),
        );
    }
}

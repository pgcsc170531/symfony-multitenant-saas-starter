<?php

declare(strict_types=1);

namespace App\Export;

/**
 * The decoration along the edge of a Salepoint document.
 *
 * One slim image, drawn once with GD and cached: a soft accent band down the
 * left side of the sheet — a solid rule on the outer edge, a fine drafting
 * lattice fading into the paper, and a hairline where the band meets the text.
 * It is deliberately ONE-SIDED and only ~10 mm wide: the page stays white where
 * the figures are, and nothing is printed behind a number.
 *
 * The colour is the business's own accent (`site_setting.primary_color`), so
 * every shop's paper carries its own tint. Nothing here knows about a report, a
 * customer or an amount.
 */
final class PdfBackdrop
{
    /** Band geometry in millimetres — a slim 5 mm rule, full A4 height. */
    public const BAND_WIDTH = 5.0;
    public const BAND_HEIGHT = 297.0;

    /** Pixels per millimetre at the resolution the band is drawn. */
    private const PX_PER_MM = 6; // ≈ 152 dpi

    public function __construct(private readonly ?string $cacheDir = null)
    {
    }

    /**
     * Path to the generated band PNG, or null when GD is unavailable (the
     * document then prints with no decoration — never fails for a flourish).
     */
    public function band(string $accent = '#2563EB'): ?string
    {
        if (!\extension_loaded('gd') || !\function_exists('imagecreatetruecolor')) {
            return null;
        }

        $width = (int) round(self::BAND_WIDTH * self::PX_PER_MM);
        $height = (int) round(self::BAND_HEIGHT * self::PX_PER_MM);

        $dir = $this->cacheDir ?? (sys_get_temp_dir() . '/salepoint-backdrop');

        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            return null;
        }

        $key = 'band-' . md5($accent . '|' . $width . 'x' . $height);
        $path = $dir . '/' . $key . '.png';

        if (is_file($path) && @filesize($path) > 0) {
            return $path;
        }

        $rgb = self::rgb($accent);
        $image = imagecreatetruecolor($width, $height);

        if ($image === false) {
            return null;
        }

        imagealphablending($image, true);

        // Paper tint: the accent washed down to a few per cent, top to bottom.
        for ($y = 0; $y < $height; $y++) {
            $t = $y / max(1, $height - 1);
            $wash = 0.06 - 0.03 * $t; // 6% at the top, 3% at the foot
            $colour = imagecolorallocate(
                $image,
                (int) round(255 - (255 - $rgb[0]) * $wash),
                (int) round(255 - (255 - $rgb[1]) * $wash),
                (int) round(255 - (255 - $rgb[2]) * $wash)
            );
            imageline($image, 0, $y, $width, $y, $colour);
        }

        // Fine drafting lattice, accent at ~12% — the pattern of the receipts.
        $line = imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], 108);
        imagesetthickness($image, 1);

        for ($x = -$height; $x < $width; $x += 22) {
            imageline($image, $x, 0, $x + $height, $height, $line);
        }

        for ($x = 0; $x < $width + $height; $x += 22) {
            imageline($image, $x, 0, $x - $height, $height, $line);
        }

        // Solid rule on the outer edge, hairline where the band meets the text.
        $solid = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
        imagefilledrectangle($image, 0, 0, (int) round(1.4 * self::PX_PER_MM), $height, $solid);

        $hair = imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], 90);
        imageline($image, $width - 1, 0, $width - 1, $height, $hair);

        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $ok = imagepng($image, $tmp, 9);
        imagedestroy($image);

        if (!$ok || !@rename($tmp, $path)) {
            @unlink($tmp);

            return null;
        }

        @chmod($path, 0o664);

        return $path;
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');

        if (\strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            return [37, 99, 235]; // the default accent
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}

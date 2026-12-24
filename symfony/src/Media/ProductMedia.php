<?php

declare(strict_types=1);

namespace App\Media;

use App\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * F4.4 — Product printing and photos.
 *
 * Keeps product photos out of the client's logo folder: the logo is
 * `site_setting.site_logo` and belongs to the client (AGENTS.md §7.6), while a
 * product photo is stored under `assets/upload/products` with the legacy
 * naming (`<code>.<ext>`) and thumbnail copies in `xsmall/<code>/` and
 * `small/<code>/` that the product screens already point at.
 *
 * Also builds the Code 39 barcode as an inline SVG, so printing works on a box
 * without GD or a writable image cache.
 */
final class ProductMedia
{
    private const MAX_BYTES = 2_048_000;
    private const EXTENSIONS = ['jpg', 'jpeg', 'png'];

    /** Code 39 matrix, copied from `application/libraries/Barcode39.php`. */
    private const CODES_39 = [
        32 => '100011011001110110', 36 => '100010001000100110',
        37 => '100110001000100010', 42 => '100010011101110110',
        43 => '100010011000100010', 45 => '100010011001110111',
        46 => '110010011001110110', 47 => '100010001001100010',
        48 => '100110001101110110', 49 => '110110001001100111',
        50 => '100111001001100111', 51 => '110111001001100110',
        52 => '100110001101100111', 53 => '110110001101100110',
        54 => '100111001101100110', 55 => '100110001001110111',
        56 => '110110001001110110', 57 => '100111001001110110',
        65 => '110110011000100111', 66 => '100111011000100111',
        67 => '110111011000100110', 68 => '100110011100100111',
        69 => '110110011100100110', 70 => '100111011100100110',
        71 => '100110011000110111', 72 => '110110011000110110',
        73 => '100111011000110110', 74 => '100110011100110110',
        75 => '110110011001100011', 76 => '100111011001100011',
        77 => '110111011001100010', 78 => '100110011101100011',
        79 => '110110011101100010', 80 => '100111011101100010',
        81 => '100110011001110011', 82 => '110110011001110010',
        83 => '100111011001110010', 84 => '100110011101110010',
        85 => '110010011001100111', 86 => '100011011001100111',
        87 => '110011011001100110', 88 => '100010011101100111',
        89 => '110010011101100110', 90 => '100011011101100110',
    ];

    public function __construct(
        private readonly string $projectDir,
        // M0 — one disk, many businesses: each tenant's photos live under
        // `upload/products/<key>/`, and the old shared folder is still read so
        // a photo uploaded before the change keeps showing.
        private readonly ?TenantContext $tenant = null,
    ) {
    }

    /** The tenant key, cleaned for a path: empty when none is resolved. */
    public function key(): string
    {
        if ($this->tenant === null || !$this->tenant->isResolved()) {
            return '';
        }

        return (string) preg_replace('/[^a-z0-9_-]/', '', strtolower($this->tenant->key()));
    }

    /** The folder under the app's public assets tree (per tenant). */
    public function directory(): string
    {
        $dir = $this->legacyDirectory();
        $key = $this->key();

        if ($key !== '') {
            $dir .= '/' . $key;
        }

        if (!is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }

        return $dir;
    }

    /** The folder an older upload may sit in (before M0: one shared folder). */
    public function legacyDirectory(): string
    {
        return rtrim($this->projectDir, '/') . '/public/assets/upload/products';
    }

    /**
     * The URL prefix a template adds the file name to, e.g.
     * `/assets/upload/products/acme/` or `/assets/upload/products/acme/xsmall/`.
     */
    public function baseUrl(?string $size = null): string
    {
        $key = $this->key();
        $prefix = '/assets/upload/products/';

        if ($key !== '') {
            $prefix .= $key . '/';
        }

        return $size === null || $size === '' ? $prefix : $prefix . $size . '/';
    }

    public function isWritable(): bool
    {
        return is_dir($this->directory()) && is_writable($this->directory());
    }

    /**
     * Save a product photo and its two thumbnail copies.
     *
     * @return array{filename:string,url:string,xsmall_url:string,small_url:string}
     */
    public function store(UploadedFile $file, string $code): array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (!\in_array($extension, self::EXTENSIONS, true)) {
            throw new \RuntimeException('Please upload a JPG, JPEG or PNG product image.');
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw new \RuntimeException('Product image is too large. Please use an image under 2 MB.');
        }

        if (@getimagesize($file->getPathname()) === false) {
            throw new \RuntimeException('That file is not a readable image.');
        }

        $safeCode = preg_replace('/[^A-Za-z0-9._-]/', '_', $code) ?: 'product';
        $filename = $safeCode . '.' . $extension;

        if (!is_dir($this->directory()) || !is_writable($this->directory())) {
            throw new \RuntimeException('The product image folder is not writable.');
        }

        $source = $file->getPathname();

        if (!@copy($source, $this->directory() . '/' . $filename)) {
            throw new \RuntimeException('Could not save the product image.');
        }

        foreach (['xsmall', 'small'] as $size) {
            $folder = $this->directory() . '/' . $size . '/' . $safeCode;

            if (!is_dir($folder) && !@mkdir($folder, 0o775, true) && !is_dir($folder)) {
                throw new \RuntimeException('Could not create the product image folder.');
            }

            $this->writeThumbnail($source, $folder . '/' . $filename, $size === 'xsmall' ? 100 : 200, $extension);
        }

        return [
            'filename' => $filename,
            'url' => $this->url($filename, $safeCode, 'xsmall'),
            'xsmall_url' => $this->url($filename, $safeCode, 'xsmall'),
            'small_url' => $this->url($filename, $safeCode, 'small'),
        ];
    }

    /** A stored thumbnail's public URL, or '' when the product has none. */
    public function url(?string $thumbnail, string $code, string $size = 'xsmall'): string
    {
        $thumbnail = trim((string) $thumbnail);

        if ($thumbnail === '' || $thumbnail === 'no_image.jpg') {
            return '';
        }

        $safeCode = preg_replace('/[^A-Za-z0-9._-]/', '_', $code) ?: 'product';
        $key = $this->key();

        if ($key !== '') {
            $scoped = '/assets/upload/products/' . $key . '/' . $size . '/' . rawurlencode($safeCode) . '/' . rawurlencode($thumbnail);

            if (is_file($this->directory() . '/' . $size . '/' . $safeCode . '/' . $thumbnail)) {
                return $scoped;
            }
        }

        return '/assets/upload/products/' . $size . '/' . rawurlencode($safeCode) . '/' . rawurlencode($thumbnail);
    }

    /**
     * The relative path of a product's full-size photo for the online store's
     * catalogue cards: `<key>/<file>` when the tenant's own copy exists, else
     * the shared legacy `<file>`.
     */
    public function shopPath(string $thumbnail): string
    {
        $thumbnail = trim($thumbnail);

        if ($thumbnail === '') {
            return '';
        }

        $key = $this->key();

        if ($key !== '' && is_file($this->directory() . '/' . $thumbnail)) {
            return $key . '/' . rawurlencode($thumbnail);
        }

        return is_file($this->legacyDirectory() . '/' . $thumbnail) ? rawurlencode($thumbnail) : '';
    }

    /**
     * Code 39 barcode as inline SVG. Invalid characters are dropped, exactly
     * as the legacy library did, and the start/stop `*` guards are added here.
     */
    public function barcodeSvg(string $code, int $height = 55): string
    {
        $code = strtoupper(trim($code));
        $symbols = ['*'];

        for ($i = 0, $len = \strlen($code); $i < $len; $i++) {
            $char = $code[$i];

            if (isset(self::CODES_39[\ord($char)])) {
                $symbols[] = $char;
            }
        }

        if (\count($symbols) === 1) {
            return '';
        }

        $symbols[] = '*';
        $thin = 1;
        $thick = 3;
        $padding = 5;
        $pos = $padding;
        $bars = [];

        foreach ($symbols as $index => $symbol) {
            $bits = ($index > 0 ? '00' : '') . self::CODES_39[\ord($symbol)];

            for ($j = 0, $bitsLen = \strlen($bits); $j < $bitsLen; $j += 2) {
                $pair = substr($bits, $j, 2);
                $width = ($pair === '11' || $pair === '00') ? $thick : $thin;
                $black = ($pair === '11' || $pair === '10');

                if ($black && $width > 0) {
                    $bars[] = [$pos, $width];
                }

                $pos += $width;
            }
        }

        $totalWidth = $pos + $padding;
        $barHeight = max(20, $height - 14);
        $rects = [];

        foreach ($bars as [$x, $width]) {
            $rects[] = '<rect x="' . $x . '" y="' . $padding . '" width="' . $width
                . '" height="' . $barHeight . '" fill="#000"/>';
        }

        $label = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalWidth
            . ' ' . $height . '" width="' . $totalWidth . '" height="' . $height
            . '" role="img" aria-label="' . $label . '">'
            . implode('', $rects)
            . '<text x="' . (int) round($totalWidth / 2) . '" y="' . ($height - 2)
            . '" font-family="monospace" font-size="9" text-anchor="middle" fill="#000">'
            . $label . '</text></svg>';
    }

    private function writeThumbnail(string $source, string $target, int $maxWidth, string $extension): void
    {
        if (\function_exists('imagecreatefromstring') && \function_exists('imagejpeg')) {
            $raw = @file_get_contents($source);
            $image = $raw !== false ? @imagecreatefromstring($raw) : false;

            if ($image !== false) {
                $width = imagesx($image);
                $height = imagesy($image);
                $scale = $width > $maxWidth ? $maxWidth / $width : 1.0;
                $newWidth = max(1, (int) round($width * $scale));
                $newHeight = max(1, (int) round($height * $scale));
                $scaled = $scale < 1.0 ? @imagescale($image, $newWidth, $newHeight) : $image;

                if ($scaled !== false) {
                    $canvas = imagecreatetruecolor(imagesx($scaled), imagesy($scaled));
                    $white = imagecolorallocate($canvas, 255, 255, 255);
                    imagefilledrectangle($canvas, 0, 0, imagesx($canvas), imagesy($canvas), $white);
                    imagecopy($canvas, $scaled, 0, 0, 0, 0, imagesx($scaled), imagesy($scaled));

                    if ($extension === 'png') {
                        @imagepng($canvas, $target);
                    } else {
                        @imagejpeg($canvas, $target, 92);
                    }

                    imagedestroy($canvas);

                    if ($scaled !== $image) {
                        imagedestroy($scaled);
                    }
                }

                imagedestroy($image);

                if (is_file($target)) {
                    return;
                }
            }
        }

        // No GD or an unreadable image: a full-size copy keeps the photo usable.
        @copy($source, $target);
    }
}
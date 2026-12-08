<?php

namespace App\Ui;

/**
 * The accent, and the two shades derived from it.
 *
 * Faithful port of `application/helpers/theme_helper.php`: ONE stored colour
 * (`site_setting.primary_color`) becomes `accent`, `accent-dark` (12 % black)
 * and `accent-soft` (12 % alpha). Nothing else in the UI may invent a colour.
 */
final class Theme
{
    public const FALLBACK = '#0F766E';   // the brand green of the app mark

    public function __construct(private readonly string $fallback = self::FALLBACK)
    {
    }

    /** @return array{accent:string,accentDark:string,accentSoft:string} */
    public function tokens(?string $stored): array
    {
        $accent = $this->normalise($stored);

        return [
            'accent' => $accent,
            'accentDark' => $this->mix($accent, -0.12),
            'accentSoft' => $this->rgba($accent, 0.12),
        ];
    }

    /**
     * The same three values as CSS custom properties.
     *
     * The stylesheet is COMPILED ONCE (public/assets/css/app.css) and Tailwind's
     * `accent` palette points at these variables, so a per-business colour costs
     * three strings on the <html> tag instead of a 450 KB runtime compiler.
     *
     * `--accent` / `--accent-dark` are bare RGB triples because Tailwind needs
     * `rgb(var(--accent) / <alpha-value>)` to keep `/50` opacity modifiers working.
     *
     * @return array<string,string>
     */
    public function cssVars(?string $stored): array
    {
        $tokens = $this->tokens($stored);

        return [
            '--accent' => $this->triplet($tokens['accent']),
            '--accent-dark' => $this->triplet($tokens['accentDark']),
            '--accent-soft' => $tokens['accentSoft'],
        ];
    }

    /** '#0F766E' -> '15 118 110' */
    private function triplet(string $hex): string
    {
        $hex = ltrim($this->normalise($hex), '#');

        return sprintf(
            '%d %d %d',
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2))
        );
    }

    public function normalise(?string $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtoupper($value) : $this->fallback;
    }

    /** Mix toward black (negative ratio) — same maths as the legacy helper. */
    private function mix(string $hex, float $ratio): string
    {
        $hex = ltrim($this->normalise($hex), '#');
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

    private function rgba(string $hex, float $alpha): string
    {
        $hex = ltrim($this->normalise($hex), '#');

        return sprintf(
            'rgba(%d,%d,%d,%s)',
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
            rtrim(rtrim(number_format($alpha, 2, '.', ''), '0'), '.')
        );
    }
}

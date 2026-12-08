<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — Quantity display helper
 * -----------------------------------------------------------------------
 * A shop writes halves and quarters, not decimals: a receipt line that says
 * "0.5 kg" reads like a mistake next to one that says "1/2 kg". This renders a
 * quantity the conventional way. Anything that is NOT a conventional fraction
 * is left as a plain (trimmed) decimal, so no fraction is ever invented.
 *
 * Display only — every quantity is still STORED as a decimal number. Never
 * parse the output of these helpers back into a calculation.
 */

if (!function_exists('qty_to_fraction')) {
    /**
     * Write a quantity the way a shop writes it:
     *
     *   2     -> "2"        0.5   -> "1/2"      0.25  -> "1/4"
     *   1.5   -> "1 1/2"    0.333 -> "1/3"      2.75  -> "2 3/4"
     *   0.7   -> "0.7"      (not a conventional fraction: left alone)
     *
     * @param mixed $qty
     * @return string
     */
    function qty_to_fraction($qty)
    {
        $qty   = (float) $qty;
        $sign  = ($qty < 0) ? '-' : '';
        $value = abs($qty);

        if ($value < 0.0001) {
            return '0';
        }

        // A whole number stays a whole number.
        if (abs($value - round($value)) < 0.0001) {
            return $sign . (string) (int) round($value);
        }

        $whole = (int) floor($value);
        $frac  = $value - $whole;

        // Smallest denominator first, so 0.5 reads "1/2" and never "2/4".
        foreach (array(2, 3, 4, 5, 6, 8) as $den) {
            $num = (int) round($frac * $den);

            if ($num < 1 || $num >= $den) {
                continue;
            }
            if (abs($frac - ($num / $den)) > 0.01) {
                continue;
            }

            $gcd = qty_fraction_gcd($num, $den);

            return $sign . (($whole > 0) ? $whole . ' ' : '') . ($num / $gcd) . '/' . ($den / $gcd);
        }

        // Not a conventional fraction (0.7, 1.15, ...) -> trimmed decimal.
        return $sign . rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}

if (!function_exists('qty_fraction_gcd')) {
    /** Greatest common divisor, for reducing a fraction (2/4 -> 1/2). */
    function qty_fraction_gcd($a, $b)
    {
        $a = abs((int) $a);
        $b = abs((int) $b);

        while ($b) {
            $t = $a % $b;
            $a = $b;
            $b = $t;
        }

        return $a ? $a : 1;
    }
}

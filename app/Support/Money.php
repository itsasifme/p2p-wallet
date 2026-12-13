<?php

namespace App\Support;

/**
 * Money is stored as integer minor units (cents): 10.50 USD is 1050.
 * Integers add and compare exactly, floats do not (0.1 + 0.2 != 0.3).
 */
class Money
{
    /**
     * Turn a validated amount like "10", "10.5" or "10.50" into minor units.
     * Works on the string, so no float is ever involved.
     */
    public static function toMinor(string|int $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    /**
     * Turn minor units back into a display string: 1050 -> "10.50".
     */
    public static function format(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return $sign.intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}

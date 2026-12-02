<?php

namespace App\Support;

class Money
{
    public static function r(float|int|string|null $v): float { return round((float) $v + 0.0, 2); }

    /** "45,695.56 USD" — the format used on our documents. */
    public static function fmt(float|int|string|null $v, ?string $currency = null): string
    {
        $s = number_format((float) $v, 2);
        return $currency ? "$s $currency" : $s;
    }

    public static function symbol(string $c): string
    {
        return ['NGN' => '₦', 'USD' => '$', 'EUR' => '€', 'GBP' => '£'][$c] ?? $c . ' ';
    }

    public static function short(float $v, string $c = 'NGN'): string
    {
        $neg = $v < 0 ? '-' : ''; $v = abs($v);
        if ($v >= 1e9) return $neg . self::symbol($c) . number_format($v / 1e9, 2) . 'bn';
        if ($v >= 1e6) return $neg . self::symbol($c) . number_format($v / 1e6, 2) . 'm';
        return $neg . self::symbol($c) . number_format($v, 2);
    }
}

<?php

namespace App\Support;

/** Display formatting shared by the views. */
final class Fmt
{
    public static function usd(float|string|null $value): string
    {
        if ($value === null) {
            return 'not priced';
        }

        $value = (float) $value;

        return '$'.number_format($value, abs($value) >= 100 ? 2 : (abs($value) >= 1 ? 2 : 4));
    }

    public static function int(int|float|null $value): string
    {
        return number_format((float) $value);
    }

    public static function ms(int|float|null $value): string
    {
        if ($value === null) {
            return '-';
        }

        return $value >= 1000 ? number_format($value / 1000, 2).' s' : number_format($value).' ms';
    }

    public static function pct(?float $value, int $decimals = 1): string
    {
        return $value === null ? 'no ratings' : number_format($value, $decimals).'%';
    }
}

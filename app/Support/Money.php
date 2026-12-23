<?php

namespace App\Support;

/** Writes an amount the way people do: $25, or $25.50 when there are cents. */
class Money
{
    public static function format(float $amount): string
    {
        $isWhole = round($amount, 2) === round($amount);

        return '$'.number_format($amount, $isWhole ? 0 : 2);
    }
}

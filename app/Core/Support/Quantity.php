<?php

namespace App\Core\Support;

/**
 * Formats quantities for people: "40 crates", "1 crate", "2.5 kg".
 */
final class Quantity
{
    public static function format(float $quantity, string $unit): string
    {
        $number = rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.');

        return $number.' '.(strlen($unit) > 2 ? str($unit)->plural($quantity) : $unit);
    }
}

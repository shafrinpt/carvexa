<?php

namespace App\Support;

final class Money
{
    public static function round(float $amount): float
    {
        return round($amount + 0.0, 2);
    }

    public static function toPaise(float $amount): int
    {
        return (int) round($amount * 100);
    }

    public static function fromPaise(int $paise): float
    {
        return round($paise / 100, 2);
    }
}

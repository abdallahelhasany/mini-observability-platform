<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Display helpers shared by the views. */
class Fmt
{
    public static function ms(?float $v): string
    {
        if ($v === null) {
            return '–';
        }

        return $v >= 1000 ? number_format($v / 1000, 2).' s' : number_format($v).' ms';
    }

    public static function pct(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2), '0'), '.').'%';
    }

    public static function rate(float $perMinute): string
    {
        return $perMinute >= 10 ? number_format($perMinute, 0).' / min' : number_format($perMinute, 2).' / min';
    }

    public static function when(?CarbonInterface $d): string
    {
        return $d ? $d->copy()->utc()->format('M j, H:i') : '–';
    }

    public static function ago(?CarbonInterface $d): string
    {
        return $d ? $d->diffForHumans() : '–';
    }

    public static function count(int|float $n): string
    {
        return number_format($n);
    }
}

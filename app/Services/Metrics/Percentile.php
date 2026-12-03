<?php

namespace App\Services\Metrics;

class Percentile
{
    /**
     * Nearest-rank percentile: the smallest value such that at least p% of the values are
     * less than or equal to it. For 1..100, p50 = 50 and p95 = 95.
     *
     * @param  list<int|float>  $values
     */
    public static function nearestRank(array $values, float $percentile): ?float
    {
        $n = count($values);

        if ($n === 0) {
            return null;
        }

        sort($values);
        $rank = (int) max(1, ceil($percentile / 100 * $n));

        return (float) $values[min($rank, $n) - 1];
    }
}

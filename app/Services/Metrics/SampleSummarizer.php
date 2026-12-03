<?php

namespace App\Services\Metrics;

/**
 * Pure maths over a list of samples. A sample is an error when its status is 500 or above.
 */
class SampleSummarizer
{
    public const ERROR_FROM_STATUS = 500;

    /**
     * @param  iterable<array{status:int,duration_ms:int|float}>  $samples
     * @return array{requests:int,errors:int,error_rate:float,rate_per_minute:float,avg:?float,p50:?float,p95:?float}
     */
    public function summarize(iterable $samples, float $windowMinutes): array
    {
        $durations = [];
        $errors = 0;

        foreach ($samples as $sample) {
            $durations[] = $sample['duration_ms'];
            if ($sample['status'] >= self::ERROR_FROM_STATUS) {
                $errors++;
            }
        }

        $requests = count($durations);

        return [
            'requests' => $requests,
            'errors' => $errors,
            'error_rate' => $requests === 0 ? 0.0 : round($errors / $requests * 100, 2),
            'rate_per_minute' => $windowMinutes > 0 ? round($requests / $windowMinutes, 3) : 0.0,
            'avg' => $requests === 0 ? null : round(array_sum($durations) / $requests, 1),
            'p50' => Percentile::nearestRank($durations, 50),
            'p95' => Percentile::nearestRank($durations, 95),
        ];
    }
}

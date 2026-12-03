<?php

namespace Tests\Unit;

use App\Services\Metrics\Percentile;
use App\Services\Metrics\SampleSummarizer;
use PHPUnit\Framework\TestCase;

class PercentileTest extends TestCase
{
    public function test_p50_and_p95_of_one_to_one_hundred(): void
    {
        $values = range(1, 100);
        shuffle($values);

        $this->assertSame(50.0, Percentile::nearestRank($values, 50));
        $this->assertSame(95.0, Percentile::nearestRank($values, 95));
        $this->assertSame(100.0, Percentile::nearestRank($values, 100));
    }

    public function test_known_small_sets(): void
    {
        $this->assertSame(30.0, Percentile::nearestRank([50, 10, 40, 20, 30], 50));
        $this->assertSame(50.0, Percentile::nearestRank([50, 10, 40, 20, 30], 95));
        $this->assertSame(10.0, Percentile::nearestRank([10, 20], 50));
        $this->assertSame(7.0, Percentile::nearestRank([7], 95));
    }

    public function test_an_outlier_moves_p95_but_not_p50(): void
    {
        $values = array_merge(array_fill(0, 94, 100), [900, 900, 900, 900, 900, 900]);

        $this->assertSame(100.0, Percentile::nearestRank($values, 50));
        $this->assertSame(900.0, Percentile::nearestRank($values, 95));
    }

    public function test_empty_input_has_no_percentile(): void
    {
        $this->assertNull(Percentile::nearestRank([], 95));
    }

    public function test_error_rate_counts_only_status_500_and_above(): void
    {
        $samples = [
            ['status' => 200, 'duration_ms' => 10], ['status' => 404, 'duration_ms' => 10],
            ['status' => 500, 'duration_ms' => 10], ['status' => 503, 'duration_ms' => 10],
        ];
        $s = (new SampleSummarizer)->summarize($samples, 2);

        $this->assertSame(4, $s['requests']);
        $this->assertSame(2, $s['errors']);
        $this->assertSame(50.0, $s['error_rate']);
        $this->assertSame(2.0, $s['rate_per_minute']);
    }

    public function test_an_empty_window_has_zero_rates_and_null_latency(): void
    {
        $s = (new SampleSummarizer)->summarize([], 15);

        $this->assertSame(0, $s['requests']);
        $this->assertSame(0.0, $s['error_rate']);
        $this->assertNull($s['p50']);
        $this->assertNull($s['p95']);
    }

    public function test_summary_over_a_known_set(): void
    {
        $samples = array_map(fn ($d) => ['status' => $d > 95 ? 500 : 200, 'duration_ms' => $d], range(1, 100));
        $s = (new SampleSummarizer)->summarize($samples, 10);

        $this->assertSame(50.0, $s['p50']);
        $this->assertSame(95.0, $s['p95']);
        $this->assertSame(5.0, $s['error_rate']);
        $this->assertSame(10.0, $s['rate_per_minute']);
        $this->assertSame(50.5, $s['avg']);
    }
}

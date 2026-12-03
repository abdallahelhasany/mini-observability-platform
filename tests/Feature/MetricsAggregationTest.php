<?php

namespace Tests\Feature;

use App\Services\Metrics\MetricsAggregator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MakesObservabilityData;
use Tests\TestCase;

class MetricsAggregationTest extends TestCase
{
    use MakesObservabilityData, RefreshDatabase;

    private Carbon $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = Carbon::parse('2026-12-03 12:00:00', 'UTC');
        Carbon::setTestNow($this->now);
    }

    public function test_aggregation_over_a_range_excludes_data_outside_it(): void
    {
        $project = $this->makeProject();
        $other = $this->makeProject('Other');

        $this->ingestMetrics($project, [
            ['duration_ms' => 100, 'recorded_at' => '2026-12-03 11:30:00'],
            ['duration_ms' => 200, 'recorded_at' => '2026-12-03 11:45:00'],
            ['duration_ms' => 9000, 'recorded_at' => '2026-12-03 10:59:59'], // before the range
            ['duration_ms' => 9000, 'recorded_at' => '2026-12-03 12:00:01'], // after the range
        ]);
        $this->ingestMetrics($other, [['duration_ms' => 9000, 'recorded_at' => '2026-12-03 11:50:00']]);

        $s = app(MetricsAggregator::class)->overall($project, Carbon::parse('2026-12-03 11:00:00'), $this->now);

        $this->assertSame(2, $s['requests']);
        $this->assertSame(200.0, $s['p95']);
        $this->assertSame(150.0, $s['avg']);
        $this->assertSame(0.033, $s['rate_per_minute']); // 2 requests over 60 minutes
    }

    public function test_p50_p95_and_error_rate_over_a_known_set(): void
    {
        $project = $this->makeProject();
        $rows = [];
        foreach (range(1, 100) as $d) {
            $rows[] = ['duration_ms' => $d, 'status' => $d > 96 ? 503 : 200, 'recorded_at' => '2026-12-03 11:30:00'];
        }
        $this->ingestMetrics($project, $rows);

        $s = app(MetricsAggregator::class)->overall($project, $this->now->copy()->subHour(), $this->now);

        $this->assertSame(100, $s['requests']);
        $this->assertSame(50.0, $s['p50']);
        $this->assertSame(95.0, $s['p95']);
        $this->assertSame(4, $s['errors']);
        $this->assertSame(4.0, $s['error_rate']);
    }

    public function test_per_endpoint_breakdown_is_sorted_by_traffic(): void
    {
        $project = $this->makeProject();
        $at = '2026-12-03 11:50:00';
        $this->ingestMetrics($project, [
            ['endpoint' => 'POST /pay', 'status' => 500, 'duration_ms' => 400, 'recorded_at' => $at],
            ['endpoint' => 'GET /a', 'duration_ms' => 10, 'recorded_at' => $at],
            ['endpoint' => 'GET /a', 'duration_ms' => 30, 'recorded_at' => $at],
            ['endpoint' => 'GET /a', 'duration_ms' => 20, 'recorded_at' => $at],
        ]);

        $rows = app(MetricsAggregator::class)->byEndpoint($project, $this->now->copy()->subHour(), $this->now);

        $this->assertSame(['GET /a', 'POST /pay'], array_column($rows, 'endpoint'));
        $this->assertSame(20.0, $rows[0]['p50']);
        $this->assertSame(0.0, $rows[0]['error_rate']);
        $this->assertSame(100.0, $rows[1]['error_rate']);
    }

    public function test_the_trend_has_one_bucket_per_slot_including_empty_ones(): void
    {
        $project = $this->makeProject();
        $this->ingestMetrics($project, [
            ['duration_ms' => 10, 'recorded_at' => '2026-12-03 11:02:00'],
            ['duration_ms' => 30, 'status' => 500, 'recorded_at' => '2026-12-03 11:04:00'],
            ['duration_ms' => 50, 'recorded_at' => '2026-12-03 11:41:00'],
        ]);

        $trend = app(MetricsAggregator::class)->trend($project, Carbon::parse('2026-12-03 11:00:00'), Carbon::parse('2026-12-03 11:59:59'), 30);

        $this->assertCount(2, $trend);
        $this->assertSame(2, $trend[0]['requests']);
        $this->assertSame(50.0, $trend[0]['error_rate']);
        $this->assertSame(1, $trend[1]['requests']);
        $this->assertSame(50.0, $trend[1]['p95']);

        $empty = app(MetricsAggregator::class)->trend($project, Carbon::parse('2026-12-02 00:00:00'), Carbon::parse('2026-12-02 01:59:59'), 60);
        $this->assertSame([0, 0], array_column($empty, 'requests'));
        $this->assertNull($empty[0]['p95']);
    }

    public function test_an_endpoint_filter_limits_the_overall_figures(): void
    {
        $project = $this->makeProject();
        $at = '2026-12-03 11:50:00';
        $this->ingestMetrics($project, [
            ['endpoint' => 'GET /a', 'duration_ms' => 10, 'recorded_at' => $at],
            ['endpoint' => 'GET /b', 'duration_ms' => 999, 'recorded_at' => $at],
        ]);

        $s = app(MetricsAggregator::class)->overall($project, $this->now->copy()->subHour(), $this->now, 'GET /a');

        $this->assertSame(1, $s['requests']);
        $this->assertSame(10.0, $s['p95']);
    }
}

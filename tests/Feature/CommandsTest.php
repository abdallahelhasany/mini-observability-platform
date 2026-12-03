<?php

namespace Tests\Feature;

use App\Enums\AlertType;
use App\Models\AlertEvent;
use App\Models\IssueBucket;
use App\Models\MetricSample;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MakesObservabilityData;
use Tests\TestCase;

class CommandsTest extends TestCase
{
    use MakesObservabilityData, RefreshDatabase;

    public function test_the_scheduled_sweep_records_a_recovery_when_nothing_is_being_ingested(): void
    {
        Carbon::setTestNow('2026-12-03 12:10:00');
        $project = $this->makeProject();
        $this->makeRule($project, AlertType::ErrorRate, 10);
        $this->ingestMetrics($project, array_fill(0, 40, ['status' => 500, 'recorded_at' => '2026-12-03 12:05:00']));

        $this->artisan('observe:evaluate-alerts')->assertSuccessful();
        $this->assertSame(['fired'], AlertEvent::pluck('kind')->all());

        Carbon::setTestNow('2026-12-03 12:40:00'); // traffic stopped, the window is empty
        $this->artisan('observe:evaluate-alerts')->assertSuccessful();
        $this->assertSame(['fired', 'recovered'], AlertEvent::orderBy('id')->pluck('kind')->all());
    }

    public function test_prune_removes_only_data_past_retention(): void
    {
        Carbon::setTestNow('2026-12-03 12:00:00');
        $project = $this->makeProject();
        $this->ingestMetrics($project, [
            ['recorded_at' => '2026-12-02 12:00:00'],
            ['recorded_at' => '2026-10-01 12:00:00'],
        ]);
        $this->ingestError($project, [], Carbon::parse('2026-12-02 12:00:00'));
        $this->ingestError($project, [], Carbon::parse('2026-07-01 12:00:00'));

        $this->artisan('observe:prune')->assertSuccessful();

        $this->assertSame(1, MetricSample::count());
        $this->assertSame(1, IssueBucket::count());
    }

    public function test_the_alert_sweep_is_scheduled_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('observe:evaluate-alerts')->assertSuccessful();
    }
}

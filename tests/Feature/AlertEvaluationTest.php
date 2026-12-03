<?php

namespace Tests\Feature;

use App\Enums\AlertType;
use App\Models\AlertEvent;
use App\Services\Alerts\AlertEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesObservabilityData;
use Tests\TestCase;

class AlertEvaluationTest extends TestCase
{
    use MakesObservabilityData, RefreshDatabase;

    private function at(string $time): Carbon
    {
        return Carbon::parse("2026-12-03 {$time}", 'UTC');
    }

    /** @return list<array{status:int}> */
    private function traffic(int $ok, int $failed, string $time): array
    {
        return [
            ...array_fill(0, $ok, ['status' => 200, 'recorded_at' => "2026-12-03 {$time}"]),
            ...array_fill(0, $failed, ['status' => 500, 'recorded_at' => "2026-12-03 {$time}"]),
        ];
    }

    public function test_an_error_rate_alert_fires_once_with_the_numbers_and_not_on_every_ingest(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10);
        $evaluator = app(AlertEvaluator::class);

        $this->ingestMetrics($project, $this->traffic(70, 30, '12:05:00'));

        $first = $evaluator->evaluateRule($rule, $this->at('12:10:00'));
        $this->assertCount(1, $first);
        $this->assertSame('fired', $first[0]->kind);
        $this->assertSame(30.0, $first[0]->observed);
        $this->assertSame(10.0, $first[0]->threshold);
        $this->assertStringContainsString('30%', $first[0]->message);
        $this->assertStringContainsString('30 errors in 100 requests', $first[0]->message);

        // More failing traffic and more evaluations: still breached, no new event.
        $this->ingestMetrics($project, $this->traffic(0, 20, '12:11:00'));
        foreach (['12:11:30', '12:12:00', '12:15:00', '12:19:00'] as $time) {
            $this->assertSame([], $evaluator->evaluateRule($rule, $this->at($time)));
        }

        $this->assertSame(1, AlertEvent::count());
    }

    public function test_recovery_fires_once_when_the_rate_drops_back(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10);
        $evaluator = app(AlertEvaluator::class);

        $this->ingestMetrics($project, $this->traffic(60, 40, '12:05:00'));
        $evaluator->evaluateRule($rule, $this->at('12:10:00'));

        $this->ingestMetrics($project, $this->traffic(200, 0, '12:30:00'));
        $recovered = $evaluator->evaluateRule($rule, $this->at('12:35:00')); // the bad minutes left the 15 minute window
        $again = $evaluator->evaluateRule($rule, $this->at('12:36:00'));

        $this->assertCount(1, $recovered);
        $this->assertSame('recovered', $recovered[0]->kind);
        $this->assertSame(0.0, $recovered[0]->observed);
        $this->assertSame([], $again);
        $this->assertSame(['fired', 'recovered'], AlertEvent::orderBy('id')->pluck('kind')->all());
    }

    public function test_a_rule_that_stays_healthy_never_fires(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10);
        $this->ingestMetrics($project, $this->traffic(98, 2, '12:05:00'));

        $this->assertSame([], app(AlertEvaluator::class)->evaluateRule($rule, $this->at('12:10:00')));
        $this->assertSame(0, AlertEvent::count());
    }

    public function test_too_little_traffic_does_not_fire_an_error_rate_alert(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10); // min_requests 10
        $this->ingestMetrics($project, $this->traffic(0, 5, '12:05:00')); // 100% errors, but only 5 requests

        $this->assertSame([], app(AlertEvaluator::class)->evaluateRule($rule, $this->at('12:10:00')));
    }

    public function test_flapping_inside_one_window_does_not_fire_twice(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10, 60); // 60 minute window
        $evaluator = app(AlertEvaluator::class);

        $this->ingestMetrics($project, $this->traffic(0, 40, '12:05:00'));
        $this->assertCount(1, $evaluator->evaluateRule($rule, $this->at('12:10:00')));

        // Healthy traffic pushes the rate back under the threshold: recovery is recorded once...
        $this->ingestMetrics($project, $this->traffic(600, 0, '12:15:00'));
        $this->assertCount(1, $evaluator->evaluateRule($rule, $this->at('12:20:00')));

        // ...then it breaches again within the same 60 minute window: no second "fired" event for that window.
        $this->ingestMetrics($project, $this->traffic(0, 900, '12:25:00'));
        $this->assertSame([], $evaluator->evaluateRule($rule, $this->at('12:30:00')));

        $this->assertSame(['fired', 'recovered'], AlertEvent::orderBy('id')->pluck('kind')->all());
    }

    public function test_it_fires_again_in_a_later_window_after_recovering(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10);
        $evaluator = app(AlertEvaluator::class);

        $this->ingestMetrics($project, $this->traffic(0, 40, '12:05:00'));
        $evaluator->evaluateRule($rule, $this->at('12:10:00'));
        $this->ingestMetrics($project, $this->traffic(200, 0, '13:00:00'));
        $evaluator->evaluateRule($rule, $this->at('13:05:00'));
        $this->ingestMetrics($project, $this->traffic(0, 100, '14:00:00'));
        $evaluator->evaluateRule($rule, $this->at('14:05:00'));

        $this->assertSame(['fired', 'recovered', 'fired'], AlertEvent::orderBy('id')->pluck('kind')->all());
    }

    public function test_a_p95_latency_alert_fires_and_recovers(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::P95Latency, 500, 15, ['endpoint' => 'POST /pay']);
        $evaluator = app(AlertEvaluator::class);

        $slow = array_map(fn ($i) => ['endpoint' => 'POST /pay', 'duration_ms' => $i < 10 ? 2000 : 100, 'recorded_at' => '2026-12-03 12:05:00'], range(0, 49));
        $other = array_map(fn () => ['endpoint' => 'GET /fast', 'duration_ms' => 9000, 'recorded_at' => '2026-12-03 12:05:00'], range(0, 49));
        $this->ingestMetrics($project, [...$slow, ...$other]);

        $fired = $evaluator->evaluateRule($rule, $this->at('12:10:00'));
        $this->assertSame('fired', $fired[0]->kind);
        $this->assertSame(2000.0, $fired[0]->observed);
        $this->assertStringContainsString('POST /pay', $fired[0]->message); // the 9000 ms endpoint was ignored

        $fast = array_map(fn () => ['endpoint' => 'POST /pay', 'duration_ms' => 80, 'recorded_at' => '2026-12-03 12:40:00'], range(0, 29));
        $this->ingestMetrics($project, $fast);
        $this->assertSame('recovered', $evaluator->evaluateRule($rule, $this->at('12:45:00'))[0]->kind);
    }

    public function test_an_issue_frequency_alert_fires_per_issue_and_recovers(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::IssueFrequency, 5, 10);
        $evaluator = app(AlertEvaluator::class);

        for ($i = 0; $i < 6; $i++) {
            $busy = $this->ingestError($project, [], $this->at('12:00:00')->addMinutes($i));
        }
        $quiet = $this->ingestError($project, ['exception_class' => 'Other\\Quiet'], $this->at('12:03:00'));

        $events = $evaluator->evaluateRule($rule, $this->at('12:06:00'));

        $this->assertCount(1, $events);
        $this->assertSame($busy->id, $events[0]->issue_id);
        $this->assertSame(6.0, $events[0]->observed);
        $this->assertStringContainsString('6 times', $events[0]->message);
        $this->assertSame([], $evaluator->evaluateRule($rule, $this->at('12:07:00')));

        $recovered = $evaluator->evaluateRule($rule, $this->at('12:30:00'));
        $this->assertCount(1, $recovered);
        $this->assertSame('recovered', $recovered[0]->kind);
        $this->assertNotSame($quiet->id, $recovered[0]->issue_id);
    }

    public function test_disabled_rules_are_skipped_by_the_project_sweep(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10);
        $rule->update(['enabled' => false]);
        $this->ingestMetrics($project, $this->traffic(0, 40, '12:05:00'));

        $this->assertSame([], app(AlertEvaluator::class)->evaluateProject($project, $this->at('12:10:00')));
    }

    public function test_ingesting_through_the_api_evaluates_the_rules(): void
    {
        Carbon::setTestNow($this->at('12:10:00'));
        $project = $this->makeProject();
        $this->makeRule($project, AlertType::ErrorRate, 10);

        $metrics = array_map(fn () => ['endpoint' => 'GET /x', 'status' => 500, 'duration_ms' => 10], range(1, 20));
        $this->withToken($project->token)->postJson('/api/v1/metrics', ['metrics' => $metrics])->assertCreated();
        $this->withToken($project->token)->postJson('/api/v1/metrics', ['metrics' => $metrics])->assertCreated();

        $this->assertSame(1, AlertEvent::where('kind', 'fired')->count());
    }

    public function test_the_webhook_gets_the_fired_and_recovered_notices(): void
    {
        config(['observe.alert_webhook_url' => 'https://hooks.example.test/alerts']);
        Http::fake(['hooks.example.test/*' => Http::response('ok')]);
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10);

        $this->ingestMetrics($project, $this->traffic(0, 40, '12:05:00'));
        app(AlertEvaluator::class)->evaluateRule($rule, $this->at('12:10:00'));
        app(AlertEvaluator::class)->evaluateRule($rule, $this->at('12:40:00'));

        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r['kind'] === 'fired' && $r['observed'] === 100.0);
        Http::assertSent(fn ($r) => $r['kind'] === 'recovered');
    }

    public function test_a_failing_webhook_does_not_break_alerting(): void
    {
        config(['observe.alert_webhook_url' => 'https://hooks.example.test/alerts']);
        Http::fake(['hooks.example.test/*' => Http::response('down', 500)]);
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 10);
        $this->ingestMetrics($project, $this->traffic(0, 40, '12:05:00'));

        $this->assertCount(1, app(AlertEvaluator::class)->evaluateRule($rule, $this->at('12:10:00')));
    }
}

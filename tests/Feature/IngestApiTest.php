<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\MetricSample;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesObservabilityData;
use Tests\TestCase;

class IngestApiTest extends TestCase
{
    use MakesObservabilityData, RefreshDatabase;

    public function test_ingest_requires_a_token(): void
    {
        $this->postJson('/api/v1/errors', $this->errorPayload())->assertStatus(401);
        $this->postJson('/api/v1/metrics', ['metrics' => []])->assertStatus(401);
    }

    public function test_a_wrong_token_is_rejected(): void
    {
        $this->withToken('obs_not-a-real-token')->postJson('/api/v1/errors', $this->errorPayload())->assertStatus(401);
        $this->assertSame(0, Issue::count());
    }

    public function test_the_token_can_also_arrive_in_a_header(): void
    {
        $project = $this->makeProject();

        $this->withHeaders(['X-Observe-Token' => $project->token])->postJson('/api/v1/errors', $this->errorPayload())->assertCreated();
    }

    public function test_the_same_error_twice_is_one_issue_with_count_two(): void
    {
        $project = $this->makeProject();

        $first = $this->withToken($project->token)->postJson('/api/v1/errors', $this->errorPayload())->assertCreated()->json();
        $second = $this->withToken($project->token)->postJson('/api/v1/errors', $this->errorPayload())->assertCreated()->json();

        $this->assertSame(1, Issue::count());
        $this->assertSame($first['issue_id'], $second['issue_id']);
        $this->assertSame($first['fingerprint'], $second['fingerprint']);
        $this->assertSame(1, $first['occurrences']);
        $this->assertSame(2, $second['occurrences']);
        $this->assertSame(2, Issue::first()->occurrences);
    }

    public function test_errors_differing_only_by_a_changing_id_group_together(): void
    {
        $project = $this->makeProject();

        foreach ([4821, 77, 100002] as $id) {
            $this->withToken($project->token)->postJson('/api/v1/errors', $this->errorPayload(['message' => "Charge for order {$id} timed out after 30s"]))->assertCreated();
        }

        $this->assertSame(1, Issue::count());
        $this->assertSame(3, Issue::first()->occurrences);
    }

    public function test_a_different_exception_class_is_a_different_issue(): void
    {
        $project = $this->makeProject();

        $this->withToken($project->token)->postJson('/api/v1/errors', $this->errorPayload())->assertCreated();
        $this->withToken($project->token)->postJson('/api/v1/errors', $this->errorPayload(['exception_class' => 'App\\Services\\PaymentDeclined']))->assertCreated();

        $this->assertSame(2, Issue::count());
    }

    public function test_the_same_error_in_two_projects_stays_separate(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');

        $this->withToken($a->token)->postJson('/api/v1/errors', $this->errorPayload())->assertCreated();
        $this->withToken($b->token)->postJson('/api/v1/errors', $this->errorPayload())->assertCreated();

        $this->assertSame(2, Issue::count());
        $this->assertSame(1, Issue::where('project_id', $a->id)->count());
    }

    public function test_malformed_error_payloads_are_rejected(): void
    {
        $project = $this->makeProject();

        $this->withToken($project->token)->postJson('/api/v1/errors', [])->assertStatus(422)
            ->assertJsonValidationErrors(['exception_class', 'message', 'stack_trace']);
        $this->withToken($project->token)->postJson('/api/v1/errors', $this->errorPayload(['occurred_at' => 'not a date']))->assertStatus(422)->assertJsonValidationErrors('occurred_at');
        $this->withToken($project->token)->postJson('/api/v1/errors', $this->errorPayload(['release' => str_repeat('x', 65)]))->assertStatus(422)->assertJsonValidationErrors('release');
        $this->withToken($project->token)->postJson('/api/v1/errors', $this->errorPayload(['occurred_at' => now()->addDay()->toIso8601String()]))->assertStatus(422);

        $this->assertSame(0, Issue::count());
    }

    public function test_metrics_are_stored(): void
    {
        $project = $this->makeProject();

        $this->withToken($project->token)->postJson('/api/v1/metrics', ['metrics' => [
            ['endpoint' => 'GET /api/products', 'status' => 200, 'duration_ms' => 41.6],
            ['endpoint' => 'POST /api/orders', 'status' => 500, 'duration_ms' => 380],
        ]])->assertCreated()->assertJson(['accepted' => 2]);

        $this->assertSame(2, MetricSample::count());
        $this->assertSame(42, MetricSample::where('endpoint', 'GET /api/products')->value('duration_ms'));
    }

    public function test_malformed_metrics_are_rejected_and_nothing_is_stored(): void
    {
        $project = $this->makeProject();
        $post = fn (array $body) => $this->withToken($project->token)->postJson('/api/v1/metrics', $body);

        $post([])->assertStatus(422);
        $post(['metrics' => []])->assertStatus(422);
        $post(['metrics' => 'nope'])->assertStatus(422);
        $post(['metrics' => [['endpoint' => 'GET /', 'status' => 200, 'duration_ms' => -5]]])->assertStatus(422);
        $post(['metrics' => [['endpoint' => 'GET /', 'status' => 42, 'duration_ms' => 5]]])->assertStatus(422);
        $post(['metrics' => [['status' => 200, 'duration_ms' => 5]]])->assertStatus(422);
        $post(['metrics' => [['endpoint' => 'GET /', 'status' => 200, 'duration_ms' => 5], ['endpoint' => 'GET /', 'status' => 200]]])->assertStatus(422);
        $post(['metrics' => array_fill(0, 1001, ['endpoint' => 'GET /', 'status' => 200, 'duration_ms' => 5])])->assertStatus(422);

        $this->assertSame(0, MetricSample::count());
    }
}

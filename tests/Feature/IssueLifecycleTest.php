<?php

namespace Tests\Feature;

use App\Actions\ChangeIssueStatus;
use App\Actions\IngestError;
use App\Enums\IssueStatus;
use App\Models\ErrorSample;
use App\Models\Issue;
use App\Models\IssueBucket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MakesObservabilityData;
use Tests\TestCase;

class IssueLifecycleTest extends TestCase
{
    use MakesObservabilityData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
    }

    public function test_first_and_last_seen_and_releases_are_tracked(): void
    {
        $project = $this->makeProject();

        $this->ingestError($project, ['release' => 'v1.0.0'], now());
        $issue = $this->ingestError($project, ['release' => 'v1.1.0'], now()->addHours(2));

        $this->assertSame('2026-12-03 10:00:00', $issue->first_seen_at->toDateTimeString());
        $this->assertSame('2026-12-03 12:00:00', $issue->last_seen_at->toDateTimeString());
        $this->assertSame('v1.0.0', $issue->first_release);
        $this->assertSame('v1.1.0', $issue->last_release);
        $this->assertEqualsCanonicalizing(['v1.0.0', 'v1.1.0'], IssueBucket::pluck('release')->all());
    }

    public function test_a_late_arriving_old_error_does_not_overwrite_the_latest_details(): void
    {
        $project = $this->makeProject();

        $this->ingestError($project, ['message' => 'Charge for order 2 timed out', 'release' => 'v2'], now());
        $issue = $this->ingestError($project, ['message' => 'Charge for order 1 timed out', 'release' => 'v1'], now()->subDay());

        $this->assertSame(2, $issue->occurrences);
        $this->assertSame('Charge for order 2 timed out', $issue->latest_message);
        $this->assertSame('v2', $issue->last_release);
        $this->assertSame('2026-12-02 10:00:00', $issue->first_seen_at->toDateTimeString());
    }

    public function test_occurrences_in_the_same_minute_share_one_bucket(): void
    {
        $project = $this->makeProject();

        $this->ingestError($project, [], now());
        $this->ingestError($project, [], now()->addSeconds(30));
        $this->ingestError($project, [], now()->addMinutes(3));

        $this->assertSame(2, IssueBucket::count());
        $this->assertSame(3, (int) IssueBucket::sum('count'));
    }

    public function test_a_resolved_issue_that_recurs_reopens(): void
    {
        $project = $this->makeProject();
        $issue = $this->ingestError($project);

        app(ChangeIssueStatus::class)->handle($issue, IssueStatus::Resolved);
        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
        $this->assertNotNull($issue->fresh()->resolved_at);

        $again = $this->ingestError($project, [], now()->addMinute());

        $this->assertSame(IssueStatus::Open, $again->status);
        $this->assertNull($again->resolved_at);
        $this->assertSame(1, $again->reopened_count);
        $this->assertSame(2, $again->occurrences);
    }

    public function test_an_ignored_issue_stays_ignored_but_keeps_counting(): void
    {
        $project = $this->makeProject();
        $issue = $this->ingestError($project);
        app(ChangeIssueStatus::class)->handle($issue, IssueStatus::Ignored);

        $again = $this->ingestError($project, [], now()->addMinute());

        $this->assertSame(IssueStatus::Ignored, $again->status);
        $this->assertSame(0, $again->reopened_count);
        $this->assertSame(2, $again->occurrences);
    }

    public function test_a_thousand_reports_are_one_issue_and_only_recent_samples_are_kept(): void
    {
        $project = $this->makeProject();

        for ($i = 0; $i < 60; $i++) {
            $this->ingestError($project, ['message' => "Charge for order {$i} timed out after 30s", 'user_ref' => "user-{$i}"], now()->addSeconds($i));
        }

        $issue = Issue::sole();
        $this->assertSame(60, $issue->occurrences);
        $this->assertSame(IngestError::KEEP_SAMPLES, ErrorSample::count());
        $this->assertSame('user-59', ErrorSample::orderByDesc('occurred_at')->first()->user_ref);
        $this->assertSame('user-35', ErrorSample::orderBy('occurred_at')->first()->user_ref);
    }

    public function test_the_issue_keeps_the_latest_stack_trace(): void
    {
        $project = $this->makeProject();
        $this->ingestError($project, ['stack_trace' => self::PAY_TRACE], now());
        $newer = str_replace('(88)', '(120)', self::PAY_TRACE);

        $issue = $this->ingestError($project, ['stack_trace' => $newer], now()->addMinute());

        $this->assertSame($newer, $issue->latest_stack_trace);
        $this->assertSame(1, Issue::count());
    }
}

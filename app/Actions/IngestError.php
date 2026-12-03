<?php

namespace App\Actions;

use App\Enums\IssueStatus;
use App\Models\ErrorSample;
use App\Models\Issue;
use App\Models\IssueBucket;
use App\Models\Project;
use App\Services\Errors\Fingerprinter;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records one occurrence of an error. Identical errors share one issue row: the row keeps the counter,
 * first and last seen and the latest trace, per-minute buckets keep the timeline and releases, and only
 * the most recent samples are kept for per-occurrence detail.
 */
class IngestError
{
    public const KEEP_SAMPLES = 25;

    public function __construct(private readonly Fingerprinter $fingerprinter) {}

    /** @param array{exception_class:string,message:string,stack_trace:string,endpoint?:?string,release?:?string,user_ref?:?string,occurred_at?:?string} $data */
    public function handle(Project $project, array $data, ?CarbonInterface $now = null): Issue
    {
        $occurredAt = isset($data['occurred_at']) ? Carbon::parse($data['occurred_at'])->utc() : ($now ?? now())->copy()->utc();
        $fingerprint = $this->fingerprinter->fingerprint($data['exception_class'], $data['message'], $data['stack_trace']);

        return DB::transaction(function () use ($project, $data, $occurredAt, $fingerprint) {
            $issue = $this->findOrCreate($project, $fingerprint, $data, $occurredAt);

            $issue->occurrences++;
            $issue->first_seen_at = $occurredAt->lt($issue->first_seen_at) ? $occurredAt : $issue->first_seen_at;

            if ($occurredAt->gte($issue->last_seen_at)) {
                $issue->last_seen_at = $occurredAt;
                $issue->latest_message = $data['message'];
                $issue->latest_stack_trace = $data['stack_trace'];
                $issue->last_release = $data['release'] ?? $issue->last_release;
                $issue->last_endpoint = $data['endpoint'] ?? $issue->last_endpoint;
            }

            if ($issue->status === IssueStatus::Resolved) {
                $issue->status = IssueStatus::Open;
                $issue->resolved_at = null;
                $issue->reopened_count++;
            }

            $issue->save();

            $this->recordBucket($issue, $data['release'] ?? '', $occurredAt);
            $this->recordSample($issue, $data, $occurredAt);

            return $issue;
        });
    }

    private function findOrCreate(Project $project, string $fingerprint, array $data, CarbonInterface $occurredAt): Issue
    {
        $existing = Issue::where('project_id', $project->id)->where('fingerprint', $fingerprint)->lockForUpdate()->first();
        if ($existing) {
            return $existing;
        }

        $frame = $this->fingerprinter->topFrame($data['stack_trace']);

        try {
            return Issue::create([
                'project_id' => $project->id,
                'fingerprint' => $fingerprint,
                'exception_class' => $data['exception_class'],
                'title' => mb_substr($data['exception_class'].': '.strtok($data['message'], "\n"), 0, 500),
                'culprit' => $frame ? mb_substr(basename($frame->file).' in '.$frame->function, 0, 500) : null,
                'status' => IssueStatus::Open,
                'occurrences' => 0,
                'first_seen_at' => $occurredAt,
                'last_seen_at' => $occurredAt,
                'first_release' => $data['release'] ?? null,
                'last_release' => $data['release'] ?? null,
                'last_endpoint' => $data['endpoint'] ?? null,
                'latest_message' => $data['message'],
                'latest_stack_trace' => $data['stack_trace'],
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request created the same issue first.
            return Issue::where('project_id', $project->id)->where('fingerprint', $fingerprint)->lockForUpdate()->firstOrFail();
        }
    }

    private function recordBucket(Issue $issue, string $release, CarbonInterface $at): void
    {
        $minute = $at->copy()->startOfMinute()->format('Y-m-d H:i:s');

        $bucket = IssueBucket::firstOrCreate(
            ['issue_id' => $issue->id, 'release' => $release, 'bucket_at' => $minute],
            ['count' => 0],
        );
        $bucket->increment('count');
    }

    private function recordSample(Issue $issue, array $data, CarbonInterface $at): void
    {
        ErrorSample::create([
            'issue_id' => $issue->id,
            'message' => $data['message'],
            'endpoint' => $data['endpoint'] ?? null,
            'release' => $data['release'] ?? null,
            'user_ref' => $data['user_ref'] ?? null,
            'occurred_at' => $at,
        ]);

        $keep = ErrorSample::where('issue_id', $issue->id)->orderByDesc('occurred_at')->orderByDesc('id')->limit(self::KEEP_SAMPLES)->pluck('id');
        ErrorSample::where('issue_id', $issue->id)->whereNotIn('id', $keep)->delete();
    }
}

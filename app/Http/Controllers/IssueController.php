<?php

namespace App\Http\Controllers;

use App\Actions\ChangeIssueStatus;
use App\Enums\IssueStatus;
use App\Enums\Period;
use App\Http\Requests\UpdateIssueStatusRequest;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class IssueController extends Controller
{
    public function index(Request $request, Project $project): View
    {
        Gate::authorize('view', $project);

        $status = IssueStatus::tryFrom((string) $request->query('status', 'open'));
        $q = trim((string) $request->query('q', ''));

        $issues = $project->issues()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('title', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('culprit', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderByDesc('last_seen_at')
            ->paginate(20)
            ->withQueryString();

        $counts = $project->issues()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('issues.index', compact('project', 'issues', 'status', 'q', 'counts'));
    }

    public function show(Request $request, Project $project, Issue $issue): View
    {
        Gate::authorize('view', $issue);

        $period = Period::fromInput($request->query('period'));
        $now = now()->utc();
        $from = $period->start($now);
        $size = $period->bucketMinutes() * 60;

        $perBucket = [];
        foreach ($issue->buckets()->where('bucket_at', '>=', $from->format('Y-m-d H:i:s'))->get() as $b) {
            $key = intdiv($b->bucket_at->getTimestamp(), $size) * $size;
            $perBucket[$key] = ($perBucket[$key] ?? 0) + $b->count;
        }
        $timeline = [];
        for ($t = intdiv($from->getTimestamp(), $size) * $size; $t <= $now->getTimestamp(); $t += $size) {
            $timeline[] = ['at' => Carbon::createFromTimestampUTC($t), 'count' => $perBucket[$t] ?? 0];
        }

        $releases = $issue->buckets()
            ->selectRaw('release, sum(count) as total, min(bucket_at) as first_at, max(bucket_at) as last_at')
            ->groupBy('release')
            ->orderByDesc('last_at')
            ->get();

        return view('issues.show', [
            'project' => $project,
            'issue' => $issue,
            'period' => $period,
            'timeline' => $timeline,
            'releases' => $releases,
            'samples' => $issue->samples()->orderByDesc('occurred_at')->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function update(UpdateIssueStatusRequest $request, Project $project, Issue $issue, ChangeIssueStatus $change): RedirectResponse
    {
        Gate::authorize('update', $issue);

        $change->handle($issue, IssueStatus::from($request->validated('status')));

        return back()->with('status', 'Issue marked '.$issue->status->value.'.');
    }
}

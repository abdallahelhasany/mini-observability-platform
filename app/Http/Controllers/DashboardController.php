<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Enums\Period;
use App\Models\AlertEvent;
use App\Models\AlertState;
use App\Models\Project;
use App\Services\Metrics\MetricsAggregator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function show(Request $request, Project $project, MetricsAggregator $metrics): View
    {
        Gate::authorize('view', $project);

        $period = Period::fromInput($request->query('period'));
        $now = now()->utc();
        $from = $period->start($now);

        return view('dashboard', [
            'project' => $project,
            'period' => $period,
            'overall' => $metrics->overall($project, $from, $now),
            'endpoints' => $metrics->byEndpoint($project, $from, $now),
            'trend' => $metrics->trend($project, $from, $now, $period->bucketMinutes()),
            'openIssues' => $project->issues()->where('status', IssueStatus::Open)->orderByDesc('last_seen_at')->limit(5)->get(),
            'openIssueCount' => $project->issues()->where('status', IssueStatus::Open)->count(),
            'firingCount' => AlertState::where('firing', true)->whereHas('rule', fn ($q) => $q->where('project_id', $project->id))->count(),
            'recentAlerts' => AlertEvent::whereHas('rule', fn ($q) => $q->where('project_id', $project->id))->with('rule')->latest('occurred_at')->limit(5)->get(),
        ]);
    }
}

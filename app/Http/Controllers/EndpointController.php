<?php

namespace App\Http\Controllers;

use App\Enums\Period;
use App\Models\Project;
use App\Services\Metrics\MetricsAggregator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EndpointController extends Controller
{
    public function show(Request $request, Project $project, MetricsAggregator $metrics): View
    {
        Gate::authorize('view', $project);

        $endpoint = (string) $request->query('endpoint', '');
        abort_if($endpoint === '', 404);

        $period = Period::fromInput($request->query('period'));
        $now = now()->utc();
        $from = $period->start($now);

        return view('endpoint', [
            'project' => $project,
            'period' => $period,
            'endpoint' => $endpoint,
            'stats' => $metrics->overall($project, $from, $now, $endpoint),
            'trend' => $metrics->trend($project, $from, $now, $period->bucketMinutes(), $endpoint),
        ]);
    }
}

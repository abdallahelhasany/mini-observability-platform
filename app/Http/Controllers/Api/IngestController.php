<?php

namespace App\Http\Controllers\Api;

use App\Actions\IngestError;
use App\Actions\IngestMetrics;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreErrorRequest;
use App\Http\Requests\Api\StoreMetricsRequest;
use App\Models\Project;
use App\Services\Alerts\AlertEvaluator;
use Illuminate\Http\JsonResponse;

class IngestController extends Controller
{
    public function __construct(private readonly AlertEvaluator $alerts) {}

    public function error(StoreErrorRequest $request, IngestError $ingest): JsonResponse
    {
        /** @var Project $project */
        $project = $request->attributes->get('project');

        $issue = $ingest->handle($project, $request->validated());
        $this->alerts->evaluateProject($project);

        return response()->json([
            'issue_id' => $issue->id,
            'fingerprint' => $issue->fingerprint,
            'occurrences' => $issue->occurrences,
            'status' => $issue->status->value,
        ], 201);
    }

    public function metrics(StoreMetricsRequest $request, IngestMetrics $ingest): JsonResponse
    {
        /** @var Project $project */
        $project = $request->attributes->get('project');

        $stored = $ingest->handle($project, $request->validated('metrics'));
        $this->alerts->evaluateProject($project);

        return response()->json(['accepted' => $stored], 201);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Demo\DemoFaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

class DemoController extends Controller
{
    public function show(Project $project): View
    {
        Gate::authorize('update', $project);

        return view('demo', ['project' => $project]);
    }

    /** Real work for the demo client to time: sleeps a little, optionally returns a 500. */
    public function work(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $delay = min(max((int) $request->query('delay', 40), 0), 3000);
        usleep($delay * 1000);

        return response()->json(['ok' => true, 'delay_ms' => $delay], $request->boolean('fail') ? 500 : 200);
    }

    /** Runs failing application code, catches the real exception and returns its details for the client to report. */
    public function fail(Request $request, Project $project, DemoFaults $faults): JsonResponse
    {
        Gate::authorize('update', $project);

        $kind = in_array($request->input('kind'), DemoFaults::KINDS, true) ? $request->input('kind') : 'payment';
        $orderId = random_int(1000, 99999);

        try {
            $faults->raise($kind, $orderId);
        } catch (Throwable $e) {
            return response()->json([
                'exception_class' => $e::class,
                'message' => $e->getMessage(),
                'stack_trace' => $e->getTraceAsString(),
                'endpoint' => 'POST /orders/'.$orderId.'/pay',
            ]);
        }
    }
}

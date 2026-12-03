<?php

namespace App\Actions;

use App\Models\MetricSample;
use App\Models\Project;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class IngestMetrics
{
    /**
     * @param  list<array{endpoint:string,status:int,duration_ms:int|float,recorded_at?:?string}>  $samples
     * @return int number of samples stored
     */
    public function handle(Project $project, array $samples, ?CarbonInterface $now = null): int
    {
        $default = ($now ?? now())->copy()->utc();

        $rows = array_map(fn (array $s) => [
            'project_id' => $project->id,
            'endpoint' => $s['endpoint'],
            'status' => (int) $s['status'],
            'duration_ms' => (int) round($s['duration_ms']),
            'recorded_at' => (isset($s['recorded_at']) ? Carbon::parse($s['recorded_at'])->utc() : $default)->format('Y-m-d H:i:s'),
        ], $samples);

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 200) as $chunk) {
                MetricSample::insert($chunk);
            }
        });

        return count($rows);
    }
}

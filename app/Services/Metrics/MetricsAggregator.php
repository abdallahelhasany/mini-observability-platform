<?php

namespace App\Services\Metrics;

use App\Models\MetricSample;
use App\Models\Project;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Reads stored samples for a time range and turns them into request rate, p50, p95 and error rate.
 * Ranges include both ends: from <= recorded_at <= to. Percentiles are computed in PHP so the same
 * code path works on sqlite and MySQL.
 */
class MetricsAggregator
{
    public function __construct(private readonly SampleSummarizer $summarizer) {}

    /** @return array{requests:int,errors:int,error_rate:float,rate_per_minute:float,avg:?float,p50:?float,p95:?float} */
    public function overall(Project $project, CarbonInterface $from, CarbonInterface $to, ?string $endpoint = null): array
    {
        return $this->summarizer->summarize(
            $this->samples($project, $from, $to, $endpoint),
            $this->minutesBetween($from, $to),
        );
    }

    /**
     * One row per endpoint, busiest first.
     *
     * @return list<array<string,mixed>>
     */
    public function byEndpoint(Project $project, CarbonInterface $from, CarbonInterface $to): array
    {
        $groups = [];
        foreach ($this->samples($project, $from, $to) as $sample) {
            $groups[$sample['endpoint']][] = $sample;
        }

        $minutes = $this->minutesBetween($from, $to);
        $rows = [];
        foreach ($groups as $endpoint => $samples) {
            $rows[] = ['endpoint' => (string) $endpoint] + $this->summarizer->summarize($samples, $minutes);
        }

        usort($rows, fn ($a, $b) => [$b['requests'], $a['endpoint']] <=> [$a['requests'], $b['endpoint']]);

        return $rows;
    }

    /**
     * Fixed-width buckets covering the range, including empty ones.
     *
     * @return list<array{at:CarbonInterface,requests:int,errors:int,error_rate:float,p50:?float,p95:?float}>
     */
    public function trend(Project $project, CarbonInterface $from, CarbonInterface $to, int $bucketMinutes, ?string $endpoint = null): array
    {
        $size = $bucketMinutes * 60;
        $first = intdiv($from->getTimestamp(), $size) * $size;
        $last = intdiv($to->getTimestamp(), $size) * $size;

        $grouped = [];
        foreach ($this->samples($project, $from, $to, $endpoint) as $sample) {
            $key = intdiv($sample['ts'], $size) * $size;
            $grouped[$key][] = $sample;
        }

        $buckets = [];
        for ($t = $first; $t <= $last; $t += $size) {
            $s = $this->summarizer->summarize($grouped[$t] ?? [], $bucketMinutes);
            $buckets[] = [
                'at' => Carbon::createFromTimestampUTC($t),
                'requests' => $s['requests'],
                'errors' => $s['errors'],
                'error_rate' => $s['error_rate'],
                'p50' => $s['p50'],
                'p95' => $s['p95'],
            ];
        }

        return $buckets;
    }

    /** @return \Generator<int,array{endpoint:string,status:int,duration_ms:int,ts:int}> */
    private function samples(Project $project, CarbonInterface $from, CarbonInterface $to, ?string $endpoint = null): \Generator
    {
        $query = MetricSample::query()
            ->where('project_id', $project->id)
            ->where('recorded_at', '>=', $from->copy()->utc()->format('Y-m-d H:i:s'))
            ->where('recorded_at', '<=', $to->copy()->utc()->format('Y-m-d H:i:s'))
            ->select(['endpoint', 'status', 'duration_ms', 'recorded_at']);

        if ($endpoint !== null) {
            $query->where('endpoint', $endpoint);
        }

        foreach ($query->cursor() as $row) {
            yield [
                'endpoint' => $row->endpoint,
                'status' => (int) $row->status,
                'duration_ms' => (int) $row->duration_ms,
                'ts' => $row->recorded_at->getTimestamp(),
            ];
        }
    }

    private function minutesBetween(CarbonInterface $from, CarbonInterface $to): float
    {
        return max(1.0, ($to->getTimestamp() - $from->getTimestamp()) / 60);
    }
}

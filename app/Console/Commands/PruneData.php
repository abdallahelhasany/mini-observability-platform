<?php

namespace App\Console\Commands;

use App\Models\AlertEvent;
use App\Models\IssueBucket;
use App\Models\MetricSample;
use Illuminate\Console\Command;

class PruneData extends Command
{
    protected $signature = 'observe:prune';

    protected $description = 'Delete metric samples, issue buckets and alert events older than the configured retention';

    public function handle(): int
    {
        $r = config('observe.retention');
        $fmt = 'Y-m-d H:i:s';

        $samples = MetricSample::where('recorded_at', '<', now()->subDays($r['metric_samples_days'])->utc()->format($fmt))->delete();
        $buckets = IssueBucket::where('bucket_at', '<', now()->subDays($r['issue_buckets_days'])->utc()->format($fmt))->delete();
        $alerts = AlertEvent::where('occurred_at', '<', now()->subDays($r['alert_events_days'])->utc()->format($fmt))->delete();

        $this->info("Pruned {$samples} samples, {$buckets} issue buckets, {$alerts} alert events.");

        return self::SUCCESS;
    }
}

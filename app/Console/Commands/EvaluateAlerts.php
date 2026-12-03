<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Alerts\AlertEvaluator;
use Illuminate\Console\Command;

class EvaluateAlerts extends Command
{
    protected $signature = 'observe:evaluate-alerts';

    protected $description = 'Evaluate every enabled alert rule, so recoveries are noticed even when nothing is being ingested';

    public function handle(AlertEvaluator $evaluator): int
    {
        $count = 0;
        foreach (Project::cursor() as $project) {
            $count += count($evaluator->evaluateProject($project));
        }

        $this->info("{$count} alert events recorded.");

        return self::SUCCESS;
    }
}

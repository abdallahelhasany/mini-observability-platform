<?php

namespace Tests\Concerns;

use App\Actions\CreateProject;
use App\Actions\IngestError;
use App\Actions\IngestMetrics;
use App\Enums\AlertType;
use App\Models\AlertRule;
use App\Models\Issue;
use App\Models\Project;
use Carbon\CarbonInterface;

trait MakesObservabilityData
{
    protected const PAY_TRACE = "#0 /srv/shop/releases/41/app/Services/PaymentGateway.php(88): App\\Services\\PaymentGateway->request()\n#1 /srv/shop/releases/41/app/Http/Controllers/PayController.php(31): App\\Services\\PaymentGateway->charge()\n#2 {main}";

    protected function makeProject(string $name = 'Shop API'): Project
    {
        return app(CreateProject::class)->handle($name);
    }

    /** @param array<string,mixed> $overrides */
    protected function errorPayload(array $overrides = []): array
    {
        return array_replace([
            'exception_class' => 'App\\Services\\PaymentTimeout',
            'message' => 'Charge for order 4821 timed out after 30s',
            'stack_trace' => self::PAY_TRACE,
            'endpoint' => 'POST /api/orders/{id}/pay',
            'release' => 'v1.0.0',
            'user_ref' => 'user-7',
        ], $overrides);
    }

    protected function ingestError(Project $project, array $overrides = [], ?CarbonInterface $at = null): Issue
    {
        return app(IngestError::class)->handle($project, $this->errorPayload($overrides), $at);
    }

    /** @param list<array{endpoint?:string,status?:int,duration_ms?:int|float,recorded_at?:string}> $rows */
    protected function ingestMetrics(Project $project, array $rows, ?CarbonInterface $at = null): void
    {
        $rows = array_map(fn ($r) => $r + ['endpoint' => 'GET /api/products', 'status' => 200, 'duration_ms' => 50], $rows);
        app(IngestMetrics::class)->handle($project, $rows, $at);
    }

    protected function makeRule(Project $project, AlertType $type, float $threshold, int $window = 15, array $extra = []): AlertRule
    {
        return $project->alertRules()->create($extra + [
            'name' => $type->label(),
            'type' => $type,
            'threshold' => $threshold,
            'window_minutes' => $window,
            'min_requests' => 10,
        ]);
    }
}

<?php

namespace Database\Seeders;

use App\Actions\CreateProject;
use App\Actions\IngestError;
use App\Actions\IngestMetrics;
use App\Enums\AlertType;
use App\Models\User;
use App\Services\Alerts\AlertEvaluator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Seeds two users, one project, 24 hours of request samples, a handful of issues over two releases
 * and three alert rules. Everything goes through the same actions the ingest API uses.
 */
class DatabaseSeeder extends Seeder
{
    public function run(CreateProject $projects, IngestError $errors, IngestMetrics $metrics, AlertEvaluator $alerts): void
    {
        $password = config('observe.demo_password') ?: Str::random(16);

        User::updateOrCreate(['email' => 'admin@example.test'], ['name' => 'Demo Admin', 'role' => 'admin', 'password' => $password]);
        User::updateOrCreate(['email' => 'viewer@example.test'], ['name' => 'Demo Viewer', 'role' => 'viewer', 'password' => $password]);

        $project = $projects->handle('Shop API');
        $now = Carbon::now()->utc()->startOfMinute();

        mt_srand(30);
        $endpoints = [
            'GET /api/products' => [60, 28, 0.004],
            'POST /api/orders' => [24, 120, 0.03],
            'POST /api/orders/{id}/pay' => [14, 240, 0.07],
            'GET /api/orders/{id}' => [30, 45, 0.006],
            'POST /api/login' => [8, 90, 0.01],
        ];

        $samples = [];
        for ($m = 24 * 60; $m >= 0; $m--) {
            $at = $now->copy()->subMinutes($m);
            $busy = 0.6 + 0.4 * sin(($at->hour - 6) / 24 * 2 * M_PI);
            foreach ($endpoints as $endpoint => [$perMin, $base, $errRate]) {
                $n = (int) round($perMin / 6 * max($busy, 0.15));
                $incident = $endpoint === 'POST /api/orders/{id}/pay' && $m < 50 && $m > 25;
                for ($i = 0; $i < $n; $i++) {
                    $failed = mt_rand(0, 10000) / 10000 < ($incident ? 0.32 : $errRate);
                    $latency = (int) ($base * (0.6 + mt_rand(0, 100) / 100) * ($incident ? 3.2 : 1) * (mt_rand(0, 100) > 96 ? 4 : 1));
                    $samples[] = [
                        'endpoint' => $endpoint,
                        'status' => $failed ? 500 : (mt_rand(0, 100) > 97 ? 404 : 200),
                        'duration_ms' => $latency,
                        'recorded_at' => $at->copy()->addSeconds(mt_rand(0, 59))->toIso8601String(),
                    ];
                }
            }
        }
        foreach (array_chunk($samples, 1000) as $chunk) {
            $metrics->handle($project, $chunk, $now);
        }

        $payTrace = "#0 /srv/shop/releases/41/app/Services/PaymentGateway.php(88): App\\Services\\PaymentGateway->request()\n#1 /srv/shop/releases/41/app/Http/Controllers/PayController.php(31): App\\Services\\PaymentGateway->charge()\n#2 /srv/shop/releases/41/vendor/laravel/framework/src/Illuminate/Routing/Controller.php(54): App\\Http\\Controllers\\PayController->store()\n#3 {main}";
        $stockTrace = "#0 /srv/shop/releases/42/app/Services/Warehouse.php(57): App\\Services\\Warehouse->reserve()\n#1 /srv/shop/releases/42/app/Actions/PlaceOrder.php(40): App\\Services\\Warehouse->hold()\n#2 {main}";
        $jsTrace = "TypeError: Cannot read properties of undefined (reading 'items')\n    at renderCart (/srv/web/releases/42/app/cart.js:88:17)\n    at onClick (/srv/web/releases/42/app/cart.js:130:5)";

        $fire = function (string $class, string $message, string $trace, string $endpoint, string $release, int $count, int $fromMinutes, int $toMinutes) use ($errors, $project, $now) {
            for ($i = 0; $i < $count; $i++) {
                $minute = mt_rand($toMinutes, $fromMinutes);
                $errors->handle($project, [
                    'exception_class' => $class,
                    'message' => sprintf($message, mt_rand(1000, 99999)),
                    'stack_trace' => $trace,
                    'endpoint' => $endpoint,
                    'release' => $release,
                    'user_ref' => 'user-'.mt_rand(100, 460),
                    'occurred_at' => $now->copy()->subMinutes($minute)->toIso8601String(),
                ]);
            }
        };

        $fire('App\\Services\\Demo\\PaymentGatewayTimeout', 'Charge for order %d timed out after 30s waiting for the payment gateway', $payTrace, 'POST /api/orders/{id}/pay', 'v1.41.0', 120, 700, 51);
        $fire('App\\Services\\Demo\\PaymentGatewayTimeout', 'Charge for order %d timed out after 30s waiting for the payment gateway', $payTrace, 'POST /api/orders/{id}/pay', 'v1.42.0', 64, 50, 26);
        $fire('RuntimeException', 'Could not reserve stock for order %d: warehouse 7 returned status 503', $stockTrace, 'POST /api/orders', 'v1.42.0', 18, 300, 20);
        $fire('TypeError', "Cannot read properties of undefined (reading 'items') for cart %d", $jsTrace, 'GET /cart', 'v1.42.0', 9, 200, 15);

        $project->alertRules()->createMany([
            ['name' => 'Error rate above 5%', 'type' => AlertType::ErrorRate, 'threshold' => 5, 'window_minutes' => 15, 'min_requests' => 30],
            ['name' => 'Checkout p95 above 800 ms', 'type' => AlertType::P95Latency, 'endpoint' => 'POST /api/orders/{id}/pay', 'threshold' => 800, 'window_minutes' => 15, 'min_requests' => 20],
            ['name' => 'Issue spike', 'type' => AlertType::IssueFrequency, 'threshold' => 25, 'window_minutes' => 30],
        ]);

        // Replay the incident hour by hour so the alert history shows a real fired and recovered pair.
        foreach (range(64, 0, -2) as $minutesAgo) {
            $alerts->evaluateProject($project, $now->copy()->subMinutes($minutesAgo));
        }

        $this->command?->info('Demo login: admin@example.test (admin) or viewer@example.test (read only).');
        $this->command?->info('Password: '.$password);
        $this->command?->info('Ingest token for "Shop API": '.$project->token);
    }
}

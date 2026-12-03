<?php

namespace Tests\Feature;

use App\Enums\AlertType;
use App\Enums\IssueStatus;
use App\Models\AlertRule;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MakesObservabilityData;
use Tests\TestCase;

class DashboardAccessTest extends TestCase
{
    use MakesObservabilityData, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $project = $this->makeProject();

        $this->get('/')->assertRedirect('/login');
        $this->get("/p/{$project->slug}")->assertRedirect('/login');
        $this->get("/p/{$project->slug}/issues")->assertRedirect('/login');
    }

    public function test_login_works_and_bad_credentials_fail(): void
    {
        $user = User::factory()->create(['password' => 'correct horse battery']);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'correct horse battery'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_is_throttled(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'nope']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'nope'])->assertStatus(429);
    }

    public function test_the_dashboard_shows_endpoint_metrics_for_the_chosen_period(): void
    {
        Carbon::setTestNow('2026-12-03 12:00:00');
        $project = $this->makeProject('Shop API');
        $this->ingestMetrics($project, [
            ['endpoint' => 'GET /api/products', 'duration_ms' => 80, 'recorded_at' => '2026-12-03 11:50:00'],
            ['endpoint' => 'POST /api/orders', 'status' => 500, 'duration_ms' => 300, 'recorded_at' => '2026-12-03 11:55:00'],
            ['endpoint' => 'GET /old', 'duration_ms' => 10, 'recorded_at' => '2026-12-01 09:00:00'],
        ]);

        $this->actingAs(User::factory()->create())->get("/p/{$project->slug}?period=1h")
            ->assertOk()->assertSee('GET /api/products')->assertSee('POST /api/orders')->assertDontSee('GET /old')
            ->assertSee('Abdallah Elhasany | عبدالله الحسني', false);

        $this->get("/p/{$project->slug}?period=7d")->assertOk()->assertSee('GET /old');
        $this->get("/p/{$project->slug}?period=bogus")->assertOk()->assertSee('Last 24 hours');
    }

    public function test_the_endpoint_page_needs_an_endpoint(): void
    {
        $project = $this->makeProject();
        $this->actingAs(User::factory()->create());

        $this->get("/p/{$project->slug}/endpoint")->assertNotFound();
        $this->get("/p/{$project->slug}/endpoint?endpoint=GET+/x")->assertOk()->assertSee('GET /x');
    }

    public function test_the_issue_list_and_page_show_the_grouped_issue(): void
    {
        $project = $this->makeProject();
        $this->ingestError($project, ['message' => 'Charge for order 1 timed out']);
        $issue = $this->ingestError($project, ['message' => 'Charge for order 2 timed out']);
        $this->actingAs(User::factory()->create());

        $this->get("/p/{$project->slug}/issues")->assertOk()->assertSee('PaymentTimeout')->assertSee('>2<', false);
        $this->get("/p/{$project->slug}/issues?q=nomatch")->assertOk()->assertDontSee('PaymentTimeout');
        $this->get("/p/{$project->slug}/issues/{$issue->id}")->assertOk()->assertSee('PaymentGateway->request()')->assertSee('v1.0.0');
    }

    public function test_an_issue_cannot_be_opened_through_another_project(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $issue = $this->ingestError($a);
        $this->actingAs(User::factory()->create());

        $this->get("/p/{$b->slug}/issues/{$issue->id}")->assertNotFound();
    }

    public function test_viewers_cannot_change_issue_status_but_admins_can(): void
    {
        $project = $this->makeProject();
        $issue = $this->ingestError($project);
        $url = "/p/{$project->slug}/issues/{$issue->id}/status";

        $this->actingAs(User::factory()->create())->patch($url, ['status' => 'resolved'])->assertForbidden();
        $this->assertSame(IssueStatus::Open, $issue->fresh()->status);

        $this->actingAs($this->admin())->patch($url, ['status' => 'resolved'])->assertRedirect();
        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);

        $this->patch($url, ['status' => 'bogus'])->assertSessionHasErrors('status');
    }

    public function test_alert_rule_management_is_admin_only_and_validated(): void
    {
        $project = $this->makeProject();
        $payload = ['name' => 'High errors', 'type' => 'error_rate', 'threshold' => 5, 'window_minutes' => 15, 'min_requests' => 20];

        $this->actingAs(User::factory()->create())->post("/p/{$project->slug}/alerts", $payload)->assertForbidden();
        $this->get("/p/{$project->slug}/alerts")->assertOk();
        $this->assertSame(0, AlertRule::count());

        $this->actingAs($this->admin())->post("/p/{$project->slug}/alerts", $payload)->assertRedirect();
        $this->assertSame(1, AlertRule::count());
        $this->assertSame(AlertType::ErrorRate, AlertRule::first()->type);

        $this->post("/p/{$project->slug}/alerts", ['type' => 'error_rate', 'threshold' => 150, 'window_minutes' => 0])
            ->assertSessionHasErrors(['name', 'threshold', 'window_minutes']);
        $this->post("/p/{$project->slug}/alerts", ['name' => 'x', 'type' => 'nope', 'threshold' => 1, 'window_minutes' => 5])->assertSessionHasErrors('type');
    }

    public function test_admins_can_pause_and_delete_rules(): void
    {
        $project = $this->makeProject();
        $rule = $this->makeRule($project, AlertType::ErrorRate, 5);
        $this->actingAs($this->admin());

        $this->patch("/p/{$project->slug}/alerts/{$rule->id}/toggle")->assertRedirect();
        $this->assertFalse($rule->fresh()->enabled);

        $this->delete("/p/{$project->slug}/alerts/{$rule->id}")->assertRedirect();
        $this->assertSame(0, AlertRule::count());
    }

    public function test_rotating_a_token_invalidates_the_old_one(): void
    {
        $project = $this->makeProject();
        $old = $project->token;

        $this->actingAs(User::factory()->create())->post("/projects/{$project->id}/token")->assertNotFound();
        $this->post("/projects/{$project->slug}/token")->assertForbidden();

        $this->actingAs($this->admin())->post("/projects/{$project->slug}/token")->assertRedirect('/projects');

        $this->withToken($old)->postJson('/api/v1/errors', $this->errorPayload())->assertStatus(401);
        $this->withToken($project->fresh()->token)->postJson('/api/v1/errors', $this->errorPayload())->assertCreated();
    }

    public function test_projects_can_be_created_by_admins_only(): void
    {
        $this->actingAs(User::factory()->create())->post('/projects', ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($this->admin())->post('/projects', ['name' => 'Billing Service'])->assertRedirect('/projects');
        $this->post('/projects', ['name' => 'Billing Service'])->assertRedirect(); // slug collision gets a suffix

        $this->assertSame(['billing-service', 'billing-service-2'], Project::orderBy('id')->pluck('slug')->all());
        $this->post('/projects', ['name' => ''])->assertSessionHasErrors('name');
    }

    public function test_the_project_token_is_stored_encrypted(): void
    {
        $project = $this->makeProject();

        $raw = \DB::table('projects')->where('id', $project->id)->value('token');
        $this->assertStringNotContainsString($project->token, $raw);
        $this->assertSame($project->token, Project::find($project->id)->token);
    }

    public function test_the_demo_client_is_admin_only_and_reports_real_exceptions(): void
    {
        $project = $this->makeProject();

        $this->actingAs(User::factory()->create())->get("/p/{$project->slug}/demo")->assertForbidden();

        $this->actingAs($this->admin())->get("/p/{$project->slug}/demo")->assertOk()->assertSee($project->token, false);

        $failure = $this->postJson("/p/{$project->slug}/demo/fail", ['kind' => 'payment'])->assertOk()->json();
        $this->assertSame('App\\Services\\Demo\\PaymentGatewayTimeout', $failure['exception_class']);
        $this->assertStringContainsString('DemoFaults', $failure['stack_trace']);

        // The trace the demo produces is accepted by the ingest API and groups on repeat.
        foreach ([1, 2] as $_) {
            $f = $this->postJson("/p/{$project->slug}/demo/fail", ['kind' => 'payment'])->json();
            $this->withToken($project->token)->postJson('/api/v1/errors', $f)->assertCreated();
        }
        $this->assertSame(1, $project->issues()->count());
        $this->assertSame(2, $project->issues()->first()->occurrences);

        $this->get("/p/{$project->slug}/demo/work?delay=1&fail=1")->assertStatus(500);
        $this->get("/p/{$project->slug}/demo/work?delay=1")->assertOk();
    }

    public function test_unknown_pages_use_the_themed_error_page(): void
    {
        $this->get('/nowhere')->assertNotFound()->assertSee('We could not find that page')->assertSee('Abdallah Elhasany | عبدالله الحسني', false);
    }

    public function test_the_stylesheet_is_built_not_loaded_from_a_cdn(): void
    {
        $project = $this->makeProject();
        $html = $this->actingAs(User::factory()->create())->get("/p/{$project->slug}")->assertOk()->getContent();

        $this->assertStringNotContainsString('cdn.tailwindcss.com', $html);
        $this->assertStringContainsString('build/assets/app-', $html);
    }
}

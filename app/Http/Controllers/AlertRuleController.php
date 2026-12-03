<?php

namespace App\Http\Controllers;

use App\Enums\AlertType;
use App\Http\Requests\StoreAlertRuleRequest;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Models\AlertState;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AlertRuleController extends Controller
{
    public function index(Project $project): View
    {
        Gate::authorize('view', $project);

        $rules = $project->alertRules()->orderBy('id')->get();
        $firing = AlertState::whereIn('alert_rule_id', $rules->pluck('id'))->where('firing', true)->get()->groupBy('alert_rule_id');

        return view('alerts.index', [
            'project' => $project,
            'rules' => $rules,
            'firing' => $firing,
            'events' => AlertEvent::whereIn('alert_rule_id', $rules->pluck('id'))->with('rule')->latest('occurred_at')->latest('id')->limit(30)->get(),
            'types' => AlertType::cases(),
        ]);
    }

    public function store(StoreAlertRuleRequest $request, Project $project): RedirectResponse
    {
        Gate::authorize('create', AlertRule::class);

        $data = $request->validated();
        $type = AlertType::from($data['type']);

        $project->alertRules()->create([
            'name' => $data['name'],
            'type' => $type,
            'endpoint' => $type === AlertType::IssueFrequency ? null : ($data['endpoint'] ?? null),
            'threshold' => $data['threshold'],
            'window_minutes' => $data['window_minutes'],
            'min_requests' => $data['min_requests'] ?? 10,
        ]);

        return back()->with('status', 'Alert rule created.');
    }

    public function toggle(Project $project, AlertRule $alertRule): RedirectResponse
    {
        Gate::authorize('update', $alertRule);

        $alertRule->update(['enabled' => ! $alertRule->enabled]);

        return back()->with('status', 'Rule '.($alertRule->enabled ? 'enabled' : 'paused').'.');
    }

    public function destroy(Project $project, AlertRule $alertRule): RedirectResponse
    {
        Gate::authorize('delete', $alertRule);

        $alertRule->delete();

        return back()->with('status', 'Rule deleted.');
    }
}

<?php

namespace App\Services\Alerts;

use App\Enums\AlertType;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Models\AlertState;
use App\Models\Issue;
use App\Models\IssueBucket;
use App\Models\Project;
use App\Services\Metrics\MetricsAggregator;
use Carbon\CarbonInterface;

/**
 * Evaluates alert rules against the data in each rule's trailing window.
 *
 * A rule moves ok -> firing when its condition is breached and firing -> ok when it clears. Only those
 * transitions produce an event (a "fired" event with the numbers, later a "recovered" one), so a rule that
 * stays breached does not fire again on every ingest. As a second guard, at most one event of each kind is
 * stored per rule, subject and window (unique key), so a rule flapping inside one window stays quiet.
 */
class AlertEvaluator
{
    public function __construct(
        private readonly MetricsAggregator $metrics,
        private readonly AlertNotifier $notifier,
    ) {}

    /** @return list<AlertEvent> */
    public function evaluateProject(Project $project, ?CarbonInterface $now = null): array
    {
        $events = [];
        foreach ($project->alertRules()->where('enabled', true)->get() as $rule) {
            array_push($events, ...$this->evaluateRule($rule, $now));
        }

        return $events;
    }

    /** @return list<AlertEvent> */
    public function evaluateRule(AlertRule $rule, ?CarbonInterface $now = null): array
    {
        $now = ($now ?? now())->copy()->utc();

        $events = $rule->type === AlertType::IssueFrequency
            ? $this->evaluateIssueRule($rule, $now)
            : $this->evaluateMetricRule($rule, $now);

        return array_values(array_filter($events));
    }

    /** @return list<?AlertEvent> */
    private function evaluateMetricRule(AlertRule $rule, CarbonInterface $now): array
    {
        $from = $now->copy()->subMinutes($rule->window_minutes);
        $stats = $this->metrics->overall($rule->project, $from, $now, $rule->endpoint ?: null);
        $scope = $rule->endpoint ?: 'all endpoints';
        $enough = $stats['requests'] >= $rule->min_requests;

        if ($rule->type === AlertType::ErrorRate) {
            $observed = $stats['error_rate'];
            $breached = $enough && $observed > $rule->threshold;
            $fired = sprintf('Error rate on %s is %s%% (threshold %s%%): %d errors in %d requests over the last %d min.',
                $scope, $this->num($observed), $this->num($rule->threshold), $stats['errors'], $stats['requests'], $rule->window_minutes);
            $recovered = sprintf('Error rate on %s is back to %s%% (threshold %s%%) over the last %d min, %d requests.',
                $scope, $this->num($observed), $this->num($rule->threshold), $rule->window_minutes, $stats['requests']);
        } else {
            $observed = (float) ($stats['p95'] ?? 0);
            $breached = $enough && $observed > $rule->threshold;
            $fired = sprintf('p95 latency on %s is %s ms (threshold %s ms) over the last %d min, %d requests.',
                $scope, $this->num($observed), $this->num($rule->threshold), $rule->window_minutes, $stats['requests']);
            $recovered = sprintf('p95 latency on %s is back to %s ms (threshold %s ms) over the last %d min, %d requests.',
                $scope, $this->num($observed), $this->num($rule->threshold), $rule->window_minutes, $stats['requests']);
        }

        return [$this->transition($rule, 'rule', $breached, $observed, $fired, $recovered, null, $now)];
    }

    /** @return list<?AlertEvent> */
    private function evaluateIssueRule(AlertRule $rule, CarbonInterface $now): array
    {
        $from = $now->copy()->subMinutes($rule->window_minutes)->format('Y-m-d H:i:s');

        $counts = IssueBucket::query()
            ->join('issues', 'issues.id', '=', 'issue_buckets.issue_id')
            ->where('issues.project_id', $rule->project_id)
            ->where('issue_buckets.bucket_at', '>', $from)
            ->where('issue_buckets.bucket_at', '<=', $now->format('Y-m-d H:i:s'))
            ->groupBy('issue_buckets.issue_id')
            ->selectRaw('issue_buckets.issue_id as issue_id, sum(issue_buckets.count) as total')
            ->pluck('total', 'issue_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        $firing = AlertState::where('alert_rule_id', $rule->id)->where('firing', true)->pluck('subject')
            ->map(fn ($s) => (int) substr($s, 6))->all();

        $issueIds = array_values(array_unique([...array_keys($counts), ...$firing]));
        $titles = Issue::whereIn('id', $issueIds)->pluck('title', 'id');

        $events = [];
        foreach ($issueIds as $id) {
            $count = $counts[$id] ?? 0;
            $title = $titles[$id] ?? "Issue #{$id}";
            $events[] = $this->transition(
                $rule, "issue:{$id}", $count > $rule->threshold, (float) $count,
                sprintf('"%s" occurred %d times in the last %d min (threshold %s).', $title, $count, $rule->window_minutes, $this->num($rule->threshold)),
                sprintf('"%s" is down to %d occurrences in the last %d min (threshold %s).', $title, $count, $rule->window_minutes, $this->num($rule->threshold)),
                $titles->has($id) ? $id : null,
                $now,
            );
        }

        return $events;
    }

    private function transition(AlertRule $rule, string $subject, bool $breached, float $observed, string $firedMessage, string $recoveredMessage, ?int $issueId, CarbonInterface $now): ?AlertEvent
    {
        $state = AlertState::firstOrCreate(['alert_rule_id' => $rule->id, 'subject' => $subject], ['firing' => false]);

        if ($breached && ! $state->firing) {
            $kind = 'fired';
            $message = $firedMessage;
            $state->update(['firing' => true, 'since' => $now]);
        } elseif (! $breached && $state->firing) {
            $kind = 'recovered';
            $message = $recoveredMessage;
            $state->update(['firing' => false, 'since' => null]);
        } else {
            return null;
        }

        $event = AlertEvent::firstOrCreate(
            [
                'alert_rule_id' => $rule->id,
                'subject' => $subject,
                'kind' => $kind,
                'window_key' => (string) intdiv($now->getTimestamp(), $rule->window_minutes * 60),
            ],
            [
                'issue_id' => $issueId,
                'observed' => $observed,
                'threshold' => $rule->threshold,
                'message' => mb_substr($message, 0, 500),
                'occurred_at' => $now,
            ],
        );

        if (! $event->wasRecentlyCreated) {
            return null;
        }

        $this->notifier->notify($event);

        return $event;
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}

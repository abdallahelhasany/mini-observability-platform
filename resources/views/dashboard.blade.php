@extends('layouts.app')
@section('title', $project->name.' metrics')
@section('content')
<div class="page-head">
    <div><h1>{{ $project->name }}</h1><p>{{ $period->label() }} · request rate, latency and errors</p></div>
    <x-period-tabs :period="$period" />
</div>

<div class="grid grid-4" style="margin-bottom:16px">
    <div class="card stat"><div class="label">Requests</div><div class="value">{{ \App\Support\Fmt::count($overall['requests']) }}</div><div class="sub">{{ \App\Support\Fmt::rate($overall['rate_per_minute']) }}</div></div>
    <div class="card stat {{ $overall['error_rate'] >= 5 ? 'bad' : ($overall['error_rate'] >= 1 ? 'warn' : '') }}"><div class="label">Error rate</div><div class="value">{{ \App\Support\Fmt::pct($overall['error_rate']) }}</div><div class="sub">{{ \App\Support\Fmt::count($overall['errors']) }} responses with status 500 or above</div></div>
    <div class="card stat"><div class="label">Latency p50 / p95</div><div class="value" style="font-size:22px;padding:4px 0">{{ \App\Support\Fmt::ms($overall['p50']) }} / {{ \App\Support\Fmt::ms($overall['p95']) }}</div><div class="sub">average {{ \App\Support\Fmt::ms($overall['avg']) }}</div></div>
    <div class="card stat {{ $firingCount ? 'bad' : '' }}"><div class="label">Open issues / alerts firing</div><div class="value">{{ $openIssueCount }} / {{ $firingCount }}</div><div class="sub"><a href="{{ route('alerts.index', $project) }}">View alerts</a></div></div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="spread"><h2>Request rate</h2><span class="muted small">requests per {{ $period->bucketMinutes() >= 60 ? ($period->bucketMinutes() / 60).' h' : $period->bucketMinutes().' min' }}</span></div>
    <x-chart type="bar" :labels="collect($trend)->map(fn ($b) => $b['at']->format($period->minutes() > 1440 ? 'M j' : 'H:i'))->all()"
        :series="[['name' => 'Requests', 'values' => collect($trend)->pluck('requests')->all(), 'color' => 'var(--brand)'], ['name' => 'Errors', 'values' => collect($trend)->pluck('errors')->all(), 'color' => 'var(--danger)']]" />
</div>

<div class="grid grid-2" style="margin-bottom:16px">
    <div class="card"><h2>Error rate</h2>
        <x-chart :width="380" unit="%" :labels="collect($trend)->map(fn ($b) => $b['at']->format($period->minutes() > 1440 ? 'M j' : 'H:i'))->all()"
            :series="[['name' => 'Error rate %', 'values' => collect($trend)->map(fn ($b) => $b['requests'] ? $b['error_rate'] : null)->all(), 'color' => 'var(--danger)']]" />
    </div>
    <div class="card"><h2>Latency</h2>
        <x-chart :width="380" unit=" ms" :labels="collect($trend)->map(fn ($b) => $b['at']->format($period->minutes() > 1440 ? 'M j' : 'H:i'))->all()"
            :series="[['name' => 'p50', 'values' => collect($trend)->pluck('p50')->all(), 'color' => 'var(--sky)'], ['name' => 'p95', 'values' => collect($trend)->pluck('p95')->all(), 'color' => 'var(--brand)']]" />
    </div>
</div>

<div class="card" style="margin-bottom:16px">
    <h2>Endpoints</h2>
    @if (count($endpoints))
        <div class="table-wrap"><table>
            <thead><tr><th>Endpoint</th><th class="r">Requests</th><th class="r">Rate</th><th class="r">p50</th><th class="r">p95</th><th class="r">Error rate</th></tr></thead>
            <tbody>
            @foreach ($endpoints as $e)
                <tr>
                    <td><a href="{{ route('endpoint', $project) }}?{{ http_build_query(['endpoint' => $e['endpoint'], 'period' => $period->value]) }}">{{ $e['endpoint'] }}</a></td>
                    <td class="r">{{ \App\Support\Fmt::count($e['requests']) }}</td>
                    <td class="r">{{ \App\Support\Fmt::rate($e['rate_per_minute']) }}</td>
                    <td class="r">{{ \App\Support\Fmt::ms($e['p50']) }}</td>
                    <td class="r">{{ \App\Support\Fmt::ms($e['p95']) }}</td>
                    <td class="r"><span class="badge {{ $e['error_rate'] >= 5 ? 'bad' : ($e['error_rate'] >= 1 ? 'warn' : 'ok') }}">{{ \App\Support\Fmt::pct($e['error_rate']) }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @else
        <div class="empty">No metrics received in this period. Post some to <code>/api/v1/metrics</code> or use the demo client.</div>
    @endif
</div>

<div class="grid grid-2">
    <div class="card"><div class="spread"><h2>Open issues</h2><a href="{{ route('issues.index', $project) }}" class="small">All issues</a></div>
        @forelse ($openIssues as $issue)
            <div style="padding:8px 0;border-bottom:1px solid var(--line)"><a href="{{ route('issues.show', [$project, $issue]) }}">{{ $issue->title }}</a>
            <div class="muted small num">{{ \App\Support\Fmt::count($issue->occurrences) }} occurrences · last seen {{ \App\Support\Fmt::ago($issue->last_seen_at) }}</div></div>
        @empty <div class="empty">No open issues.</div> @endforelse
    </div>
    <div class="card"><div class="spread"><h2>Recent alerts</h2><a href="{{ route('alerts.index', $project) }}" class="small">All alerts</a></div>
        @forelse ($recentAlerts as $ev)
            <div style="padding:8px 0;border-bottom:1px solid var(--line)"><span class="badge {{ $ev->kind === 'fired' ? 'bad' : 'ok' }}">{{ $ev->kind }}</span> <span class="small">{{ $ev->message }}</span>
            <div class="muted small">{{ \App\Support\Fmt::when($ev->occurred_at) }} UTC</div></div>
        @empty <div class="empty">No alerts have fired.</div> @endforelse
    </div>
</div>
@endsection

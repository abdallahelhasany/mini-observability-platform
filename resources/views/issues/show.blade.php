@extends('layouts.app')
@section('title', $issue->title)
@section('content')
<div class="page-head">
    <div>
        <a class="small" href="{{ route('issues.index', $project) }}">← Issues</a>
        <h1 style="margin-top:6px;font-size:22px">{{ $issue->exception_class }}</h1>
        <p>{{ $issue->latest_message }}</p>
    </div>
    <div class="row">
        <span class="badge {{ ['open' => 'bad', 'resolved' => 'ok', 'ignored' => ''][$issue->status->value] }}">{{ $issue->status->label() }}</span>
        @can('update', $issue)
            @foreach (\App\Enums\IssueStatus::cases() as $s)
                @if ($s !== $issue->status)
                    <form method="post" action="{{ route('issues.status', [$project, $issue]) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $s->value }}"><button class="btn {{ $s === \App\Enums\IssueStatus::Resolved ? '' : 'secondary' }} sm" type="submit">{{ $s === \App\Enums\IssueStatus::Open ? 'Reopen' : ($s === \App\Enums\IssueStatus::Resolved ? 'Resolve' : 'Ignore') }}</button></form>
                @endif
            @endforeach
        @endcan
    </div>
</div>

<div class="grid grid-4" style="margin-bottom:16px">
    <div class="card stat"><div class="label">Occurrences</div><div class="value">{{ \App\Support\Fmt::count($issue->occurrences) }}</div></div>
    <div class="card stat"><div class="label">First seen</div><div class="value" style="font-size:18px;padding:6px 0">{{ \App\Support\Fmt::when($issue->first_seen_at) }}</div><div class="sub">release {{ $issue->first_release ?: '–' }}</div></div>
    <div class="card stat"><div class="label">Last seen</div><div class="value" style="font-size:18px;padding:6px 0">{{ \App\Support\Fmt::when($issue->last_seen_at) }}</div><div class="sub">release {{ $issue->last_release ?: '–' }}</div></div>
    <div class="card stat"><div class="label">Reopened</div><div class="value">{{ $issue->reopened_count }}</div><div class="sub">{{ $issue->resolved_at ? 'resolved '.\App\Support\Fmt::ago($issue->resolved_at) : 'a resolved issue reopens on a new occurrence' }}</div></div>
</div>

<div class="card">
    <div class="spread"><h2>Occurrence timeline</h2><x-period-tabs :period="$period" /></div>
    <x-chart type="bar" :labels="collect($timeline)->map(fn ($b) => $b['at']->format($period->minutes() > 1440 ? 'M j' : 'H:i'))->all()" :series="[['name' => 'Occurrences', 'values' => collect($timeline)->pluck('count')->all(), 'color' => 'var(--brand)']]" />
</div>

<div class="grid grid-main" style="margin-top:16px">
    <div class="card" style="margin-top:0">
        <h2>Latest stack trace</h2>
        <pre class="trace mono">{{ $issue->latest_stack_trace }}</pre>
        <div class="muted small" style="margin-top:10px">Where: {{ $issue->culprit ?: 'unknown' }} · endpoint {{ $issue->last_endpoint ?: '–' }}</div>
    </div>
    <div class="stack">
        <div class="card" style="margin-top:0">
            <h2>Releases</h2>
            <div class="table-wrap"><table>
                <thead><tr><th>Release</th><th class="r">Count</th><th>Last</th></tr></thead>
                <tbody>@foreach ($releases as $r)<tr><td>{{ $r->release ?: 'unknown' }}</td><td class="r">{{ \App\Support\Fmt::count((int) $r->total) }}</td><td class="small">{{ \App\Support\Fmt::when(\Illuminate\Support\Carbon::parse($r->last_at)) }}</td></tr>@endforeach</tbody>
            </table></div>
        </div>
        <div class="card" style="margin-top:0">
            <h2>Recent occurrences</h2>
            @foreach ($samples as $s)
                <div style="padding:6px 0;border-bottom:1px solid var(--line)"><div class="small">{{ \Illuminate\Support\Str::limit($s->message, 70) }}</div>
                <div class="muted small">{{ \App\Support\Fmt::when($s->occurred_at) }} · {{ $s->user_ref ?: 'no user' }} · {{ $s->release ?: '–' }}</div></div>
            @endforeach
        </div>
    </div>
</div>
@endsection

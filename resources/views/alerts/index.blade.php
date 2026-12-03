@extends('layouts.app')
@section('title', 'Alerts')
@section('content')
<div class="page-head"><div><h1>Alerts</h1><p>A rule fires once when its condition is breached, then sends one recovery notice when it clears.</p></div></div>

<div class="card">
    <h2>Rules</h2>
    @if ($rules->count())
    <div class="table-wrap"><table>
        <thead><tr><th>Rule</th><th>Condition</th><th>State</th><th></th></tr></thead>
        <tbody>
        @foreach ($rules as $rule)
            <tr>
                <td>{{ $rule->name }}</td>
                <td class="small">{{ $rule->describe() }}@if ($rule->type !== \App\Enums\AlertType::IssueFrequency), min {{ $rule->min_requests }} requests @endif</td>
                <td>
                    @if (! $rule->enabled)<span class="badge">paused</span>
                    @elseif (isset($firing[$rule->id]))<span class="badge bad">firing</span>
                    @else<span class="badge ok">ok</span>@endif
                </td>
                <td class="r">
                    @can('update', $rule)
                        <form method="post" action="{{ route('alerts.toggle', [$project, $rule]) }}" class="inline">@csrf @method('PATCH')<button class="btn quiet sm" type="submit">{{ $rule->enabled ? 'Pause' : 'Enable' }}</button></form>
                        <form method="post" action="{{ route('alerts.destroy', [$project, $rule]) }}" class="inline" onsubmit="return confirm('Delete this rule and its history?')">@csrf @method('DELETE')<button class="btn quiet sm" type="submit">Delete</button></form>
                    @endcan
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @else <div class="empty">No rules yet.</div> @endif
</div>

@can('create', \App\Models\AlertRule::class)
<div class="card">
    <h2>New rule</h2>
    <form method="post" action="{{ route('alerts.store', $project) }}">
        @csrf
        <div class="form-row" style="margin-bottom:14px">
            <div><label for="name">Name</label><input id="name" name="name" type="text" value="{{ old('name') }}" required>@error('name')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="type">Type</label><select id="type" name="type">@foreach ($types as $t)<option value="{{ $t->value }}" @selected(old('type') === $t->value)>{{ $t->label() }} ({{ $t->unit() }})</option>@endforeach</select></div>
            <div><label for="threshold">Threshold</label><input id="threshold" name="threshold" type="number" step="any" min="0" value="{{ old('threshold') }}" required>@error('threshold')<div class="error">{{ $message }}</div>@enderror</div>
            <div><label for="window_minutes">Window (minutes)</label><input id="window_minutes" name="window_minutes" type="number" min="1" max="1440" value="{{ old('window_minutes', 15) }}" required>@error('window_minutes')<div class="error">{{ $message }}</div>@enderror</div>
        </div>
        <div class="form-row">
            <div><label for="endpoint">Endpoint (optional, metric rules)</label><input id="endpoint" name="endpoint" type="text" value="{{ old('endpoint') }}" placeholder="GET /api/products"></div>
            <div><label for="min_requests">Minimum requests</label><input id="min_requests" name="min_requests" type="number" min="1" value="{{ old('min_requests', 10) }}"></div>
            <div><button class="btn" type="submit">Create rule</button></div>
        </div>
    </form>
</div>
@endcan

<div class="card">
    <h2>History</h2>
    @forelse ($events as $ev)
        <div style="padding:10px 0;border-bottom:1px solid var(--line)">
            <div class="spread"><div><span class="badge {{ $ev->kind === 'fired' ? 'bad' : 'ok' }}">{{ $ev->kind }}</span> <strong>{{ $ev->rule->name }}</strong></div><span class="muted small">{{ \App\Support\Fmt::when($ev->occurred_at) }} UTC</span></div>
            <div class="small" style="margin-top:4px">{{ $ev->message }}</div>
            @if ($ev->issue_id)<div class="small"><a href="{{ route('issues.show', [$project, $ev->issue_id]) }}">View issue</a></div>@endif
        </div>
    @empty <div class="empty">Nothing has fired yet.</div> @endforelse
</div>
@endsection

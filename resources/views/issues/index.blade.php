@extends('layouts.app')
@section('title', 'Issues')
@section('content')
<div class="page-head">
    <div><h1>Issues</h1><p>Identical errors are grouped by fingerprint: exception class, normalised message and top in-app frame.</p></div>
    <form method="get" class="row">
        @if ($status)<input type="hidden" name="status" value="{{ $status->value }}">@endif
        <input type="text" name="q" value="{{ $q }}" placeholder="Search title or location" style="width:240px"><button class="btn secondary" type="submit">Search</button>
    </form>
</div>
<div class="tabs" style="margin-bottom:16px">
    @foreach (\App\Enums\IssueStatus::cases() as $s)
        <a href="{{ route('issues.index', ['project' => $project, 'status' => $s->value, 'q' => $q ?: null]) }}" class="{{ $status === $s ? 'active' : '' }}">{{ $s->label() }} ({{ $counts[$s->value] ?? 0 }})</a>
    @endforeach
    <a href="{{ route('issues.index', ['project' => $project, 'status' => 'all', 'q' => $q ?: null]) }}" class="{{ $status === null ? 'active' : '' }}">All</a>
</div>
<div class="card">
    @if ($issues->count())
    <div class="table-wrap"><table>
        <thead><tr><th>Issue</th><th>Status</th><th class="r">Occurrences</th><th>First seen</th><th>Last seen</th><th>Release</th></tr></thead>
        <tbody>
        @foreach ($issues as $issue)
            <tr>
                <td><a href="{{ route('issues.show', [$project, $issue]) }}">{{ \Illuminate\Support\Str::limit($issue->title, 90) }}</a><div class="muted small">{{ $issue->culprit }}</div></td>
                <td><span class="badge {{ ['open' => 'bad', 'resolved' => 'ok', 'ignored' => ''][$issue->status->value] }}">{{ $issue->status->label() }}</span>@if ($issue->reopened_count)<div class="muted small">reopened {{ $issue->reopened_count }}×</div>@endif</td>
                <td class="r">{{ \App\Support\Fmt::count($issue->occurrences) }}</td>
                <td class="small">{{ \App\Support\Fmt::when($issue->first_seen_at) }}</td>
                <td class="small">{{ \App\Support\Fmt::ago($issue->last_seen_at) }}</td>
                <td class="small">{{ $issue->last_release ?: '–' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <div style="margin-top:16px">{{ $issues->links() }}</div>
    @else
        <div class="empty">No issues match.</div>
    @endif
</div>
@endsection

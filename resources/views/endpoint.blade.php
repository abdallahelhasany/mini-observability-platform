@extends('layouts.app')
@section('title', $endpoint)
@section('content')
<div class="page-head">
    <div><a class="small" href="{{ route('dashboard', ['project' => $project, 'period' => $period->value]) }}">← All endpoints</a><h1 style="margin-top:6px">{{ $endpoint }}</h1><p>{{ $period->label() }}</p></div>
    <x-period-tabs :period="$period" :extra="['endpoint' => $endpoint]" />
</div>
<div class="grid grid-4" style="margin-bottom:16px">
    <div class="card stat"><div class="label">Requests</div><div class="value">{{ \App\Support\Fmt::count($stats['requests']) }}</div><div class="sub">{{ \App\Support\Fmt::rate($stats['rate_per_minute']) }}</div></div>
    <div class="card stat {{ $stats['error_rate'] >= 5 ? 'bad' : '' }}"><div class="label">Error rate</div><div class="value">{{ \App\Support\Fmt::pct($stats['error_rate']) }}</div><div class="sub">{{ $stats['errors'] }} errors</div></div>
    <div class="card stat"><div class="label">p50</div><div class="value">{{ \App\Support\Fmt::ms($stats['p50']) }}</div></div>
    <div class="card stat"><div class="label">p95</div><div class="value">{{ \App\Support\Fmt::ms($stats['p95']) }}</div></div>
</div>
@php $labels = collect($trend)->map(fn ($b) => $b['at']->format($period->minutes() > 1440 ? 'M j' : 'H:i'))->all(); @endphp
<div class="card"><h2>Requests and errors</h2>
    <x-chart type="bar" :labels="$labels" :series="[['name' => 'Requests', 'values' => collect($trend)->pluck('requests')->all(), 'color' => 'var(--brand)'], ['name' => 'Errors', 'values' => collect($trend)->pluck('errors')->all(), 'color' => 'var(--danger)']]" /></div>
<div class="grid grid-2" style="margin-top:16px">
    <div class="card" style="margin-top:0"><h2>Error rate</h2><x-chart :width="380" unit="%" :labels="$labels" :series="[['name' => 'Error rate %', 'values' => collect($trend)->map(fn ($b) => $b['requests'] ? $b['error_rate'] : null)->all(), 'color' => 'var(--danger)']]" /></div>
    <div class="card" style="margin-top:0"><h2>Latency</h2><x-chart :width="380" unit=" ms" :labels="$labels" :series="[['name' => 'p50', 'values' => collect($trend)->pluck('p50')->all(), 'color' => 'var(--sky)'], ['name' => 'p95', 'values' => collect($trend)->pluck('p95')->all(), 'color' => 'var(--brand)']]" /></div>
</div>
@endsection

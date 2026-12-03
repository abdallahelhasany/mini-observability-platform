@extends('layouts.app')
@section('title', 'Projects')
@section('content')
<div class="page-head">
    <div><h1>Projects</h1><p>Each project has its own ingest token. Send errors and metrics with <code>Authorization: Bearer &lt;token&gt;</code>.</p></div>
</div>

<div class="stack">
@forelse ($projects as $project)
    <div class="card">
        <div class="spread">
            <div>
                <h2 style="margin-bottom:2px"><a href="{{ route('dashboard', $project) }}">{{ $project->name }}</a></h2>
                <span class="muted small">{{ $project->issues_count }} {{ Str::plural('issue', $project->issues_count) }}</span>
            </div>
            <div class="row">
                <a class="btn secondary sm" href="{{ route('dashboard', $project) }}">Open</a>
                @can('update', $project)
                    <form method="post" action="{{ route('projects.rotate', $project) }}" onsubmit="return confirm('Issue a new token? The current one stops working immediately.')">@csrf<button class="btn quiet sm" type="submit">Rotate token</button></form>
                @endcan
            </div>
        </div>
        @can('update', $project)
            <div style="margin-top:14px"><div class="muted small" style="margin-bottom:4px">Ingest token</div><span class="token mono">{{ $project->token }}</span></div>
            <details style="margin-top:14px">
                <summary class="small muted" style="cursor:pointer">Example requests</summary>
<pre class="trace" style="margin-top:8px">curl -X POST {{ url('/api/v1/metrics') }} \
  -H "Authorization: Bearer {{ $project->token }}" -H "Content-Type: application/json" \
  -d '{"metrics":[{"endpoint":"GET /api/products","status":200,"duration_ms":42}]}'

curl -X POST {{ url('/api/v1/errors') }} \
  -H "Authorization: Bearer {{ $project->token }}" -H "Content-Type: application/json" \
  -d '{"exception_class":"RuntimeException","message":"Order 91 failed","stack_trace":"#0 /app/app/Pay.php(10): App\\Pay->run()","endpoint":"POST /pay","release":"v1.0.0","user_ref":"user-7"}'</pre>
            </details>
        @endcan
    </div>
@empty
    <div class="card"><div class="empty">No projects yet.@can('create', \App\Models\Project::class) Create the first one below.@endcan</div></div>
@endforelse

@can('create', \App\Models\Project::class)
    <div class="card">
        <h2>New project</h2>
        <form method="post" action="{{ route('projects.store') }}" class="form-row">
            @csrf
            <div><label for="name">Name</label><input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="80">@error('name')<div class="error">{{ $message }}</div>@enderror</div>
            <div><button class="btn" type="submit">Create project</button></div>
        </form>
    </div>
@endcan
</div>
@endsection

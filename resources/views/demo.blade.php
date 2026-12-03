@extends('layouts.app')
@section('title', 'Demo client')
@section('content')
<div class="page-head"><div><h1>Demo client</h1><p>A small client for <strong>{{ $project->name }}</strong>. It times real requests against this app and reports them to the ingest API with the project token, the same way an SDK would.</p></div></div>

<div class="grid grid-2">
    <div class="card" style="margin-top:0">
        <h2>Metrics</h2>
        <p class="muted small" style="margin-top:0">Sends real requests to <code>{{ route('demo.work', $project, false) }}</code>, measures each round trip in the browser, then posts the timings and status codes to <code>/api/v1/metrics</code>. Checkout calls fail with a 500 some of the time.</p>
        <div class="field"><label for="count">Requests to send</label><input id="count" type="number" min="1" max="200" value="40"></div>
        <button class="btn" id="send-metrics" type="button">Send metrics</button>
    </div>
    <div class="card" style="margin-top:0">
        <h2>Errors</h2>
        <p class="muted small" style="margin-top:0">Runs failing application code on the server, catches the real exception and reports its class, message and stack trace to <code>/api/v1/errors</code>. The order id in the message changes each time, so repeats group into one issue.</p>
        <div class="field"><label for="kind">Failure</label><select id="kind"><option value="payment">Payment gateway timeout</option><option value="inventory">Warehouse unavailable</option><option value="validation">Invalid coupon</option></select></div>
        <div class="row"><button class="btn" id="fire-error" type="button">Fire one error</button><button class="btn secondary" id="fire-burst" type="button">Fire 10 errors</button></div>
    </div>
</div>

<div class="card" style="margin-top:16px">
    <div class="spread"><h2 style="margin:0">Client log</h2><span class="row"><a href="{{ route('dashboard', $project) }}">Open metrics</a><a href="{{ route('issues.index', $project) }}">Open issues</a></span></div>
    <div class="log mono" id="log" style="margin-top:12px" aria-live="polite"><div class="muted">Nothing sent yet.</div></div>
</div>

<script>
(() => {
    const token = @json($project->token);
    const csrf = document.querySelector('meta[name=csrf-token]')?.content || @json(csrf_token());
    const release = 'demo-client-1.0';
    const log = document.getElementById('log');
    const say = (text) => {
        if (log.firstElementChild && log.firstElementChild.classList.contains('muted')) log.innerHTML = '';
        const d = document.createElement('div'); d.textContent = new Date().toISOString().slice(11, 19) + '  ' + text;
        log.prepend(d);
    };
    const ingest = (path, body) => fetch('/api/v1/' + path, {
        method: 'POST',
        headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body),
    });

    document.getElementById('send-metrics').addEventListener('click', async (e) => {
        e.target.disabled = true;
        const count = Math.min(200, Math.max(1, parseInt(document.getElementById('count').value, 10) || 40));
        const samples = [];
        for (let i = 0; i < count; i++) {
            const checkout = Math.random() < 0.35;
            const delay = checkout ? 120 + Math.floor(Math.random() * 280) : 10 + Math.floor(Math.random() * 50);
            const fail = checkout && Math.random() < 0.18;
            const started = performance.now();
            const res = await fetch(@json(route('demo.work', $project, false)) + '?delay=' + delay + (fail ? '&fail=1' : ''), { headers: { 'Accept': 'application/json' } });
            samples.push({ endpoint: checkout ? 'POST /demo/checkout' : 'GET /demo/catalog', status: res.status, duration_ms: Math.round(performance.now() - started) });
        }
        const res = await ingest('metrics', { metrics: samples });
        const out = await res.json();
        say('POST /api/v1/metrics -> ' + res.status + ' accepted ' + (out.accepted ?? 0) + ' of ' + samples.length + ' timings');
        e.target.disabled = false;
    });

    const fireError = async () => {
        const failed = await fetch(@json(route('demo.fail', $project, false)), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ kind: document.getElementById('kind').value }),
        }).then(r => r.json());
        const res = await ingest('errors', { ...failed, release, user_ref: 'demo-user-' + (1 + Math.floor(Math.random() * 40)) });
        const out = await res.json();
        say('POST /api/v1/errors -> ' + res.status + ' ' + failed.exception_class.split('\\').pop() + ' now at ' + out.occurrences + ' occurrence(s), issue #' + out.issue_id);
    };
    document.getElementById('fire-error').addEventListener('click', async (e) => { e.target.disabled = true; await fireError(); e.target.disabled = false; });
    document.getElementById('fire-burst').addEventListener('click', async (e) => { e.target.disabled = true; for (let i = 0; i < 10; i++) await fireError(); e.target.disabled = false; });
})();
</script>
@endsection

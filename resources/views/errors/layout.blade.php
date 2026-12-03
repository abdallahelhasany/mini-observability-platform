<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') · Mini Observability</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Archivo:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="errorpage">
    <div>
        <div class="brand" style="text-align:center;margin-bottom:16px">Abdallah Elhasany<span>Mini Observability</span></div>
        <div class="card">
            <div class="code">@yield('code')</div>
            <h2 style="margin-top:8px">@yield('heading')</h2>
            <p class="muted">@yield('message')</p>
            <a class="btn" href="{{ url('/') }}">Back to the dashboard</a>
        </div>
        <p class="footer" style="text-align:center;padding-top:16px">Abdallah Elhasany | عبدالله الحسني</p>
    </div>
</div>
</body>
</html>

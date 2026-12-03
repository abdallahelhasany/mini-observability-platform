<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Overview') · Mini Observability</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Archivo:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="{{ route('home') }}" style="text-decoration:none">Abdallah Elhasany<span>Mini Observability</span></a>
        @isset($project)
            <nav class="nav" aria-label="Main">
                <a href="{{ route('dashboard', $project) }}" class="{{ request()->routeIs('dashboard', 'endpoint') ? 'active' : '' }}">Metrics</a>
                <a href="{{ route('issues.index', $project) }}" class="{{ request()->routeIs('issues.*') ? 'active' : '' }}">Issues</a>
                <a href="{{ route('alerts.index', $project) }}" class="{{ request()->routeIs('alerts.*') ? 'active' : '' }}">Alerts</a>
                @can('update', $project)
                    <a href="{{ route('demo', $project) }}" class="{{ request()->routeIs('demo') ? 'active' : '' }}">Demo client</a>
                @endcan
                <a href="{{ route('projects.index') }}">Projects</a>
            </nav>
        @else
            <nav class="nav"><a href="{{ route('projects.index') }}" class="active">Projects</a></nav>
        @endisset
        @auth
            <div class="userbox">
                <span>{{ auth()->user()->name }} · {{ auth()->user()->role }}</span>
                <form method="post" action="{{ route('logout') }}" class="inline">@csrf<button class="btn quiet sm" type="submit">Sign out</button></form>
            </div>
        @endauth
    </div>
</header>
<main class="page">
    @if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
    @yield('content')
</main>
<footer class="footer">Abdallah Elhasany | عبدالله الحسني · All times UTC</footer>
</body>
</html>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Mini Observability</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Archivo:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="errorpage">
    <div style="width:100%;max-width:400px">
        <div style="margin-bottom:20px" class="brand">Abdallah Elhasany<span>Mini Observability</span></div>
        <div class="card">
            <h1 style="font-size:22px;margin-bottom:6px">Sign in</h1>
            <p class="muted" style="margin:0 0 20px">Error tracking, metrics and alerts for your services.</p>
            <form method="post" action="{{ route('login') }}">
                @csrf
                <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>@error('email')<div class="error">{{ $message }}</div>@enderror</div>
                <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required></div>
                <button class="btn" type="submit" style="width:100%;justify-content:center">Sign in</button>
            </form>
        </div>
        <p class="footer" style="text-align:center;padding:16px 0 0">Abdallah Elhasany | عبدالله الحسني</p>
    </div>
</div>
</body>
</html>

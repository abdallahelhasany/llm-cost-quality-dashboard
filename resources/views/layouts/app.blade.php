<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
        <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Archivo:wght@400;500;600;700&display=swap" rel="stylesheet">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') | LLM Cost &amp; Quality</title>
    @vite('resources/css/app.css')
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a href="{{ route('dashboard') }}" class="wordmark">Abdallah Elhasany<span class="product">LLM Cost &amp; Quality</span></a>
        @auth
            <nav class="nav">
                <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Dashboard</a>
                <a href="{{ route('calls.index') }}" @class(['active' => request()->routeIs('calls.*')])>Calls</a>
                <a href="{{ route('prices.index') }}" @class(['active' => request()->routeIs('prices.*')])>Prices</a>
                <a href="{{ route('alerts.index') }}" @class(['active' => request()->routeIs('alerts.*')])>Alerts</a>
                @can('viewAny', \App\Models\ApiToken::class)
                    <a href="{{ route('tokens.index') }}" @class(['active' => request()->routeIs('tokens.*')])>Ingest tokens</a>
                @endcan
            </nav>
            <div class="who">
                <span>{{ auth()->user()->name }} <span class="badge">{{ auth()->user()->role }}</span></span>
                <form method="POST" action="{{ route('logout') }}" class="inline">@csrf<button class="btn quiet small" type="submit">Sign out</button></form>
            </div>
        @endauth
    </div>
</header>
<main class="page">
    @if (session('status'))<div class="flash">{{ session('status') }}</div>@endif
    @yield('content')
</main>
<footer class="footer">Abdallah Elhasany | عبدالله الحسني</footer>
</body>
</html>

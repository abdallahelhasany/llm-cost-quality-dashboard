<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') @yield('title') | LLM Cost &amp; Quality</title>
    @vite('resources/css/app.css')
</head>
<body>
<header class="topbar"><div class="topbar-inner"><a href="/" class="wordmark">Abdallah Elhasany<span class="product">LLM Cost &amp; Quality</span></a></div></header>
<main class="page">
    <div class="error-page">
        <div class="code">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p class="muted">@yield('message')</p>
        <p style="margin-top:24px"><a class="btn" href="/">Back to the dashboard</a></p>
    </div>
</main>
<footer class="footer">Abdallah Elhasany | عبدالله الحسني</footer>
</body>
</html>

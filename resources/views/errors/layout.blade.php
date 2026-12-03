<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
        <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Archivo:wght@400;500;600;700&display=swap" rel="stylesheet">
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

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#8c1d27">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/ics-logo.svg') }}">
    <title>@yield('title', 'Documentation') · Stockroom</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.11.1/styles/github-dark.min.css">
    <link rel="stylesheet" href="{{ asset('css/docs.css') }}?v={{ filemtime(public_path('css/docs.css')) }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}?v=6.5.1">
</head>
<body class="docs-body">

<header class="docs-header">
    <a class="docs-brand" href="{{ route('docs.index') }}" aria-label="Stockroom documentation home">
        <span class="docs-brand-mark"><img src="{{ asset('images/ics-logo.svg') }}" alt="" width="32" height="32"></span>
        <span class="docs-brand-copy"><strong>Stockroom</strong><small>DOCUMENTATION</small></span>
    </a>
    <nav class="docs-nav" aria-label="Documentation">
        <a class="docs-nav-link {{ request()->routeIs('docs.index') ? 'is-active' : '' }}" href="{{ route('docs.index') }}">All guides</a>
        @if (session('onepass_user'))
            <a class="docs-nav-link docs-nav-cta" href="{{ route('dashboard') }}"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i> Open Stockroom</a>
        @else
            <a class="docs-nav-link docs-nav-cta" href="{{ route('login') }}"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Sign in with OnePass</a>
        @endif
    </nav>
</header>

<main class="docs-main">
    @yield('content')
</main>

<footer class="docs-footer">
    <p><strong>Stockroom</strong> · Inventory workspace of the Integrated Computer Society</p>
    <p>Navotas Polytechnic College · Sign-in via ICS OnePass</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.11.1/highlight.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/mermaid@10.9.3/dist/mermaid.min.js" defer></script>
@stack('scripts')
</body>
</html>

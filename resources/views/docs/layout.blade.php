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

@php
    // Fallback for the Back button when there is no in-app page to go back to.
    // On a guide page that is the guide list (never the login page); on the
    // docs index it is the app entry point the visitor arrived from.
    $docsBackFallback = request()->routeIs('docs.show')
        ? route('docs.index')
        : (session('onepass_user') ? route('dashboard') : route('login'));
@endphp
<header class="docs-header">
    <div class="docs-header-left">
        <a class="docs-nav-link docs-back-btn" id="docsBackBtn"
           href="{{ $docsBackFallback }}"
           aria-label="{{ request()->routeIs('docs.show') ? 'Back to all guides' : 'Go back' }}">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span class="docs-back-label">Back</span>
        </a>
        <a class="docs-brand" href="{{ route('docs.index') }}" aria-label="Stockroom documentation home">
            <span class="docs-brand-mark"><img src="{{ asset('images/ics-logo.svg') }}" alt="" width="32" height="32"></span>
            <span class="docs-brand-copy"><strong>Stockroom</strong><small>DOCUMENTATION</small></span>
        </a>
    </div>
    <nav class="docs-nav" aria-label="Documentation">
        @if (session('onepass_user'))
            <a class="docs-nav-link docs-nav-cta" href="{{ route('dashboard') }}"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i> Open Stockroom</a>
        @else
            {{-- Straight to the OnePass OAuth redirect (same target as the button
                 on the login page), not back to the login page to click again. --}}
            <a class="docs-nav-link docs-nav-cta" href="{{ route('onepass.redirect') }}"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Sign in with OnePass</a>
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

<script>
    // Back button: use browser history only when the visitor arrived from
    // within this app (same-origin referrer). Direct visits and arrivals from
    // external links fall through to the anchor's fallback href instead of
    // ejecting the visitor off-site or to an unrelated previous tab page.
    // history.length alone is not proof a previous entry exists.
    document.getElementById('docsBackBtn')?.addEventListener('click', function (event) {
        var sameOriginReferrer = false;
        try {
            sameOriginReferrer = !!document.referrer
                && new URL(document.referrer).origin === window.location.origin;
        } catch (e) { /* fall through to the fallback href */ }
        if (sameOriginReferrer && window.history.length > 1) {
            event.preventDefault();
            window.history.back();
        }
    });
</script>
<script src="https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.11.1/highlight.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/mermaid@10.9.3/dist/mermaid.min.js" defer></script>
@stack('scripts')
</body>
</html>

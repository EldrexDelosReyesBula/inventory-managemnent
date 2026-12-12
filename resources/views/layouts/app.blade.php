<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="onepass-adminshell-origin" content="{{ config('services.onepass.adminshell.origin') }}">
    <meta name="theme-color" content="#8c1d27">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/ics-logo.svg') }}">
    <title>@yield('title', 'ICS IMS · Inventory')</title>

    {{-- Iconography & Typography --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}?v=6.5.1">

    {{-- Application Stylesheet --}}
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
    @stack('styles')
</head>
<body>

    <a class="skip-link" href="#mainContent">Skip to main content</a>

    {{-- Layout shell: sidebar + main column --}}
    <div class="app-shell">

        {{-- Permanent left-sidebar (desktop) / drawer (mobile) --}}
        @include('partials.sidebar')

        {{-- Right-side main column --}}
        <div class="main-column">

            {{-- Slim header bar --}}
            @include('partials.topbar')

            {{-- Primary content canvas --}}
            <main class="content" id="mainContent">
                @include('partials.alerts')
                @yield('content')
            </main>

        </div>{{-- /.main-column --}}

    </div>{{-- /.app-shell --}}

    {{-- Mobile Bottom Navigation --}}
    @include('partials.mobile-tabs')

    {{-- Modular Application Script --}}
    <script src="{{ asset('js/onepass-adminshell.js') }}" defer></script>
    <script src="{{ asset('js/vendor/JsBarcode.all.min.js') }}"></script>
    @vite('resources/js/hardware-scanner.js')
    {{-- Cache-busted like the stylesheet above: without ?v= browsers can keep
         serving stale JS (heuristic caching on Last-Modified), which silently
         disables newer modules. The version is the newest mtime across the
         entry script AND all modules, and script.js imports modules with
         this same token — a stale module lacking a new named export would
         otherwise fail linking for the whole graph (frozen navigation). --}}
    @php
        $jsAssetFiles = array_merge(
            [public_path('js/script.js')],
            glob(public_path('js/modules/*.js')) ?: []
        );
        $jsVersion = $jsAssetFiles ? max(array_map('filemtime', $jsAssetFiles)) : 1;
    @endphp
    <script type="module" src="{{ asset('js/script.js') }}?v={{ $jsVersion }}"></script>
    @stack('scripts')

</body>
</html>

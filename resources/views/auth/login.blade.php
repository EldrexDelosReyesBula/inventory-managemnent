<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#f6f7f9">
    <title>Sign in · Stockroom</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}?v=6.5.1">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/onepass-button.css') }}?v={{ filemtime(public_path('css/onepass-button.css')) }}">
</head>
<body class="login-page">
    <main class="login-layout">
        <section class="login-showcase" aria-label="Stockroom inventory workspace">
            <div class="login-slideshow" aria-hidden="true">
                <img class="login-slide is-active" src="{{ asset('images/login/hero-1.jpg') }}" alt="">
                <img class="login-slide" src="{{ asset('images/login/hero-2.jpg') }}" alt="">
                <img class="login-slide" src="{{ asset('images/login/hero-3.jpg') }}" alt="">
            </div>
            <a class="login-brand" href="{{ route('login') }}" aria-label="Stockroom home">
                <span class="login-brand-mark"><img src="{{ asset('images/ics-logo.svg') }}" alt="" width="40" height="40"></span>
                <span>Stockroom</span>
            </a>

            <div class="login-visual" aria-hidden="true">
                <div class="login-visual-copy">
                    <span class="login-eyebrow"><span></span> INVENTORY WORKSPACE</span>
                    <h1>Know what you have.<br><em>Move with confidence.</em></h1>
                    <p>A clear view of stock, suppliers, and every movement — all in one place.</p>
                </div>
                <div class="login-visual-meta"><span>ICS · Inventory Management</span><span class="visual-status"><i></i> Secure campus access</span></div>
            </div>
        </section>

        <section class="login-panel" aria-labelledby="loginHeading">
            <div class="login-card">
                <div class="login-card-top"><span class="login-mobile-brand"><span class="login-brand-mark"><img src="{{ asset('images/ics-logo.svg') }}" alt="" width="36" height="36"></span> Stockroom</span><span class="login-secure"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Secure sign in</span></div>
                <p class="login-kicker">WELCOME TO STOCKROOM</p>
                <h1 id="loginHeading">Sign in to your workspace</h1>
                <p class="login-copy">Continue with your campus account to manage inventory.</p>
                @if (session('error'))
                    <div class="login-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ session('error') }}</span></div>
                @endif
                @if (session('success'))
                    <div class="login-success" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></div>
                @endif
                {{-- Official OnePass button (public/css/onepass-button.css). The href stays on the
                     Laravel PKCE redirect route; the logo is the local copy of the official asset. --}}
                <a class="onepass-btn onepass-btn--crimson" href="{{ route('onepass.redirect') }}" target="_top">
                    <img src="{{ asset('images/login/onepass-logo.png') }}" alt="OnePass" width="20" height="20">
                    <span>Sign in with OnePass</span>
                </a>
                <a class="login-docs-btn" href="{{ route('docs.index') }}">
                    <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                    <span>View documentation</span>
                    <i class="fa-solid fa-arrow-right login-docs-arrow" aria-hidden="true"></i>
                </a>
                <div class="login-divider"><span>Protected access</span></div>
                <div class="login-trust"><span class="login-trust-dot"></span><span>Your campus identity is verified securely through ICS OnePass.</span></div>
                <div class="login-footer">Need access? Contact your inventory administrator.</div>
            </div>
            <div class="login-panel-bottom"><span>Navotas Polytechnic College</span><span>Integrated Computer Society</span><span>© {{ now()->year }} Stockroom</span></div>
        </section>
    </main>
    <script src="{{ asset('js/login.js') }}?v={{ filemtime(public_path('js/login.js')) }}" defer></script>
</body>
</html>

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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
</head>
<body class="login-page">
    <main class="login-layout">
        <section class="login-showcase" aria-label="Stockroom inventory workspace">
            <a class="login-brand" href="{{ route('login') }}" aria-label="Stockroom home">
                <span class="login-brand-mark"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i></span>
                <span>Stockroom</span>
            </a>

            <div class="login-visual" aria-hidden="true">
                <svg class="login-art" viewBox="0 0 720 560" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <linearGradient id="artStroke" x1="142" y1="86" x2="585" y2="455" gradientUnits="userSpaceOnUse">
                            <stop stop-color="#F4A2A8"/><stop offset="1" stop-color="#A82B36"/>
                        </linearGradient>
                        <linearGradient id="artFill" x1="360" y1="135" x2="360" y2="420" gradientUnits="userSpaceOnUse">
                            <stop stop-color="#F9DADD" stop-opacity=".22"/><stop offset="1" stop-color="#B43943" stop-opacity=".04"/>
                        </linearGradient>
                    </defs>
                    <circle class="art-orbit orbit-one" cx="360" cy="280" r="210" stroke="white" stroke-opacity=".12" stroke-dasharray="3 10"/>
                    <circle class="art-orbit orbit-two" cx="360" cy="280" r="165" stroke="white" stroke-opacity=".13" stroke-dasharray="2 9"/>
                    <path class="art-path" d="M160 207 360 95l200 112v160L360 481 160 367V207Z" fill="url(#artFill)" stroke="url(#artStroke)" stroke-width="2"/>
                    <path d="m160 207 200 117 200-117M360 324v157M260 151l200 116v157M460 151 260 267v157" stroke="url(#artStroke)" stroke-width="2" stroke-linejoin="round"/>
                    <path d="m305 123 200 116v88" stroke="white" stroke-opacity=".28" stroke-width="1.5" stroke-dasharray="5 9"/>
                    <rect class="art-chip chip-a" x="95" y="130" width="88" height="56" rx="14" fill="#fff" fill-opacity=".09" stroke="#fff" stroke-opacity=".18"/>
                    <path d="M116 158h18l6-9 8 18 7-9h12" stroke="#F3A2A8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    <rect class="art-chip chip-b" x="532" y="333" width="100" height="64" rx="16" fill="#fff" fill-opacity=".09" stroke="#fff" stroke-opacity=".18"/>
                    <circle cx="555" cy="355" r="5" fill="#8CDCAB"/><path d="M569 355h43M550 375h56" stroke="#fff" stroke-opacity=".56" stroke-width="2" stroke-linecap="round"/>
                    <circle class="art-spark spark-a" cx="205" cy="381" r="5" fill="#F4A2A8"/><circle class="art-spark spark-b" cx="526" cy="135" r="4" fill="#8CDCAB"/>
                </svg>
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
                <div class="login-card-top"><span class="login-mobile-brand"><span class="login-brand-mark"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i></span> Stockroom</span><span class="login-secure"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Secure sign in</span></div>
                <p class="login-kicker">WELCOME TO STOCKROOM</p>
                <h1 id="loginHeading">Sign in to your workspace</h1>
                <p class="login-copy">Continue with your campus account to manage inventory.</p>
                @if (session('error'))
                    <div class="login-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ session('error') }}</span></div>
                @endif
                @if (session('success'))
                    <div class="login-success" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></div>
                @endif
                <a class="onepass-button" href="{{ route('onepass.redirect') }}">
                    <img src="https://ebula.neocities.org/onepass/assets/onepass-logo.png" alt="" width="22" height="22" onerror="this.hidden=true">
                    <span>Continue with OnePass</span>
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </a>
                <div class="login-divider"><span>Protected access</span></div>
                <div class="login-trust"><span class="login-trust-dot"></span><span>Your campus identity is verified securely through ICS OnePass.</span></div>
                <div class="login-footer">Need access? Contact your inventory administrator.</div>
            </div>
            <div class="login-panel-bottom"><span>Navotas Polytechnic College</span><span>Integrated Computer Society</span><span>© {{ now()->year }} Stockroom</span></div>
        </section>
    </main>
</body>
</html>

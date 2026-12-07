<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Sign in · Stockroom</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
</head>
<body class="login-page">
    <main class="login-card">
        <div class="login-brand"><span class="login-brand-mark"><i class="fa-solid fa-cubes-stacked" aria-hidden="true"></i></span><span>Stockroom</span></div>
        <p class="login-kicker">INVENTORY WORKSPACE</p>
        <h1>Your stock, in order.</h1>
        <p class="login-copy">Sign in with your campus identity to manage products, suppliers, and stock movements.</p>
        @if (session('error'))
            <div class="login-error" role="alert">{{ session('error') }}</div>
        @endif
        @if (session('success'))
            <div class="login-success" role="status">{{ session('success') }}</div>
        @endif
        <a class="onepass-button" href="{{ route('onepass.redirect') }}">
            <img src="https://onepass-gdbe.onrender.com/images/onepass-logo.png" alt="" width="20" height="20" onerror="this.hidden=true">
            <span>Sign in with OnePass</span>
            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
        </a>
        <div class="login-trust"><span class="login-trust-dot"></span> Secure campus identity · ICS OnePass</div>
        <div class="login-footer">Navotas Polytechnic College <span>·</span> Integrated Computer Society</div>
    </main>
</body>
</html>

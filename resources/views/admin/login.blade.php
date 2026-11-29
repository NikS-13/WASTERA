<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#172f22">
    @if (request()->attributes->get('tab_auth_context'))
        <meta name="tab-auth-context" content="{{ request()->attributes->get('tab_auth_context') }}">
    @endif
    <title>Login Administrator — Wastera</title>
    <link rel="icon" type="image/png" href="{{ asset('images/wastera-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/css/internal.css', 'resources/js/app.js'])
</head>
<body class="admin-login-body">
    <main class="admin-login-shell">
        <a class="admin-login-brand" href="{{ route('guest.home') }}">
            <img src="{{ asset('images/wastera-logo.png') }}" alt="Wastera">
        </a>
        <section class="admin-login-card" aria-labelledby="admin-login-title">
            <span class="internal-eyebrow">AREA TERBATAS</span>
            <h1 id="admin-login-title">Login Administrator</h1>
            <p>Gunakan akun administrator yang aktif untuk mengelola pengguna dan sistem.</p>
            @if ($errors->any())
                <div class="internal-alert is-error" role="alert">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('admin.login.store') }}">
                @csrf
                @if (request()->attributes->get('tab_auth_context'))
                    <input type="hidden" name="context" value="{{ request()->attributes->get('tab_auth_context') }}">
                @endif
                <div class="internal-field">
                    <label for="admin-email">Email administrator</label>
                    <input id="admin-email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                </div>
                <div class="internal-field">
                    <label for="admin-password">Kata sandi</label>
                    <input id="admin-password" name="password" type="password" autocomplete="current-password" required>
                </div>
                <label class="admin-login-remember"><input name="remember" type="checkbox" value="1"> Ingat sesi ini</label>
                <button class="internal-button" type="submit">Login Administrator</button>
            </form>
            <a class="admin-login-back" href="{{ route('admin.password.request') }}">Lupa kata sandi administrator?</a>
            <a class="admin-login-back" href="{{ route('guest.login') }}">Login pengguna operasional</a>
        </section>
    </main>
</body>
</html>

@extends('guest_public.layouts.guest')

@section('title', 'Login')

@section('content')
    <section class="login-page">
        <div class="login-decoration login-decoration-one"></div><div class="login-decoration login-decoration-two"></div>
        <div class="container login-layout">
            <div class="login-message">
                <div class="eyebrow"><span class="status-dot"></span> AKSES PENGGUNA</div>
                <h1>Pengelolaan limbah,<br><em>lebih terarah.</em></h1>
                <p>Login untuk mengakses ruang kerja sesuai peran dan kewenangan akun Anda.</p>
                <div class="login-points">
                    <div class="login-point"><span>01</span><div><b>Alur lebih terstruktur</b><small>Proses pencatatan disusun dalam satu alur.</small></div></div>
                    <div class="login-point"><span>02</span><div><b>Informasi lebih mudah ditelusuri</b><small>Ringkasan mengikuti tahapan pencatatan.</small></div></div>
                </div>
                <a class="login-back login-home-link" href="{{ route('guest.home') }}">← <span>Kembali ke beranda</span></a>
            </div>
            <div class="login-card">
                <div class="login-card-top"><img class="login-card-logo" src="{{ asset('images/wastera-logo.png') }}" alt="Wastera"><span class="login-status-chip"><span></span> AKSES PENGGUNA</span></div>
                <div class="login-card-title"><div><h2>Login ke sistem</h2><p>Gunakan akun yang diberikan oleh administrator.</p></div></div>
                @if (session('status'))
                    <div class="login-notice" role="status"><span>i</span><p>{{ session('status') }}</p></div>
                @endif
                @if (isset($currentUser) && $currentUser !== null)
                    <div class="login-notice" role="status">
                        <span>i</span>
                        <p>Tab ini sedang login sebagai <strong>{{ $currentUser->name }}</strong>. Anda dapat masuk dengan akun berbeda di tab ini.</p>
                    </div>
                @endif
                @if ($errors->any())
                    <div class="login-notice" role="alert"><span>!</span><p>{{ $errors->first() }}</p></div>
                @endif
                <form method="POST" action="{{ route('login.store') }}">
                    @csrf
                    @if (request()->attributes->get('tab_auth_context'))
                        <input type="hidden" name="context" value="{{ request()->attributes->get('tab_auth_context') }}">
                    @endif
                    <label for="login-email">Email</label>
                    <input id="login-email" name="email" type="email" placeholder="nama@contoh.com" autocomplete="username" value="{{ old('email') }}" required autofocus>
                    <label for="login-password">Kata sandi</label>
                    <div class="password-field"><input id="login-password" name="password" type="password" placeholder="Masukkan kata sandi" autocomplete="current-password" required><button type="button" class="password-toggle" aria-label="Tampilkan kata sandi" aria-pressed="false">Lihat</button></div>
                    <label class="login-remember"><input name="remember" type="checkbox" value="1"> Ingat saya di perangkat ini</label>
                    <button class="button button-primary login-submit" type="submit">Login</button>
                </form>
                <a class="login-reset-link" href="{{ route('password.request') }}">Lupa kata sandi?</a>
                <div class="login-card-foot">Akses terbatas untuk akun yang terdaftar dan aktif.</div>
            </div>
        </div>
    </section>
@endsection

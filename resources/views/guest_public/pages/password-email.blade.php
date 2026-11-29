@extends('guest_public.layouts.guest')

@section('title', 'Reset Kata Sandi')

@section('content')
    <section class="login-page">
        <div class="container login-layout">
            <div class="login-message">
                <div class="eyebrow"><span class="status-dot"></span> PEMULIHAN AKUN</div>
                <h1>Atur kembali<br><em>kata sandi Anda.</em></h1>
                <p>Masukkan email akun aktif. Kode verifikasi dikirim melalui email dan berlaku selama 10 menit.</p>
                <a class="login-back login-home-link" href="{{ route($isAdmin ? 'admin.login' : 'guest.login') }}">← <span>Kembali ke Login</span></a>
            </div>
            <div class="login-card">
                <div class="login-card-top"><img class="login-card-logo" src="{{ asset('images/wastera-logo.png') }}" alt="Wastera"></div>
                <div class="login-card-title"><div><h2>Lupa kata sandi?</h2><p>Verifikasi email untuk membuat kata sandi baru.</p></div></div>
                @if (session('status'))
                    <div class="login-notice" role="status"><p>{{ session('status') }}</p></div>
                @endif
                @if ($errors->any())
                    <div class="login-notice" role="alert"><p>{{ $errors->first() }}</p></div>
                @endif
                <form method="POST" action="{{ route($isAdmin ? 'admin.password.email' : 'password.email') }}">
                    @csrf
                    <label for="reset-email">Email akun</label>
                    <input id="reset-email" name="email" type="email" autocomplete="email" value="{{ $email }}" required autofocus>
                    <button class="button button-primary login-submit" type="submit">Kirim kode verifikasi</button>
                </form>

                @if (session('code_sent'))
                    <div class="password-recovery-divider"></div>
                    <form class="password-recovery-code" method="POST" action="{{ route($isAdmin ? 'admin.password.verify' : 'password.verify') }}">
                        @csrf
                        <input type="hidden" name="email" value="{{ $email }}">
                        <label for="recovery-code">Kode verifikasi 6 digit</label>
                        <input id="recovery-code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                        <label for="recovery-password">Kata sandi baru</label>
                        <input id="recovery-password" name="password" type="password" autocomplete="new-password" minlength="12" required>
                        <label for="recovery-password-confirmation">Konfirmasi kata sandi</label>
                        <input id="recovery-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required>
                        <button class="button button-primary login-submit" type="submit">Verifikasi dan simpan kata sandi</button>
                    </form>
                    <form class="password-recovery-resend" method="POST" action="{{ route($isAdmin ? 'admin.password.email' : 'password.email') }}">
                        @csrf
                        <input type="hidden" name="email" value="{{ $email }}">
                        <button class="login-reset-link" type="submit" data-resend-button>Kirim ulang kode</button>
                        <span class="password-recovery-countdown" data-resend-countdown data-seconds="{{ $resendCooldown }}" aria-live="polite"></span>
                    </form>
                @endif
                <div class="login-card-foot">Kode hanya dapat digunakan satu kali. Anda dapat meminta kode baru setiap 60 detik.</div>
            </div>
        </div>
    </section>
@endsection

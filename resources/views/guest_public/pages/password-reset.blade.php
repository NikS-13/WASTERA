@extends('guest_public.layouts.guest')

@section('title', 'Atur Kata Sandi Baru')

@section('content')
    <section class="login-page">
        <div class="container login-layout">
            <div class="login-message">
                <div class="eyebrow"><span class="status-dot"></span> PEMULIHAN AKUN</div>
                <h1>Buat kata sandi<br><em>yang baru.</em></h1>
                <p>Pilih kata sandi minimal 12 karakter dan jangan gunakan kata sandi yang dipakai untuk layanan lain.</p>
            </div>
            <div class="login-card">
                <div class="login-card-top"><img class="login-card-logo" src="{{ asset('images/wastera-logo.png') }}" alt="Wastera"></div>
                <div class="login-card-title"><div><h2>Atur kata sandi</h2><p>Lengkapi email dan kata sandi baru Anda.</p></div></div>
                @if ($errors->any())
                    <div class="login-notice" role="alert"><p>{{ $errors->first() }}</p></div>
                @endif
                <form method="POST" action="{{ route('password.update') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <label for="reset-email">Email</label>
                    <input id="reset-email" name="email" type="email" autocomplete="email" value="{{ old('email', $email) }}" required autofocus>
                    <label for="reset-password">Kata sandi baru</label>
                    <input id="reset-password" name="password" type="password" autocomplete="new-password" required>
                    <label for="reset-password-confirmation">Konfirmasi kata sandi</label>
                    <input id="reset-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                    <button class="button button-primary login-submit" type="submit">Simpan kata sandi baru</button>
                </form>
                <div class="login-card-foot">Tautan hanya dapat digunakan sekali dan memiliki masa berlaku terbatas.</div>
            </div>
        </div>
    </section>
@endsection

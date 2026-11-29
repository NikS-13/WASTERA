@extends('guest_public.layouts.guest')

@section('title', 'Kontak')

@section('content')
    @php($pageContent = app(\App\Services\PublicPageContent::class)->forPage('contact'))
    <x-public-page-sections page-key="contact" position="before" />
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Kontak</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section contact-section" data-public-preview-section="contact"><div class="container contact-grid">
        <div class="contact-copy"><div class="section-kicker">{{ $pageContent['contact']['eyebrow'] }}</div><h2>{{ $pageContent['contact']['headline_before'] }}<br><em>{{ $pageContent['contact']['headline_emphasis'] }}</em></h2><p class="body-copy">{{ $pageContent['contact']['description'] }}</p><div class="contact-info-card"><span class="contact-symbol">✳</span><div><b>{{ $pageContent['contact']['form_title'] }}</b><small>{{ $pageContent['contact']['form_note'] }}</small></div><span class="contact-status">AKTIF</span></div><div class="contact-privacy"><span>⌑</span> {{ $pageContent['contact']['privacy_note'] }}</div></div>
        <form class="contact-form" method="POST" action="{{ route('guest.contact.store') }}" data-local-form>
            @csrf
            <div class="form-heading"><div><b>{{ $pageContent['contact']['form_title'] }}</b><span>Kolom bertanda * wajib diisi.</span></div></div>
            @if (session('status'))
                <p class="form-feedback" role="status" aria-live="polite">{{ session('status') }}</p>
            @endif
            <label for="contact-name">Nama <span>*</span></label><input id="contact-name" name="name" type="text" placeholder="Nama Anda" autocomplete="name" maxlength="120" value="{{ old('name') }}" required>
            @error('name')<small class="contact-field-error">{{ $message }}</small>@enderror
            <label for="contact-email">Email <span>*</span></label><input id="contact-email" name="email" type="email" placeholder="nama@email.com" autocomplete="email" maxlength="254" value="{{ old('email') }}" required>
            @error('email')<small class="contact-field-error">{{ $message }}</small>@enderror
            <label for="contact-subject">Topik pertanyaan <span>*</span></label><select id="contact-subject" name="subject" required><option value="" disabled @selected(old('subject') === null)>Pilih topik</option><option value="Informasi sistem" @selected(old('subject') === 'Informasi sistem')>Informasi sistem</option><option value="Informasi pengangkutan limbah" @selected(old('subject') === 'Informasi pengangkutan limbah')>Informasi pengangkutan limbah</option><option value="Masukan dan saran" @selected(old('subject') === 'Masukan dan saran')>Masukan dan saran</option><option value="Lainnya" @selected(old('subject') === 'Lainnya')>Lainnya</option></select>
            @error('subject')<small class="contact-field-error">{{ $message }}</small>@enderror
            <label for="contact-message">Pesan <span>*</span></label><textarea id="contact-message" name="message" rows="4" maxlength="5000" placeholder="Tuliskan pertanyaan atau masukan Anda..." required>{{ old('message') }}</textarea>
            @error('message')<small class="contact-field-error">{{ $message }}</small>@enderror
            <button class="button button-primary form-submit" type="submit">{{ $pageContent['contact']['submit_label'] }} <span>→</span></button>
            <small class="form-disclaimer">{{ $pageContent['contact']['disclaimer'] }}</small>
        </form>
    </div></section>
    <x-public-page-sections page-key="contact" position="after" />
@endsection

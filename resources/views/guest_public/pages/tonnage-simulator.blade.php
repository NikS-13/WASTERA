@extends('guest_public.layouts.guest')

@section('title', 'Simulasi Perhitungan Tonase')

@section('content')
    <section class="page-hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span><a href="{{ route('guest.education') }}">Edukasi Limbah</a><span>/</span> Simulasi Tonase</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> SIMULASI EDUKASI</div><h1 data-tonnage-preview="page_heading">{{ $settings->page_heading }}</h1></div><p data-tonnage-preview="page_description">{{ $settings->page_description }}</p></div>
    </div></section>
    <section class="section"><div class="container simulator-layout">
        <form class="simulator-card" data-local-form data-tonnage-simulator novalidate>
            <div class="section-kicker">MASUKKAN NILAI CONTOH</div>
            <h2 data-tonnage-preview="form_heading">{{ $settings->form_heading }}</h2>
            <label for="simulator-gross" data-tonnage-preview="gross_label">{{ $settings->gross_label }}</label>
            <input id="simulator-gross" name="gross" type="number" inputmode="decimal" min="0" step="any" required placeholder="Contoh: 18000">
            <small data-tonnage-preview="gross_help">{{ $settings->gross_help }}</small>
            <label for="simulator-tare" data-tonnage-preview="tare_label">{{ $settings->tare_label }}</label>
            <input id="simulator-tare" name="tare" type="number" inputmode="decimal" min="0" step="any" required placeholder="Contoh: 8000">
            <small data-tonnage-preview="tare_help">{{ $settings->tare_help }}</small>
            <button class="button button-primary" type="submit"><span data-tonnage-preview="submit_label">{{ $settings->submit_label }}</span> <span class="pixel-action-marker" aria-hidden="true"></span></button>
            <p class="simulator-error" data-simulator-error role="alert" hidden></p>
        </form>
        <aside class="simulator-result" aria-live="polite">
            <span class="simulator-result-label" data-tonnage-preview="result_label">{{ $settings->result_label }}</span>
            <strong data-simulator-result>— <small>kg</small></strong>
            <p data-simulator-tonnes data-tonnage-preview="result_prompt">{{ $settings->result_prompt }}</p>
            <div class="simulator-formula"><span>Netto</span><b>=</b><span>Bruto − Tara</span></div>
            <div class="education-disclaimer" data-tonnage-preview="example">{{ $settings->example }}</div>
        </aside>
    </div></section>
    <section class="section section-soft"><div class="container"><div class="education-disclaimer" data-tonnage-preview="disclaimer"><strong>Catatan:</strong> <span>{{ $settings->disclaimer }}</span></div></div></section>
@endsection

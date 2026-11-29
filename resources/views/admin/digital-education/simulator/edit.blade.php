@extends('layouts.admin')

@section('title', 'Kelola Simulasi Tonase')
@section('breadcrumb', 'DIGITALISASI & EDUKASI / SIMULASI TONASE')

@section('content')
    @include('admin.digital-education.navigation')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">DIGITALISASI &amp; EDUKASI</span>
            <h1>Pengaturan simulasi tonase</h1>
            <p>Kelola judul, keterangan, dan panduan yang tampil pada simulasi publik. Perhitungan Netto tetap memakai Bruto dikurangi Tara.</p>
        </div>
        <div class="internal-heading-actions">
            <a class="internal-button internal-button-secondary" href="{{ route('guest.tonnage-simulator') }}" target="_blank" rel="noopener">Lihat halaman</a>
            <button class="internal-button" type="button" data-open-simulator-dialog>Ubah pengaturan</button>
        </div>
    </div>
    <section class="internal-panel">
        <p class="internal-modal-description">Perubahan pratinjau ditampilkan langsung pada elemen yang dipilih di halaman simulasi publik.</p>
    </section>

    <dialog class="internal-modal public-content-modal digital-education-modal education-simulator-dialog" aria-labelledby="simulator-modal-title" data-simulator-dialog @if ($errors->any()) data-open-education-modal-on-load @endif>
        <div class="internal-modal-shell">
            <div class="internal-modal-heading">
                <div><span class="internal-eyebrow">SIMULASI TONASE</span><h2 id="simulator-modal-title">Ubah pengaturan</h2></div>
                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
            </div>
            <form method="POST" action="{{ route('admin.digital-education.simulator.update') }}" data-simulator-form data-preview-src="{{ route('guest.tonnage-simulator') }}">
                @csrf
                @method('PUT')
                <div class="public-content-editor-layout">
                    <div class="education-simulator-editor-grid">
                    @foreach ([
                        'page_heading' => ['Judul halaman', 180],
                        'page_description' => ['Deskripsi halaman', 2000],
                        'form_heading' => ['Judul formulir', 180],
                        'gross_label' => ['Label berat Bruto', 80],
                        'gross_help' => ['Petunjuk berat Bruto', 255],
                        'tare_label' => ['Label berat Tara', 80],
                        'tare_help' => ['Petunjuk berat Tara', 255],
                        'submit_label' => ['Label tombol hitung', 80],
                        'result_label' => ['Label hasil', 80],
                        'result_prompt' => ['Petunjuk hasil awal', 255],
                        'example' => ['Contoh perhitungan', 1000],
                        'disclaimer' => ['Catatan edukasi', 2000],
                    ] as $field => [$label, $maximum])
                        <div class="internal-field {{ in_array($field, ['page_description', 'example', 'disclaimer'], true) ? 'internal-field-full' : '' }}">
                            <label for="simulator-{{ $field }}">{{ $label }}</label>
                            @if (in_array($field, ['page_description', 'example', 'disclaimer'], true))
                                <textarea id="simulator-{{ $field }}" name="{{ $field }}" rows="3" maxlength="{{ $maximum }}" required data-tonnage-preview-input="{{ $field }}">{{ old($field, $settings->{$field}) }}</textarea>
                            @else
                                <input id="simulator-{{ $field }}" name="{{ $field }}" value="{{ old($field, $settings->{$field}) }}" maxlength="{{ $maximum }}" required data-tonnage-preview-input="{{ $field }}">
                            @endif
                            @error($field)<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                    @endforeach
                    </div>
                    <aside class="public-content-preview education-content-preview">
                        <span class="public-content-preview-kicker">PRATINJAU FRONTEND · ELEMEN TERPILIH</span>
                        <iframe class="public-content-live-frame education-live-frame" title="Pratinjau elemen simulasi tonase yang sedang diedit" data-simulator-live-frame loading="lazy"></iframe>
                        <p class="public-content-preview-status" role="status" aria-live="polite" data-simulator-preview-status>Pilih kolom untuk melihat bagian frontend terkait.</p>
                    </aside>
                </div>
                <div class="internal-modal-actions">
                    <button class="internal-button" type="submit">Simpan pengaturan</button>
                    <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                </div>
            </form>
        </div>
    </dialog>
@endsection

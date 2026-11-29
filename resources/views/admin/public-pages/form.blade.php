@extends('layouts.admin')

@section('title', ($section->exists ? 'Ubah' : 'Tambah').' Blok Halaman Publik')
@section('breadcrumb', 'HALAMAN PUBLIK / '.$pageDefinition['label'].' / '.($section->exists ? 'UBAH BLOK' : 'BLOK BARU'))

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">{{ $pageDefinition['label'] }}</span>
            <h1>{{ $section->exists ? 'Ubah blok' : 'Tambah blok' }}</h1>
            <p>Isi teks biasa. HTML dan script tidak dijalankan pada halaman publik.</p>
        </div>
        <a class="internal-button internal-button-secondary" href="{{ route('admin.public-pages.index', $pageKey) }}">Kembali ke {{ $pageDefinition['label'] }}</a>
    </div>

    @if ($pageKey === 'login')
        <div class="internal-alert is-warning" role="note">Halaman Masuk hanya menerima informasi tambahan; formulir dan alur autentikasi tetap.</div>
    @endif

    <section class="internal-panel internal-form-panel">
        <form method="POST" action="{{ $section->exists ? route('admin.public-pages.sections.update', [$pageKey, $section->id]) : route('admin.public-pages.sections.store', $pageKey) }}">
            @csrf
            @if ($section->exists)
                @method('PUT')
            @endif
            <div class="internal-form-grid">
                <div class="internal-field internal-field-full">
                    <label for="section-title">Judul blok</label>
                    <input id="section-title" name="title" value="{{ old('title', $section->title) }}" maxlength="180" required>
                    @error('title')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field internal-field-full">
                    <label for="section-body">Isi informasi</label>
                    <textarea id="section-body" name="body" rows="7" maxlength="10000" required>{{ old('body', $section->body) }}</textarea>
                    <small class="internal-field-help">Teks ditampilkan apa adanya dan diamankan otomatis; gunakan baris baru untuk memisahkan paragraf.</small>
                    @error('body')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="section-link-label">Label tautan (opsional)</label>
                    <input id="section-link-label" name="link_label" value="{{ old('link_label', $section->link_label) }}" maxlength="80">
                    @error('link_label')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="section-link-url">URL tautan (opsional)</label>
                    <input id="section-link-url" name="link_url" type="url" value="{{ old('link_url', $section->link_url) }}" maxlength="2048" placeholder="https://...">
                    @error('link_url')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="section-position">Posisi blok</label>
                    <select id="section-position" name="position" required>
                        <option value="before" @selected(old('position', $section->position) === 'before')>Sebelum konten utama</option>
                        <option value="after" @selected(old('position', $section->position) === 'after')>Sesudah konten utama</option>
                    </select>
                    @error('position')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="section-order">Urutan</label>
                    <input id="section-order" name="sort_order" type="number" min="0" max="65535" step="1" value="{{ old('sort_order', $section->sort_order ?? 0) }}" required>
                    @error('sort_order')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field internal-field-full">
                    <label class="internal-checkbox">
                        <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $section->is_published))>
                        Terbitkan blok pada halaman publik
                    </label>
                    @error('is_published')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="internal-form-actions">
                <button class="internal-button" type="submit">Simpan blok</button>
                <a class="internal-button internal-button-secondary" href="{{ route('admin.public-pages.index', $pageKey) }}">Batal</a>
            </div>
        </form>
    </section>
@endsection

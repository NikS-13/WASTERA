@extends('layouts.admin')

@section('title', 'Konten Publik')
@section('breadcrumb', 'WEBSITE PUBLIK / KONTEN')

@section('content')
    @if (in_array($managedType, ['digitalization', 'education', 'classification', 'video', 'guide', 'glossary', 'regulation'], true))
        @include('admin.digital-education.navigation')
    @endif
    @php($failedModalId = old('_modal_id'))
    @php($failedModalId = is_string($failedModalId) && ctype_digit($failedModalId) && strlen($failedModalId) <= 20 ? $failedModalId : '')
    @php($failedModalContent = $failedModalId !== '' ? $contents->getCollection()->firstWhere('id', (int) $failedModalId) : null)
    @php($failedModalIsCreate = old('_modal_id') === 'create')
    @php($failedModalIsOpenable = $failedModalIsCreate || $failedModalContent !== null)
    @php($failedModalAction = $failedModalContent ? route('admin.public-content.update', $managedType ? [$failedModalContent, 'type' => $managedType] : $failedModalContent) : route('admin.public-content.store', $managedType ? ['type' => $managedType] : []))
    @php($modalType = old('type', $managedType ?? 'article'))
    @php($contentTypeLabel = $managedType ? (new \App\Models\PublicContent(['type' => $managedType]))->typeLabel() : 'Konten publik')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">WEBSITE PUBLIK</span><h1>{{ $contentTypeLabel }}</h1><p>Kelola konten halaman ini. Hanya konten terbit yang terlihat oleh pengunjung.</p></div>
        <div class="internal-heading-actions">
            <button class="internal-button" type="button" data-open-public-content-modal="create" data-store-action="{{ route('admin.public-content.store', $managedType ? ['type' => $managedType] : []) }}" data-next-sort-order="{{ $nextSortOrder }}" @if ($managedType) data-content-type="{{ $managedType }}" @endif>Tambah konten</button>
        </div>
    </div>
    @include('admin.digital-education._page-content-sections')
    <section class="internal-panel">
        <form class="internal-filter-form" method="GET" action="{{ route('admin.public-content.index') }}">
            <label for="content-search">Cari</label><input id="content-search" type="search" name="q" value="{{ $searchQuery }}" placeholder="Judul, slug, kategori">
            <label for="content-type">Jenis konten</label><select id="content-type" name="type"><option value="">Semua jenis</option>@foreach ($types as $type)<option value="{{ $type }}" @selected(request('type') === $type)>{{ (new \App\Models\PublicContent(['type' => $type]))->typeLabel() }}</option>@endforeach</select>
            <button class="internal-button" type="submit">Terapkan</button>
        </form>
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Konten</th><th>Jenis</th><th>Urutan</th><th>Status publikasi</th><th>Diperbarui</th><th>Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($contents as $content)
                        <tr>
                            <td><strong>{{ $content->title }}</strong><small>{{ $content->slug }} · {{ $content->category }}</small></td>
                            <td>{{ $content->typeLabel() }}</td>
                            <td>{{ $content->sort_order }}</td>
                            <td><span class="internal-status {{ $content->is_published && ($content->published_at === null || $content->published_at->isPast()) ? 'is-approved' : 'is-pending' }}">{{ $content->is_published && ($content->published_at === null || $content->published_at->isPast()) ? 'Terbit' : 'Draft / terjadwal' }}</span></td>
                            <td>{{ $content->updated_at->format('d-m-Y H:i') }}</td>
                            <td>
                                <div class="internal-action-group">
                                    <button
                                        class="internal-table-link"
                                        type="button"
                                        data-open-public-content-modal="edit"
                                        data-update-action="{{ route('admin.public-content.update', $managedType ? [$content, 'type' => $managedType] : $content) }}"
                                        data-content-id="{{ $content->id }}"
                                        data-content-type="{{ $content->type }}"
                                        data-title="{{ $content->title }}"
                                        data-slug="{{ $content->slug }}"
                                        data-category="{{ $content->category }}"
                                        data-summary="{{ $content->summary }}"
                                        data-body="{{ $content->body }}"
                                        data-youtube-url="{{ $content->youtube_url }}"
                                        data-link-url="{{ $content->link_url }}"
                                        data-thumbnail-url="{{ $content->thumbnail_url }}"
                                        data-duration="{{ $content->duration }}"
                                        data-sort-order="{{ $content->sort_order }}"
                                        data-published-at="{{ $content->published_at?->format('Y-m-d\TH:i') }}"
                                        data-is-published="{{ $content->is_published ? '1' : '0' }}"
                                    >Edit</button>
                                    <button
                                        class="internal-table-link internal-danger-link"
                                        type="button"
                                        data-open-delete-dialog
                                        data-delete-action="{{ route('admin.public-content.destroy', $managedType ? [$content, 'type' => $managedType] : $content) }}"
                                        data-delete-title="Hapus konten “{{ $content->title }}”?"
                                    >Hapus</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="6">Belum ada konten pada kategori ini. Bagian teks halaman di atas tetap dapat dikelola.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $contents->links() }}
    </section>

    <dialog class="internal-modal public-content-modal digital-education-modal public-content-editor-modal" aria-labelledby="public-content-modal-title" data-public-content-dialog @if ($failedModalIsOpenable) data-open-education-modal-on-load @endif>
        <div class="internal-modal-shell">
            <div class="internal-modal-heading">
                <div><span class="internal-eyebrow">KELOLA KONTEN PUBLIK</span><h2 id="public-content-modal-title" data-public-content-modal-title>{{ $failedModalContent ? 'Edit konten' : 'Tambah konten' }}</h2></div>
                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
            </div>
            <form
                method="POST"
                action="{{ $failedModalAction }}"
                data-public-content-form
                data-async-internal-action="1"
                data-live-education-preview
                data-store-action="{{ route('admin.public-content.store', $managedType ? ['type' => $managedType] : []) }}"
                data-preview-src-digitalization="{{ route('guest.digitalization') }}"
                data-preview-src-education="{{ route('guest.education') }}"
                data-preview-src-classification="{{ route('guest.classification') }}"
                data-preview-src-video="{{ route('guest.videos') }}"
                data-preview-src-guide="{{ route('guest.management-guide') }}"
                data-preview-src-glossary="{{ route('guest.glossary') }}"
                data-preview-src-regulation="{{ route('guest.regulations') }}"
                data-preview-src-article="{{ route('guest.articles') }}"
            >
                @csrf
                <input type="hidden" name="_method" value="PUT" data-public-content-method @disabled(! $failedModalContent)>
                <input type="hidden" name="_modal_id" value="{{ $failedModalContent ? $failedModalContent->id : 'create' }}" data-public-content-modal-id>
                <div class="public-content-editor-layout">
                    <div class="public-content-fields education-management-fields">
                        @if ($managedType)
                            <input type="hidden" name="type" value="{{ $managedType }}" data-content-type-value>
                            <div class="internal-field"><label for="public-content-type-label">Jenis konten</label><input id="public-content-type-label" value="{{ (new \App\Models\PublicContent(['type' => $managedType]))->typeLabel() }}" disabled></div>
                        @else
                            <div class="internal-field">
                                <label for="public-content-type">Jenis konten</label>
                                <select id="public-content-type" name="type" required data-content-type-value>
                                    @foreach ($types as $type)
                                        <option value="{{ $type }}" @selected($modalType === $type)>{{ (new \App\Models\PublicContent(['type' => $type]))->typeLabel() }}</option>
                                    @endforeach
                                </select>
                                @error('type')<small class="internal-field-error">{{ $message }}</small>@enderror
                            </div>
                        @endif
                        <div class="internal-field">
                            <label for="public-content-category">Kategori</label>
                            <input id="public-content-category" name="category" value="{{ old('category', '') }}" maxlength="80" required placeholder="Contoh: Pemilahan limbah" list="public-content-category-options" data-content-preview-input>
                            <datalist id="public-content-category-options"><option value="B3"><option value="NON-B3"><option value="PRINSIP"><option value="KARAKTERISTIK"><option value="CONTOH INDUSTRI"><option value="ISTILAH"><option value="PERATURAN PEMERINTAH"><option value="Pengenalan Limbah B3 dan Non-B3"><option value="Klasifikasi dan Karakteristik"><option value="Simbol dan Label Limbah"><option value="Pemilahan dan Penyimpanan"><option value="Prosedur Pengangkutan"><option value="Proses Penimbangan"><option value="Keselamatan dan Kesehatan Kerja (K3)"><option value="Pengelolaan Limbah Industri"><option value="Dampak Lingkungan"><option value="Pengurangan Limbah"><option value="Teknologi Pengelolaan"><option value="Informasi Regulasi"></datalist>
                            @error('category')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label for="public-content-title">Judul</label>
                            <input id="public-content-title" name="title" value="{{ old('title', '') }}" maxlength="180" required data-content-preview-input>
                            @error('title')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label for="public-content-slug">Slug URL</label>
                            <input id="public-content-slug" name="slug" value="{{ old('slug', '') }}" maxlength="255" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" required>
                            <small class="internal-field-help">Huruf kecil, angka, dan tanda hubung; contoh: mengenal-limbah-b3.</small>
                            @error('slug')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label for="public-content-sort-order">Urutan tampil</label>
                            <input id="public-content-sort-order" name="sort_order" type="number" min="0" max="65535" value="{{ old('sort_order', $nextSortOrder) }}" data-content-preview-input>
                            @error('sort_order')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label for="public-content-summary">Ringkasan</label>
                            <textarea id="public-content-summary" name="summary" rows="3" maxlength="600" required data-content-preview-input>{{ old('summary', '') }}</textarea>
                            <small class="internal-field-help">Ditampilkan pada kartu konten publik.</small>
                            @error('summary')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field" data-content-field="body" @if ($modalType === 'video') hidden @endif>
                            <label for="public-content-body">{{ $managedType === 'digitalization' ? 'Label tombol kartu' : 'Isi materi / artikel' }}</label>
                            <textarea id="public-content-body" name="body" rows="5" maxlength="50000" @required(! in_array($modalType, ['video', 'education', 'classification', 'guide', 'glossary', 'regulation'], true)) @disabled($modalType === 'video') data-content-preview-input>{{ old('body', '') }}</textarea>
                            <small class="internal-field-help">{{ $managedType === 'digitalization' ? 'Ditampilkan sebagai teks tombol pada kartu hub.' : 'Teks biasa; HTML tidak dijalankan. Untuk istilah, isi ringkasan dengan definisi singkat.' }}</small>
                            @error('body')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field" data-content-field="youtube_url" data-content-visible-for="video regulation" @if (! in_array($modalType, ['video', 'regulation'], true)) hidden @endif>
                            <label for="public-content-youtube-url">Tautan video YouTube atau sumber regulasi resmi</label>
                            <input id="public-content-youtube-url" type="url" name="youtube_url" value="{{ old('youtube_url', '') }}" maxlength="2048" placeholder="https://www.youtube.com/watch?v=xxxxxxxxxxx" @required(in_array($modalType, ['video', 'regulation'], true)) @disabled(! in_array($modalType, ['video', 'regulation'], true))>
                            <small class="internal-field-help">Video hanya menerima tautan YouTube yang valid; materi regulasi harus memakai domain pemerintah .go.id.</small>
                            @error('youtube_url')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field" data-content-field="link_url">
                            <label for="public-content-link-url">Tautan tujuan (opsional)</label>
                            <input id="public-content-link-url" type="url" name="link_url" value="{{ old('link_url', '') }}" maxlength="2048" placeholder="https://... atau tautan internal" @required($modalType === 'digitalization')>
                            <small class="internal-field-help">Kartu Digitalisasi &amp; Edukasi wajib menuju halaman dalam domain WASTERA.</small>
                            @error('link_url')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field" data-content-field="thumbnail_url">
                            <label for="public-content-thumbnail-url">URL gambar thumbnail (opsional)</label>
                            <input id="public-content-thumbnail-url" type="url" name="thumbnail_url" value="{{ old('thumbnail_url', '') }}" maxlength="2048" placeholder="https://...">
                            @error('thumbnail_url')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field" data-content-field="duration" data-content-visible-for="video" @if ($modalType !== 'video') hidden @endif>
                            <label for="public-content-duration">Durasi video (opsional)</label>
                            <input id="public-content-duration" name="duration" value="{{ old('duration', '') }}" maxlength="20" placeholder="Contoh: 05:30" @disabled($modalType !== 'video')>
                            @error('duration')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label for="public-content-published-at">Tanggal publikasi / mulai tayang</label>
                            <input id="public-content-published-at" type="datetime-local" name="published_at" value="{{ old('published_at', '') }}">
                            @error('published_at')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label class="internal-checkbox"><input type="checkbox" name="is_published" value="1" @checked(old('is_published') === '1') data-content-preview-published> Terbitkan konten pada atau setelah tanggal publikasi</label>
                            <small class="internal-field-help">Konten draft tidak dapat diakses pengunjung. Tinjau sebelum diterbitkan.</small>
                        </div>
                    </div>
                    <aside class="public-content-preview education-content-preview">
                        <span class="public-content-preview-kicker">PRATINJAU FRONTEND · BAGIAN YANG DIKELOLA</span>
                        <div class="education-preview-frame-scroll" data-education-preview-scroll>
                            <iframe class="public-content-live-frame education-live-frame" title="Pratinjau bagian frontend yang sedang dikelola" data-education-live-frame loading="lazy"></iframe>
                        </div>
                        <p class="public-content-preview-status" role="status" aria-live="polite" data-education-preview-status>Memuat komponen halaman publik…</p>
                    </aside>
                </div>
                <div class="internal-modal-actions">
                    <button class="internal-button" type="submit">Simpan konten</button>
                    <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                </div>
            </form>
        </div>
    </dialog>

    <dialog class="internal-modal internal-delete-dialog" aria-labelledby="delete-content-title" data-delete-content-dialog>
        <div class="internal-modal-shell">
            <div class="internal-modal-heading">
                <div><span class="internal-eyebrow">KONFIRMASI</span><h2 id="delete-content-title" data-delete-title>Hapus konten?</h2></div>
                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
            </div>
            <p class="internal-modal-description">Konten yang dihapus tidak dapat dipulihkan.</p>
            <form method="POST" action="" data-delete-content-form data-async-internal-action="1">
                @csrf
                @method('DELETE')
                <div class="internal-modal-actions">
                    <button class="internal-button internal-button-danger" type="submit">Hapus konten</button>
                    <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                </div>
            </form>
        </div>
    </dialog>
@endsection

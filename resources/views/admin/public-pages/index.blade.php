@extends('layouts.admin')

@section('title', 'Kelola Halaman Publik')
@section('breadcrumb', 'HALAMAN PUBLIK / '.$pageDefinition['label'])

@section('content')
    <div class="public-page-management-nav">
        <span class="internal-eyebrow">KONTEN HALAMAN PUBLIK</span>
        <nav class="internal-page-tabs" aria-label="Pilih halaman publik">
            @foreach ($pages as $key => $page)
                <a href="{{ route('admin.public-pages.index', $key) }}" @class(['is-active' => $pageKey === $key]) @if ($pageKey === $key) aria-current="page" @endif>
                    Kelola {{ $page['label'] }}
                </a>
            @endforeach
        </nav>
    </div>

    <div class="internal-page-heading">
        <div>
            <h1>Kelola {{ $pageDefinition['label'] }}</h1>
            <p>Pratinjau menampilkan halaman publik aktual pada bagian yang dipilih. Perubahan belum disimpan sampai Anda menekan tombol simpan.</p>
        </div>
        <div class="internal-heading-actions">
            <a class="internal-button internal-button-secondary" href="{{ route($pageDefinition['route']) }}" target="_blank" rel="noopener">Lihat halaman</a>
        </div>
    </div>

    <section class="internal-panel">
        <div class="internal-panel-heading">
            <div><span class="internal-eyebrow">BAGIAN HALAMAN</span><h2>Konten {{ $pageDefinition['label'] }}</h2></div>
        </div>
        <div class="public-page-content-grid">
            @foreach ($contentSections as $managedSection)
                <article class="public-page-content-card">
                    <div class="public-page-content-card-copy">
                        <span class="internal-status-pill {{ $managedSection['record']?->is_published ? 'is-active' : 'is-inactive' }}">
                            {{ $managedSection['record']?->is_published ? 'Kustom' : 'Teks bawaan' }}
                        </span>
                        <h3>{{ $managedSection['definition']['label'] }}</h3>
                        <p>{{ count($managedSection['definition']['fields']) }} bagian teks dapat dikelola.</p>
                    </div>
                    <button class="internal-button internal-button-secondary" type="button" data-open-dialog="content-{{ $managedSection['key'] }}">Kelola konten</button>
                </article>
            @endforeach
        </div>
    </section>

    @if ($pageKey === 'contact')
        <section class="internal-panel">
            <div class="internal-panel-heading">
                <div>
                    <span class="internal-eyebrow">PESAN DARI PENGUNJUNG</span>
                    <h2>Kotak masuk Kontak <small>({{ $contactMessages->total() }} pesan)</small></h2>
                </div>
            </div>
            @if ($contactMessages->isEmpty())
                <div class="internal-empty"><strong>Belum ada pesan masuk.</strong><p>Pesan yang dikirim melalui formulir Kontak publik akan muncul di sini.</p></div>
            @else
                <div class="internal-table-wrap">
                    <table class="internal-table">
                        <thead>
                            <tr>
                                <th>Pengirim</th>
                                <th>Topik</th>
                                <th>Pesan</th>
                                <th>Waktu diterima</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($contactMessages as $contactMessage)
                                <tr>
                                    <td data-label="Pengirim">
                                        <strong>{{ $contactMessage->name }}</strong>
                                        <p><a href="mailto:{{ $contactMessage->email }}">{{ $contactMessage->email }}</a></p>
                                    </td>
                                    <td data-label="Topik">{{ $contactMessage->subject }}</td>
                                    <td data-label="Pesan"><div class="contact-message-body">{{ $contactMessage->message }}</div></td>
                                    <td data-label="Waktu diterima">{{ $contactMessage->created_at->format('d/m/Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $contactMessages->links() }}
            @endif
        </section>
    @endif

    <section class="internal-panel public-page-custom-panel">
        <div class="internal-panel-heading">
            <div><span class="internal-eyebrow">BLOK TAMBAHAN</span><h2>Informasi tambahan <small>({{ $sections->count() }} blok)</small></h2></div>
            <button class="internal-button" type="button" data-open-custom-dialog="create" data-store-action="{{ route('admin.public-pages.sections.store', $pageKey) }}">Tambah blok</button>
        </div>
        @if ($sections->isEmpty())
            <div class="internal-empty"><strong>Belum ada blok tambahan.</strong><p>Gunakan blok tambahan untuk menambahkan informasi baru tanpa mengubah struktur utama halaman.</p></div>
        @else
            <div class="internal-table-wrap">
                <table class="internal-table">
                    <thead>
                        <tr>
                            <th>Blok</th>
                            <th>Status</th>
                            <th>Posisi</th>
                            <th>Urutan</th>
                            <th class="internal-actions-heading">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sections as $section)
                        <tr>
                            <td data-label="Blok">
                                <div>
                                    <strong>{{ $section->title }}</strong>
                                    <p>{{ \Illuminate\Support\Str::limit($section->body, 180) }}</p>
                                </div>
                            </td>
                            <td data-label="Status">
                                <span class="internal-status-pill {{ $section->is_published ? 'is-active' : 'is-inactive' }}">{{ $section->is_published ? 'Terbit' : 'Nonaktif' }}</span>
                            </td>
                            <td data-label="Posisi">{{ $section->position === 'before' ? 'Sebelum konten utama' : 'Sesudah konten utama' }}</td>
                            <td data-label="Urutan">{{ $section->sort_order }}</td>
                            <td data-label="Tindakan">
                                <div class="internal-action-group">
                                    <button
                                        class="internal-table-link"
                                        type="button"
                                        data-open-custom-dialog="edit"
                                        data-update-action="{{ route('admin.public-pages.sections.update', [$pageKey, $section->id]) }}"
                                        data-section-id="{{ $section->id }}"
                                        data-title="{{ $section->title }}"
                                        data-body="{{ $section->body }}"
                                        data-link-label="{{ $section->link_label }}"
                                        data-link-url="{{ $section->link_url }}"
                                        data-position="{{ $section->position }}"
                                        data-sort-order="{{ $section->sort_order }}"
                                        data-is-published="{{ $section->is_published ? '1' : '0' }}"
                                    >Ubah</button>
                                    <form method="POST" action="{{ route('admin.public-pages.sections.toggle-publication', [$pageKey, $section->id]) }}" data-confirm="{{ $section->is_published ? 'Nonaktifkan' : 'Aktifkan' }} blok “{{ $section->title }}”?" data-async-internal-action="1">
                                        @csrf
                                        @method('PATCH')
                                        <button class="internal-table-link" type="submit">{{ $section->is_published ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                    <button
                                        class="internal-table-link internal-danger-link"
                                        type="button"
                                        data-open-delete-dialog
                                        data-delete-action="{{ route('admin.public-pages.sections.destroy', [$pageKey, $section->id]) }}"
                                        data-delete-title="Hapus blok “{{ $section->title }}”?"
                                    >Hapus</button>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @foreach ($contentSections as $managedSection)
        @php($sectionKey = $managedSection['key'])
        @php($sectionDefinition = $managedSection['definition'])
        @php($sectionValues = $managedSection['values'])
        @php($sectionErrorKeys = array_map(fn ($fieldKey) => 'content.'.$sectionKey.'.'.$fieldKey, array_keys($sectionDefinition['fields'])))
        <dialog class="internal-modal public-content-modal" id="content-{{ $sectionKey }}" aria-labelledby="content-title-{{ $sectionKey }}" data-page-content-dialog @if ($errors->hasAny($sectionErrorKeys)) data-open-on-load @endif>
            <div class="internal-modal-shell">
                <div class="internal-modal-heading">
                    <div><span class="internal-eyebrow">KELOLA BAGIAN HALAMAN</span><h2 id="content-title-{{ $sectionKey }}">{{ $sectionDefinition['label'] }}</h2></div>
                    <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
                </div>
                <form method="POST" action="{{ route('admin.public-pages.content.save', [$pageKey, $sectionKey]) }}" data-live-preview-form data-preview-section="{{ $sectionKey }}" data-async-internal-action="1">
                    @csrf
                    <div class="public-content-editor-layout">
                        <div class="public-content-fields">
                            @foreach ($sectionDefinition['fields'] as $fieldKey => $field)
                                @php($oldFieldValue = old('content.'.$sectionKey.'.'.$fieldKey))
                                @php($fieldValue = is_string($oldFieldValue) ? $oldFieldValue : $sectionValues[$fieldKey])
                                <div class="internal-field">
                                    <label for="content-{{ $sectionKey }}-{{ $fieldKey }}">{{ $field['label'] }}</label>
                                    @if (strlen($fieldValue) > 105)
                                        <textarea id="content-{{ $sectionKey }}-{{ $fieldKey }}" name="content[{{ $sectionKey }}][{{ $fieldKey }}]" rows="3" maxlength="1000" required data-preview-input="{{ $fieldKey }}" data-preview-baseline="{{ $sectionValues[$fieldKey] }}">{{ $fieldValue }}</textarea>
                                    @else
                                        <input id="content-{{ $sectionKey }}-{{ $fieldKey }}" name="content[{{ $sectionKey }}][{{ $fieldKey }}]" value="{{ $fieldValue }}" maxlength="1000" required data-preview-input="{{ $fieldKey }}" data-preview-baseline="{{ $sectionValues[$fieldKey] }}">
                                    @endif
                                    @error('content.'.$sectionKey.'.'.$fieldKey)<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                            @endforeach
                        </div>
                        <aside class="public-content-preview">
                            <span class="public-content-preview-kicker">PRATINJAU FRONTEND · {{ $pageDefinition['label'] }}</span>
                            <iframe
                                class="public-content-live-frame"
                                title="Pratinjau langsung {{ $pageDefinition['label'] }} — {{ $sectionDefinition['label'] }}"
                                data-live-page-preview
                                data-preview-src="{{ route($pageDefinition['route']) }}"
                                loading="lazy"
                            ></iframe>
                            <p class="public-content-preview-status" role="status" aria-live="polite" data-preview-status>Memuat halaman untuk pratinjau…</p>
                        </aside>
                    </div>
                    <div class="internal-modal-actions">
                        <button class="internal-button" type="submit">Simpan perubahan</button>
                        @if ($managedSection['record'])
                            <button
                                class="internal-button internal-button-danger"
                                type="button"
                                data-open-delete-dialog
                                data-delete-action="{{ route('admin.public-pages.content.reset', [$pageKey, $sectionKey]) }}"
                                data-delete-title="Kembalikan {{ $sectionDefinition['label'] }} ke teks bawaan?"
                            >Reset ke bawaan</button>
                        @endif
                        <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endforeach

    <dialog class="internal-modal public-content-modal" id="custom-content-dialog" aria-labelledby="custom-content-title" data-custom-content-dialog @if ($errors->hasAny(['title', 'body', 'link_label', 'link_url', 'position', 'sort_order', 'is_published'])) data-open-on-load @endif>
        <div class="internal-modal-shell">
            <div class="internal-modal-heading">
                @php($oldPreviewSectionId = old('_preview_section_id'))
                @php($oldPreviewSectionId = is_string($oldPreviewSectionId) && ctype_digit($oldPreviewSectionId) && strlen($oldPreviewSectionId) <= 20 ? $oldPreviewSectionId : '')
                @php($oldPreviewUpdateAction = $oldPreviewSectionId !== '' ? route('admin.public-pages.sections.update', [$pageKey, $oldPreviewSectionId]) : '')
                <div><span class="internal-eyebrow">BLOK TAMBAHAN</span><h2 id="custom-content-title">{{ $oldPreviewUpdateAction ? 'Ubah blok' : 'Tambah blok' }}</h2></div>
                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
            </div>
            <form method="POST" action="{{ $oldPreviewUpdateAction ?: route('admin.public-pages.sections.store', $pageKey) }}" data-custom-content-form data-live-preview-form data-async-internal-action="1" data-preview-section-id="{{ $oldPreviewSectionId }}" data-preview-update-action="{{ $oldPreviewUpdateAction }}">
                @csrf
                <input type="hidden" name="_method" value="PUT" data-custom-method @disabled($oldPreviewUpdateAction === '')>
                <input type="hidden" name="_preview_section_id" value="{{ $oldPreviewSectionId }}" data-preview-section-id-input>
                <div class="public-content-editor-layout">
                    <div class="public-content-fields">
                        @php($oldTitle = old('title'))
                        @php($oldBody = old('body'))
                        @php($oldLinkLabel = old('link_label'))
                        @php($oldLinkUrl = old('link_url'))
                        @php($oldPosition = old('position'))
                        @php($oldSortOrder = old('sort_order'))
                        <div class="internal-field">
                            <label for="custom-title">Judul blok</label>
                            <input id="custom-title" name="title" value="{{ is_string($oldTitle) ? $oldTitle : '' }}" maxlength="180" required data-preview-input="title">
                            @error('title')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label for="custom-body">Isi informasi</label>
                            <textarea id="custom-body" name="body" rows="5" maxlength="10000" required data-preview-input="body">{{ is_string($oldBody) ? $oldBody : '' }}</textarea>
                            @error('body')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label for="custom-link-label">Label tautan (opsional)</label>
                            <input id="custom-link-label" name="link_label" value="{{ is_string($oldLinkLabel) ? $oldLinkLabel : '' }}" maxlength="80" data-preview-input="link_label">
                            @error('link_label')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label for="custom-link-url">URL tautan (opsional)</label>
                            <input id="custom-link-url" name="link_url" type="url" value="{{ is_string($oldLinkUrl) ? $oldLinkUrl : '' }}" maxlength="2048" placeholder="https://..." data-preview-input="link_url">
                            @error('link_url')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-form-grid">
                            <div class="internal-field">
                                <label for="custom-position">Posisi</label>
                                <select id="custom-position" name="position" required data-preview-input="position">
                                    <option value="before" @selected($oldPosition === 'before')>Sebelum konten utama</option>
                                    <option value="after" @selected($oldPosition !== 'before')>Sesudah konten utama</option>
                                </select>
                                @error('position')<small class="internal-field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="internal-field">
                                <label for="custom-order">Urutan</label>
                                <input id="custom-order" name="sort_order" type="number" min="0" max="65535" value="{{ is_string($oldSortOrder) || is_numeric($oldSortOrder) ? $oldSortOrder : '0' }}" required>
                                @error('sort_order')<small class="internal-field-error">{{ $message }}</small>@enderror
                            </div>
                        </div>
                        @php($oldPublished = old('is_published', '1'))
                        <label class="internal-checkbox"><input type="checkbox" name="is_published" value="1" @checked($oldPublished === '1' || $oldPublished === 1)> Terbitkan blok</label>
                    </div>
                    <aside class="public-content-preview">
                        <span class="public-content-preview-kicker">PRATINJAU FRONTEND · {{ $pageDefinition['label'] }}</span>
                        <iframe
                            class="public-content-live-frame"
                            title="Pratinjau langsung blok tambahan di halaman {{ $pageDefinition['label'] }}"
                            data-live-page-preview
                            data-preview-src="{{ route($pageDefinition['route']) }}"
                            loading="lazy"
                        ></iframe>
                        <p class="public-content-preview-status" role="status" aria-live="polite" data-preview-status>Memuat halaman untuk pratinjau…</p>
                    </aside>
                </div>
                <div class="internal-modal-actions">
                    <button class="internal-button" type="submit">Simpan blok</button>
                    <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                </div>
            </form>
        </div>
    </dialog>

    <dialog class="internal-modal internal-delete-dialog" id="public-content-delete-dialog" aria-labelledby="delete-content-title" data-delete-content-dialog>
        <div class="internal-modal-shell">
            <div class="internal-modal-heading">
                <div><span class="internal-eyebrow">KONFIRMASI</span><h2 id="delete-content-title" data-delete-title>Konfirmasi perubahan</h2></div>
                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
            </div>
            <p class="internal-modal-description">Tindakan ini tercatat pada riwayat aktivitas Admin.</p>
            <form method="POST" data-delete-content-form data-async-internal-action="1">
                @csrf
                @method('DELETE')
                <div class="internal-modal-actions">
                    <button class="internal-button internal-button-danger" type="submit">Ya, lanjutkan</button>
                    <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                </div>
            </form>
        </div>
    </dialog>
@endsection

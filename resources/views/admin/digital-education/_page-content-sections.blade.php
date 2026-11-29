@if ($managedPageDefinition && $managedPageSections->isNotEmpty())
    <section class="internal-panel">
        <div class="internal-panel-heading">
            <div>
                <span class="internal-eyebrow">TEKS &amp; PENGATURAN HALAMAN</span>
                <h2>Bagian {{ $managedPageDefinition['label'] }}</h2>
            </div>
        </div>
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Bagian halaman</th><th>Field</th><th>Status</th><th>Tindakan</th></tr></thead>
                <tbody>
                    @foreach ($managedPageSections as $managedSection)
                        <tr>
                            <td><strong>{{ $managedSection['definition']['label'] }}</strong></td>
                            <td>{{ count($managedSection['definition']['fields']) }} pengaturan</td>
                            <td><span class="internal-status-pill {{ $managedSection['record']?->is_published ? 'is-active' : 'is-inactive' }}">{{ $managedSection['record']?->is_published ? 'Tersimpan' : 'Nilai bawaan' }}</span></td>
                            <td>
                                <button class="internal-table-link" type="button" data-open-dialog="page-content-{{ $managedSection['key'] }}">Kelola</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @foreach ($managedPageSections as $managedSection)
        @php($sectionKey = $managedSection['key'])
        @php($sectionDefinition = $managedSection['definition'])
        @php($sectionValues = $managedSection['values'])
        @php($sectionErrorKeys = array_map(fn ($fieldKey) => 'content.'.$sectionKey.'.'.$fieldKey, array_keys($sectionDefinition['fields'])))
        <dialog class="internal-modal public-content-modal" id="page-content-{{ $sectionKey }}" aria-labelledby="page-content-title-{{ $sectionKey }}" data-page-content-dialog @if ($errors->hasAny($sectionErrorKeys)) data-open-on-load @endif>
            <div class="internal-modal-shell">
                <div class="internal-modal-heading">
                    <div><span class="internal-eyebrow">KELOLA BAGIAN HALAMAN</span><h2 id="page-content-title-{{ $sectionKey }}">{{ $sectionDefinition['label'] }}</h2></div>
                    <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
                </div>
                <form method="POST" action="{{ route('admin.public-pages.content.save', [$managedPageKey, $sectionKey]) }}" data-live-preview-form data-preview-section="{{ $sectionKey }}">
                    @csrf
                    <div class="public-content-editor-layout">
                        <div class="public-content-fields education-management-fields">
                            @foreach ($sectionDefinition['fields'] as $fieldKey => $fieldDefinition)
                                @php($oldFieldValue = old('content.'.$sectionKey.'.'.$fieldKey))
                                @php($fieldValue = is_string($oldFieldValue) || is_numeric($oldFieldValue) ? (string) $oldFieldValue : $sectionValues[$fieldKey])
                                <div class="internal-field">
                                    <label for="page-content-{{ $sectionKey }}-{{ $fieldKey }}">{{ $fieldDefinition['label'] }}</label>
                                    @if (($fieldDefinition['type'] ?? 'string') === 'integer')
                                        <input
                                            id="page-content-{{ $sectionKey }}-{{ $fieldKey }}"
                                            type="number"
                                            name="content[{{ $sectionKey }}][{{ $fieldKey }}]"
                                            value="{{ $fieldValue }}"
                                            min="{{ $fieldDefinition['min'] ?? 0 }}"
                                            max="{{ $fieldDefinition['max'] ?? 65535 }}"
                                            required
                                            data-preview-input="{{ $fieldKey }}"
                                            data-preview-baseline="{{ $sectionValues[$fieldKey] }}"
                                            @if (isset($fieldDefinition['preview_attribute'])) data-preview-attribute="{{ $fieldDefinition['preview_attribute'] }}" @endif
                                        >
                                    @elseif (strlen($fieldValue) > 105)
                                        <textarea
                                            id="page-content-{{ $sectionKey }}-{{ $fieldKey }}"
                                            name="content[{{ $sectionKey }}][{{ $fieldKey }}]"
                                            rows="3"
                                            maxlength="1000"
                                            required
                                            data-preview-input="{{ $fieldKey }}"
                                            data-preview-baseline="{{ $sectionValues[$fieldKey] }}"
                                        >{{ $fieldValue }}</textarea>
                                    @else
                                        <input
                                            id="page-content-{{ $sectionKey }}-{{ $fieldKey }}"
                                            name="content[{{ $sectionKey }}][{{ $fieldKey }}]"
                                            value="{{ $fieldValue }}"
                                            maxlength="1000"
                                            required
                                            data-preview-input="{{ $fieldKey }}"
                                            data-preview-baseline="{{ $sectionValues[$fieldKey] }}"
                                        >
                                    @endif
                                    @error('content.'.$sectionKey.'.'.$fieldKey)<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                            @endforeach
                        </div>
                        <aside class="public-content-preview education-content-preview">
                            <span class="public-content-preview-kicker">PRATINJAU FRONTEND · {{ $managedPageDefinition['label'] }}</span>
                            <iframe class="public-content-live-frame education-live-frame" title="Pratinjau {{ $sectionDefinition['label'] }}" data-live-page-preview data-preview-src="{{ route($managedPageDefinition['route']) }}" loading="lazy"></iframe>
                            <p class="public-content-preview-status" role="status" aria-live="polite" data-preview-status>Memuat bagian halaman…</p>
                        </aside>
                    </div>
                    <div class="internal-modal-actions">
                        <button class="internal-button" type="submit">Simpan perubahan</button>
                        @if ($managedSection['record'])
                            <button class="internal-button internal-button-danger" type="button" data-open-delete-dialog data-delete-action="{{ route('admin.public-pages.content.reset', [$managedPageKey, $sectionKey]) }}" data-delete-title="Kembalikan {{ $sectionDefinition['label'] }} ke teks bawaan?">Reset ke bawaan</button>
                        @endif
                        <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endforeach
@endif

@php($isModalForm = $isModalForm ?? false)
@php($formIdPrefix = $fieldIdPrefix ?? 'field')
@php($modalContext = $record->exists ? 'edit' : 'create')
@php($oldInputMatchesForm = ! $isModalForm || (old('master_data_form_context') === $modalContext && (! $record->exists || (string) old('master_data_form_record_id') === (string) $record->getKey())))

<form method="POST" action="{{ $record->exists ? route($routePrefix.'.update', [$resource, $record->id]) : route($routePrefix.'.store', $resource) }}" @if ($isModalForm) data-async-internal-action="1" @endif>
    @csrf
    @if ($record->exists)
        @method('PUT')
    @endif
    @if ($isModalForm)
        <input type="hidden" name="master_data_form_context" value="{{ $modalContext }}">
        @if ($record->exists)
            <input type="hidden" name="master_data_form_record_id" value="{{ $record->getKey() }}">
        @endif
    @endif
    <div class="internal-form-grid">
        @foreach ($definition['fields'] as $field => $metadata)
            @php($fieldId = $formIdPrefix.'-'.$field)
            @php($value = $metadata['type'] === 'password' ? '' : ($oldInputMatchesForm ? old($field, $record->{$field}) : $record->{$field}))
            @if ($metadata['type'] === 'hidden')
                <input id="{{ $fieldId }}" name="{{ $field }}" type="hidden" value="{{ $value }}">
                @continue
            @endif
            <div class="internal-field">
                <label for="{{ $fieldId }}">{{ $metadata['label'] }}</label>
                @if ($metadata['type'] === 'textarea')
                    <textarea id="{{ $fieldId }}" name="{{ $field }}" rows="4" maxlength="2000">{{ $value }}</textarea>
                    @if ($resource === 'locations' && $field === 'address')
                        <button class="internal-button internal-button-secondary location-map-trigger" type="button" data-open-location-map>
                            <span aria-hidden="true">⌖</span> Pilih alamat dari peta
                        </button>
                        <small data-location-summary aria-live="polite">
                            @if ($record->latitude !== null && $record->longitude !== null)
                                Titik tersimpan: {{ $record->latitude }}, {{ $record->longitude }}
                            @else
                                Pilih titik untuk mengisi koordinat dan mencari alamat.
                            @endif
                        </small>
                    @endif
                @elseif ($metadata['type'] === 'select')
                    <select id="{{ $fieldId }}" name="{{ $field }}" @required(in_array('required', $metadata['rules'], true))>
                        @if (! in_array('required', $metadata['rules'], true))
                            <option value="">Tidak ditentukan</option>
                        @endif
                        @foreach ($metadata['options'] ?? [] as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                @else
                    <input id="{{ $fieldId }}" name="{{ $field }}" type="{{ $metadata['type'] }}" value="{{ $value }}" @if ($metadata['type'] === 'password') autocomplete="new-password" @endif @if ($metadata['type'] === 'number') step="any" min="0" @endif @required(in_array('required', $metadata['rules'], true))>
                @endif
                @if ($metadata['help'] ?? false)
                    <small class="internal-field-help">{{ $metadata['help'] }}</small>
                @endif
                @if ($resource === 'vendors' && $field === 'xendit_account_number')
                    @php($legacyAccountNumber = $record->xenditAccountNumberData())
                    @if ($legacyAccountNumber['status'] === 'unreadable')
                        <small class="internal-field-error">Nomor rekening legacy tersimpan tidak dapat dibaca. Isi nomor baru untuk memperbaikinya. Kolom kosong tidak menghapus atau mengganti data lama.</small>
                    @elseif ($legacyAccountNumber['value'] !== null)
                        <small class="internal-field-help">Rekening tersimpan berakhiran •••• {{ substr($legacyAccountNumber['value'], -4) }}. Kosongkan untuk mempertahankan data ini.</small>
                    @else
                        <small class="internal-field-help">Belum ada nomor rekening legacy yang tersimpan.</small>
                    @endif
                @endif
                @if (config('user-guide.master_fields.'.$resource.'.'.$field))
                    <small class="internal-field-help">{{ config('user-guide.master_fields.'.$resource.'.'.$field) }}</small>
                @endif
                @if ($oldInputMatchesForm)
                    @error($field)<small class="internal-field-error">{{ $message }}</small>@enderror
                @endif
            </div>
        @endforeach
    </div>
    @if ($resource === 'locations')
        <dialog
            class="location-map-dialog"
            data-location-dialog
            data-search-url="{{ route($routePrefix.'.geocode.search') }}"
            data-reverse-url="{{ route($routePrefix.'.geocode.reverse') }}"
            aria-labelledby="location-map-title"
        >
            <section class="location-map-panel">
                <header class="location-map-header">
                    <div>
                        <span class="internal-eyebrow">PILIH TITIK LOKASI</span>
                        <h2 id="location-map-title">Tentukan lokasi di peta</h2>
                    </div>
                    <button class="location-map-close" type="button" data-close-location-map aria-label="Tutup peta">×</button>
                </header>
                <p class="location-map-note">Cari nama tempat atau alamat, tempel link Google Maps, atau masukkan koordinat latitude lalu longitude (contoh: -6.200000, 106.816666). Link bagikan Google Maps juga dapat digunakan. Anda dapat memilih atau menggeser pin di peta. Data alamat melalui OpenStreetMap.</p>
                <div class="location-map-autocomplete">
                    <div class="location-map-search" role="search">
                        <label class="sr-only" for="location-map-query">Cari tempat, alamat, link, atau koordinat</label>
                        <span class="location-map-search-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M20 10.2c0 5.2-8 11.3-8 11.3S4 15.4 4 10.2a8 8 0 1 1 16 0Z" stroke="currentColor" stroke-width="1.8"/>
                                <circle cx="12" cy="10" r="2.5" stroke="currentColor" stroke-width="1.8"/>
                            </svg>
                        </span>
                        <input id="location-map-query" name="q" type="search" minlength="1" maxlength="2048" placeholder="Nama tempat, alamat, koordinat, atau link Google Maps..." autocomplete="off" data-location-autocomplete aria-autocomplete="list" aria-expanded="false" aria-controls="location-map-results">
                        <button class="internal-button internal-button-secondary" type="button" data-search-location>Cari</button>
                    </div>
                    <div id="location-map-results" class="location-map-results" data-location-results role="listbox" aria-label="Saran lokasi"></div>
                    <p class="location-map-search-status" data-location-search-status role="status" aria-live="polite" aria-busy="false"></p>
                </div>
                <div class="location-map-canvas" data-location-map role="application" aria-label="Peta untuk memilih titik lokasi"></div>
                <p class="location-map-feedback" data-location-feedback role="status" aria-live="polite">Klik peta untuk memilih titik.</p>
                <footer class="location-map-actions">
                    <button class="internal-button internal-button-secondary" type="button" data-close-location-map>Batal</button>
                    <button class="internal-button" type="button" data-confirm-location disabled>Gunakan titik ini</button>
                </footer>
            </section>
        </dialog>
    @endif
    <div class="internal-form-actions">
        <button class="internal-button" type="submit">{{ $record->exists ? 'Simpan perubahan' : 'Simpan data' }}</button>
        @if ($isModalForm)
            <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
        @endif
    </div>
</form>

@php($isModalForm = $isModalForm ?? false)
@php($formIdPrefix = $fieldIdPrefix ?? 'field')
@php($modalContext = $record->exists ? 'edit' : 'create')
@php($oldInputMatchesForm = ! $isModalForm || (old('master_data_form_context') === $modalContext && (! $record->exists || (string) old('master_data_form_record_id') === (string) $record->getKey())))

<form method="POST" action="{{ $record->exists ? route($routePrefix.'.update', [$resource, $record->id]) : route($routePrefix.'.store', $resource) }}" data-master-data-form @if ($isModalForm) data-async-internal-action="1" @endif>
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
            @php($isVendorRate = $resource === 'vendor-rates' && $field === 'rate')
            @php($hasVendorRateOldInput = $isVendorRate && $oldInputMatchesForm && session()->hasOldInput($field))
            @if ($isVendorRate && ! $hasVendorRateOldInput && (string) $value !== '')
                @php($normalizedRate = preg_replace('/\.00$/', '', (string) $value))
                @if (preg_match('/^\d+$/', $normalizedRate) === 1)
                    @php($value = number_format((int) $normalizedRate, 0, ',', '.'))
                @endif
            @endif
            @if ($metadata['type'] === 'hidden')
                <input id="{{ $fieldId }}" name="{{ $field }}" type="hidden" value="{{ $value }}">
                @continue
            @endif
            <div class="internal-field"
                @if ($resource === 'locations' && $field === 'warehouse_id')
                    data-location-warehouse-field
                    @if (old('location_type', $record->location_type) !== 'asal') hidden @endif
                @endif
            >
                <label for="{{ $fieldId }}">{{ $metadata['label'] }}</label>
                @if ($metadata['type'] === 'textarea')
                    <textarea id="{{ $fieldId }}" name="{{ $field }}" rows="4" maxlength="2000" @required(in_array('required', $metadata['rules'], true))>{{ $value }}</textarea>
                @elseif ($metadata['type'] === 'select')
                    @php($fieldIsRequired = in_array('required', $metadata['rules'], true))
                    <select
                        id="{{ $fieldId }}"
                        name="{{ $field }}"
                        @required($fieldIsRequired)
                        @if ($resource === 'locations' && $field === 'company_id') data-location-company-select @endif
                        @if ($resource === 'locations' && $field === 'location_type') data-location-role-select @endif
                        @if ($resource === 'locations' && $field === 'warehouse_id') data-location-warehouse-select @endif
                    >
                        @if ($fieldIsRequired)
                            <option value="" disabled @selected(blank($value))>Pilih {{ mb_strtolower($metadata['label']) }}</option>
                        @else
                            <option value="">Tidak ditentukan</option>
                        @endif
                        @foreach ($metadata['options'] ?? [] as $optionValue => $optionLabel)
                            <option
                                value="{{ $optionValue }}"
                                @if ($resource === 'locations' && $field === 'warehouse_id')
                                    data-company-id="{{ $metadata['option_company_ids'][$optionValue] ?? '' }}"
                                @endif
                                @selected((string) $value === (string) $optionValue)
                            >{{ $optionLabel }}</option>
                        @endforeach
                        @if ($resource === 'locations' && $field === 'location_type' && $record->location_type === 'keduanya')
                            <option value="keduanya" selected>Asal dan Tujuan (data lama)</option>
                        @endif
                    </select>
                @else
                    <input id="{{ $fieldId }}" name="{{ $field }}" type="{{ $metadata['type'] }}" value="{{ $value }}" @if ($metadata['type'] === 'password') autocomplete="new-password" @endif @if ($metadata['type'] === 'number') step="any" min="0" @endif @if ($isVendorRate) inputmode="numeric" placeholder="150.000" data-rupiah-integer autocomplete="off" @endif @required(in_array('required', $metadata['rules'], true))>
                @endif
                @if ($metadata['help'] ?? false)
                    <small class="internal-field-help">{{ $metadata['help'] }}</small>
                @endif
                @if ($resource === 'locations' && $field === 'warehouse_id')
                    <small class="internal-field-help" data-location-warehouse-empty hidden>Belum ada gudang aktif milik perusahaan ini. Lokasi tetap dapat digunakan untuk pemuatan langsung.</small>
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
    <div class="internal-form-actions">
        <button class="internal-button" type="submit">{{ $record->exists ? 'Simpan perubahan' : 'Simpan data' }}</button>
        @if ($isModalForm)
            <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
        @endif
    </div>
</form>

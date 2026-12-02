@extends('layouts.workspace')

@section('title', 'Buat Pengajuan Data Referensi')
@section('breadcrumb', 'PENGAJUAN DATA REFERENSI / BARU')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">USULAN UNTUK DITINJAU ADMINISTRATOR</span>
            <h1>Buat Pengajuan Data Referensi</h1>
            <p>Pengajuan tidak langsung mengubah Master Data. Administrator akan memeriksa dan memproses pengajuan yang disetujui. Untuk perubahan, isi hanya kolom yang ingin diperbarui; kolom kosong tidak akan mengubah data.</p>
        </div>
        @if (auth()->user()->hasPermission('master-data.proposals.view'))
            <a class="internal-button internal-button-secondary" href="{{ route('operasional.master-data-proposals.index') }}">Riwayat pengajuan</a>
        @endif
    </div>

    <section class="internal-panel internal-form-panel">
        <form method="POST" action="{{ route('operasional.master-data-proposals.store') }}" data-master-data-proposal-form>
            @csrf
            <div class="internal-form-grid">
                <div class="internal-field">
                    <label for="proposal-type">Jenis pengajuan</label>
                    <select id="proposal-type" name="type" required data-proposal-type>
                        <option value="add" @selected(old('type', 'add') === 'add')>Penambahan</option>
                        <option value="update" @selected(old('type') === 'update')>Perubahan</option>
                    </select>
                </div>
                <div class="internal-field">
                    <label for="proposal-category">Kategori data</label>
                    <select id="proposal-category" name="category" required data-proposal-category>
                        @foreach ($definitions as $category => $definition)
                            <option value="{{ $category }}" @selected(old('category', 'vendors') === $category)>{{ $definition['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                @foreach ($definitions as $category => $definition)
                    @php($targetLabelField = match ($category) { 'vendors', 'waste-types' => 'name', 'vehicles' => 'plate_number', default => null })
                    <fieldset class="internal-field internal-proposal-target" data-proposal-target="{{ $category }}" hidden>
                        <label for="proposal-target-{{ $category }}">Data yang diubah</label>
                        <select id="proposal-target-{{ $category }}" name="target_id" disabled data-proposal-target-select>
                            <option value="">Pilih data</option>
                            @foreach ($targets[$category] as $target)
                                @php($targetLabel = match ($category) {
                                    'vendor-rates' => '#'.$target->id.' · '.$target->vendor?->name.' / '.$target->wasteType?->name,
                                    'locations' => $target->company?->name.' · '.($target->warehouse?->name ?: ($target->location_type === 'asal' ? 'Pemuatan langsung' : 'Tujuan')).' · '.$target->address,
                                    default => $target->{$targetLabelField},
                                })
                                <option value="{{ $target->id }}" @selected((string) old('target_id') === (string) $target->id)>{{ $targetLabel }}</option>
                            @endforeach
                        </select>
                    </fieldset>
                    <fieldset class="internal-proposal-fields internal-form-grid" data-proposal-fields="{{ $category }}" data-required-fields="{{ implode(',', app(\App\Services\MasterDataProposalService::class)->requiredFields($category)) }}" hidden>
                        <legend class="internal-eyebrow">{{ $definition['label'] }}</legend>
                        @foreach ($definition['fields'] as $field => $metadata)
                            <div class="internal-field">
                                <label for="proposal-{{ $category }}-{{ $field }}">{{ $metadata['label'] }}</label>
                                @if ($metadata['type'] === 'textarea')
                                    <textarea id="proposal-{{ $category }}-{{ $field }}" name="proposed_data[{{ $field }}]" rows="3" maxlength="2000" disabled>{{ old('proposed_data.'.$field) }}</textarea>
                                @elseif (in_array($field, ['company_id', 'vendor_id', 'waste_type_id'], true))
                                    @php($fieldTargets = match ($field) { 'company_id' => $targets['companies'], 'vendor_id' => $targets['vendors'], default => $targets['waste-types'] })
                                    <select id="proposal-{{ $category }}-{{ $field }}" name="proposed_data[{{ $field }}]" disabled>
                                        <option value="">Pilih {{ mb_strtolower($metadata['label']) }}</option>
                                        @foreach ($fieldTargets as $fieldTarget)
                                            <option value="{{ $fieldTarget->id }}" @selected((string) old('proposed_data.'.$field) === (string) $fieldTarget->id)>{{ $fieldTarget->name }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($metadata['type'] === 'select')
                                    <select id="proposal-{{ $category }}-{{ $field }}" name="proposed_data[{{ $field }}]" disabled>
                                        <option value="">Pilih {{ mb_strtolower($metadata['label']) }}</option>
                                        @foreach ($metadata['options'] as $value => $label)
                                            <option value="{{ $value }}" @selected((string) old('proposed_data.'.$field) === (string) $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input id="proposal-{{ $category }}-{{ $field }}" name="proposed_data[{{ $field }}]" type="{{ $metadata['type'] }}" value="{{ old('proposed_data.'.$field) }}" disabled>
                                @endif
                            </div>
                        @endforeach
                    </fieldset>
                @endforeach

                <div class="internal-field internal-proposal-reason">
                    <label for="proposal-reason">Alasan pengajuan</label>
                    <textarea id="proposal-reason" name="reason" rows="4" minlength="10" maxlength="2000" required>{{ old('reason') }}</textarea>
                </div>
            </div>
            @error('proposed_data')<small class="internal-field-error">{{ $message }}</small>@enderror
            @error('target_id')<small class="internal-field-error">{{ $message }}</small>@enderror
            <div class="internal-form-actions">
                <button class="internal-button" type="submit">Kirim pengajuan</button>
            </div>
        </form>
    </section>
@endsection

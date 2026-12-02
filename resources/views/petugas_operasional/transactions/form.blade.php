@extends('layouts.workspace')

@section('title', $transaction->exists ? 'Edit Jadwal Pengangkutan' : 'Buat Jadwal Pengangkutan')
@section('breadcrumb', 'PENGANGKUTAN / '.($transaction->exists ? 'EDIT' : 'JADWAL BARU'))

@section('content')
    <div class="internal-page-heading">    <div><span class="internal-eyebrow">PETUGAS OPERASIONAL</span><h1>{{ $transaction->exists ? 'Edit jadwal' : 'Buat jadwal pengangkutan' }}</h1><p>Masukkan nomor IML dari daftar izin masuk DCO, pilih master data aktif, dan lengkapi jadwal pengangkutan.</p></div>
        @if ($transaction->exists)<a class="internal-button internal-button-secondary" href="{{ route('transactions.show', $transaction) }}">Kembali</a>@else<a class="internal-button internal-button-secondary" href="{{ route('transactions.index') }}">Kembali</a>@endif
    </div>
    <section class="internal-panel internal-form-panel">
        @if ($transaction->exists)
            <div class="internal-reconciliation-note"><strong>{{ $transaction->transaction_number }}</strong><span>Data transaksi setelah persetujuan final tidak dapat diubah dari halaman ini.</span></div>
        @endif
        <form method="POST" action="{{ $transaction->exists ? route('transactions.update', $transaction) : route('transactions.store') }}" data-transaction-form>
            @csrf
            @if ($transaction->exists) @method('PUT') @endif
            <div class="internal-form-grid transaction-schedule-grid">
                <div class="internal-field">
                    <label for="iml-number">Nomor IML dari daftar DCO</label>
                    <input
                        id="iml-number"
                        name="iml_number"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]{8}"
                        minlength="8"
                        maxlength="8"
                        autocomplete="off"
                        spellcheck="false"
                        value="{{ old('iml_number', $transaction->iml_number) }}"
                        data-original-iml="{{ $transaction->iml_number }}"
                        data-availability-url="{{ route('transactions.iml-availability', [], false) }}"
                        aria-describedby="iml-number-help iml-number-status"
                        required
                    >
                    <small id="iml-number-help" class="internal-field-help">Nomor harus tepat 8 digit angka sesuai daftar izin masuk DCO. Sistem tidak terhubung langsung ke DCO.</small>
                    @if ($nextImlNumber)
                        <small class="internal-field-help">Saran nomor berikutnya yang belum digunakan: <strong data-iml-suggestion>{{ $nextImlNumber }}</strong> · <button class="internal-table-link" type="button" data-use-iml-suggestion data-suggestion-url="{{ route('transactions.iml-suggestion', [], false) }}">Gunakan saran</button></small>
                    @else
                        <small class="internal-field-help">Tidak ada nomor berikutnya yang tersedia dalam rentang 8 digit.</small>
                    @endif
                    <small id="iml-number-status" class="internal-field-help" data-iml-status role="status" aria-live="polite"></small>
                    @error('iml_number')
                        @if (!(blank(old('iml_number', $transaction->iml_number)) && $message === 'Nomor IML sudah digunakan.'))
                            <small class="internal-field-error" data-iml-server-error>{{ $message }}</small>
                        @endif
                    @enderror
                </div>
                <div class="internal-field"><label for="scheduled-at">Jadwal pengangkutan (WIB)</label><input id="scheduled-at" name="scheduled_at" type="datetime-local" min="{{ today('Asia/Jakarta')->format('Y-m-d') }}T00:00" value="{{ old('scheduled_at', $transaction->scheduled_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required><small class="internal-field-help">Pilih tanggal hari ini atau setelahnya. Waktu menggunakan zona Asia/Jakarta.</small>@error('scheduled_at')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                <div class="internal-field">
                    <label for="vendor-id-search">Vendor pengangkutan</label>
                    <div class="transaction-searchable-select">
                        <input id="vendor-id-search" type="search" placeholder="Ketik untuk mencari vendor..." autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="vendor-id-options" data-searchable-select-input="vendor" required>
                        <div id="vendor-id-options" class="transaction-location-options" data-searchable-select-options="vendor" role="listbox" aria-label="Hasil pencarian vendor"></div>
                    </div>
                    <select id="vendor-id" class="transaction-searchable-value" name="vendor_id" data-searchable-select-value="vendor" tabindex="-1" aria-hidden="true">
                        <option value="">Pilih vendor aktif</option>
                        @foreach ($vendorOptions as $vendor)
                            <option value="{{ $vendor->id }}" data-active="{{ $vendor->is_active ? '1' : '0' }}" data-search-text="{{ $vendor->name }}" @selected((string) old('vendor_id', $transaction->vendor_id) === (string) $vendor->id)>{{ $vendor->name }}{{ $vendor->is_active ? '' : ' · diarsipkan' }}</option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Vendor adalah pihak ketiga penyedia jasa pengangkutan.</small>
                    @error('vendor_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="vehicle-id-search">Kendaraan</label>
                    <div class="transaction-searchable-select">
                        <input id="vehicle-id-search" type="search" placeholder="Cari jenis kendaraan atau NOPOL..." autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="vehicle-id-options" data-searchable-select-input="vehicle" required>
                        <div id="vehicle-id-options" class="transaction-location-options" data-searchable-select-options="vehicle" role="listbox" aria-label="Hasil pencarian kendaraan"></div>
                    </div>
                    <select id="vehicle-id" class="transaction-searchable-value" name="vehicle_id" data-searchable-select-value="vehicle" data-vendor-scoped tabindex="-1" aria-hidden="true">
                        <option value="">Pilih kendaraan milik vendor</option>
                        @foreach ($vehicles as $vehicle)
                            <option value="{{ $vehicle->id }}" data-vendor="{{ $vehicle->vendor_id }}" data-search-text="{{ trim(($vehicle->vehicle_type ?: 'Kendaraan').' '.$vehicle->plate_number) }}" @selected((string) old('vehicle_id', $transaction->vehicle_id) === (string) $vehicle->id)>{{ $vehicle->vehicle_type ?: 'Kendaraan' }} · {{ $vehicle->plate_number }}{{ $vehicle->vendor ? ' · '.$vehicle->vendor->name : '' }}{{ $vehicle->is_active ? '' : ' · diarsipkan' }}</option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Pilih kendaraan dari vendor yang sama; pencarian mencakup jenis dan nomor polisi.</small>
                    @error('vehicle_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="driver-id-search">Sopir</label>
                    <div class="transaction-searchable-select">
                        <input id="driver-id-search" type="search" placeholder="Ketik nama sopir..." autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="driver-id-options" data-searchable-select-input="driver" required>
                        <div id="driver-id-options" class="transaction-location-options" data-searchable-select-options="driver" role="listbox" aria-label="Hasil pencarian sopir"></div>
                    </div>
                    <select id="driver-id" class="transaction-searchable-value" name="driver_id" data-searchable-select-value="driver" data-vendor-scoped tabindex="-1" aria-hidden="true">
                        <option value="">Pilih sopir dari vendor</option>
                        @foreach ($drivers as $driver)
                            <option value="{{ $driver->id }}" data-vendor="{{ $driver->vendor_id }}" data-search-text="{{ $driver->name }}" @selected((string) old('driver_id', $transaction->driver_id) === (string) $driver->id)>{{ $driver->name }} · {{ $driver->phone }}{{ $driver->is_active ? '' : ' · diarsipkan' }}</option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Sopir harus berasal dari vendor kendaraan; pilihan dapat berbeda dari jadwal sebelumnya.</small>
                    @error('driver_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="waste-type-id-search">Barang</label>
                    <div class="transaction-searchable-select">
                        <input id="waste-type-id-search" type="search" placeholder="Cari nama atau jenis barang/limbah..." autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="waste-type-id-options" data-searchable-select-input="waste-type" required>
                        <div id="waste-type-id-options" class="transaction-location-options" data-searchable-select-options="waste-type" role="listbox" aria-label="Hasil pencarian barang"></div>
                    </div>
                    <select id="waste-type-id" class="transaction-searchable-value" name="waste_type_id" data-searchable-select-value="waste-type" tabindex="-1" aria-hidden="true">
                        <option value="">Pilih nama barang</option>
                        @foreach ($wasteTypes as $wasteType)
                            <option value="{{ $wasteType->id }}" data-search-text="{{ $wasteType->name }} {{ $wasteType->category }}" @selected((string) old('waste_type_id', $transaction->waste_type_id) === (string) $wasteType->id)>{{ $wasteType->name }} · {{ $wasteType->category }}{{ $wasteType->is_active ? '' : ' · diarsipkan' }}</option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Pilih barang/material dari Master Data; pencarian mencakup nama dan jenisnya.</small>
                    @error('waste_type_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="origin-location-search">Lokasi asal</label>
                    <div class="transaction-location-autocomplete">
                        <input id="origin-location-search" type="search" placeholder="Cari lokasi terdaftar..." autocomplete="off" data-location-filter="origin" aria-controls="origin-location-options">
                        <div id="origin-location-options" class="transaction-location-options" data-location-options="origin" role="listbox" aria-label="Saran lokasi asal"></div>
                    </div>
                    <select id="origin-location-id" name="origin_location_id" data-location-select="origin" required>
                        <option value="">{{ $originLocations->isEmpty() ? 'Lokasi asal belum tersedia' : 'Pilih lokasi asal' }}</option>
                        @foreach ($originLocations as $location)
                            <option value="{{ $location->id }}" data-location-company="{{ $location->company?->name }}" data-location-label="{{ $location->transportLabel() }}" data-location-warehouse="{{ $location->warehouse?->name }}" data-location-type="{{ $location->location_type }}" @selected((string) old('origin_location_id', $transaction->origin_location_id) === (string) $location->id)>{{ $location->transportLabel() }}{{ $location->is_active ? '' : ' · riwayat' }}</option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Perusahaan asal ditentukan otomatis dari pemilik lokasi. Gudang mengikuti relasi pada Master Lokasi.</small>
                    <small class="internal-field-help" data-origin-warehouse-info role="status" aria-live="polite"></small>
                    @error('origin_location_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="destination-location-search">Lokasi tujuan</label>
                    <div class="transaction-location-autocomplete">
                        <input id="destination-location-search" type="search" placeholder="Cari lokasi terdaftar..." autocomplete="off" data-location-filter="destination" aria-controls="destination-location-options">
                        <div id="destination-location-options" class="transaction-location-options" data-location-options="destination" role="listbox" aria-label="Saran lokasi tujuan"></div>
                    </div>
                    <select id="destination-location-id" name="destination_location_id" data-location-select="destination" required>
                        <option value="">{{ $destinationLocations->isEmpty() ? 'Lokasi tujuan belum tersedia' : 'Pilih lokasi tujuan' }}</option>
                        @foreach ($destinationLocations as $location)
                            <option value="{{ $location->id }}" data-location-company="{{ $location->company?->name }}" data-location-label="{{ $location->transportLabel() }}" data-location-type="{{ $location->location_type }}" @selected((string) old('destination_location_id', $transaction->destination_location_id) === (string) $location->id)>{{ $location->transportLabel() }}{{ $location->is_active ? '' : ' · riwayat' }}</option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Perusahaan tujuan ditentukan otomatis dari pemilik lokasi.</small>
                    @error('destination_location_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field transaction-schedule-field-full"><label for="transaction-notes">Catatan</label><textarea id="transaction-notes" name="notes" rows="4" maxlength="4000">{{ old('notes', $transaction->notes) }}</textarea><small class="internal-field-help">Keterangan tambahan untuk transaksi, maksimal 4.000 karakter.</small>@error('notes')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @if ($transaction->exists)
                    <div class="internal-field transaction-schedule-field-full"><label for="schedule-change-reason">Alasan perubahan jadwal</label><textarea id="schedule-change-reason" name="schedule_change_reason" rows="3" maxlength="2000">{{ old('schedule_change_reason') }}</textarea><small class="internal-field-help">Wajib diisi minimal 5 karakter bila tanggal atau jam rencana berubah. Perubahan disimpan bersama pengguna, waktu, jadwal lama, dan jadwal baru.</small>@error('schedule_change_reason')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @endif
            </div>
            <div class="internal-form-actions"><button class="internal-button" type="submit">{{ $transaction->exists ? 'Simpan perubahan' : 'Buat jadwal pengangkutan' }}</button></div>
        </form>
    </section>
@endsection

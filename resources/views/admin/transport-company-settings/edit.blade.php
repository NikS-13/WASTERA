@extends('layouts.admin')

@section('title', 'Perusahaan Asal Utama')
@section('breadcrumb', 'PENGATURAN / PERUSAHAAN ASAL')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">PENGATURAN OPERASIONAL</span>
            <h1>Perusahaan asal utama</h1>
            <p>Perusahaan ini menjadi pemilik titik lokasi asal dan Gudang yang tersedia pada jadwal pengangkutan.</p>
        </div>
        <a class="internal-button internal-button-secondary" href="{{ route('admin.dashboard') }}">Kembali</a>
    </div>

    <section class="internal-panel internal-form-panel">
        <div class="invoice-step-guide">
            <strong>Pengaturan berbasis record Perusahaan</strong>
            <p>Pilih perusahaan aktif dari Master Data. Sistem menyimpan ID record Perusahaan, bukan mencocokkan nama atau mengasumsikan ID yang sama antar lingkungan.</p>
            @if ($settings->originCompany && ! $settings->originCompany->is_active)
                <p class="internal-field-error" role="alert">Perusahaan asal yang tersimpan saat ini sudah tidak aktif. Pilih perusahaan aktif untuk mengaktifkan kembali pilihan lokasi.</p>
            @elseif (! $settings->originCompany)
                <p class="internal-field-error" role="alert">Perusahaan asal utama belum dikonfigurasi. Jadwal baru belum dapat dibuat sampai pengaturan ini disimpan.</p>
            @endif
        </div>
        <form method="POST" action="{{ route('admin.transport-company-settings.update') }}">
            @csrf
            @method('PUT')
            <div class="internal-form-grid">
                <div class="internal-field internal-field-full">
                    <label for="origin-company-id">Perusahaan asal utama</label>
                    <select id="origin-company-id" name="origin_company_id" required>
                        <option value="">Pilih perusahaan aktif</option>
                        @if ($settings->originCompany && ! $settings->originCompany->is_active)
                            <option value="{{ $settings->originCompany->id }}" selected disabled>{{ $settings->originCompany->name }} · tidak aktif</option>
                        @endif
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}" @selected((string) old('origin_company_id', $settings->origin_company_id) === (string) $company->id)>{{ $company->name }}</option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Lokasi asal dan Gudang harus terhubung ke perusahaan ini. Perusahaan tujuan dipilih terpisah pada formulir jadwal.</small>
                    @error('origin_company_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="internal-form-actions">
                <button class="internal-button" type="submit">Simpan pengaturan</button>
            </div>
        </form>
    </section>
@endsection

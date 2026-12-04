@extends('layouts.workspace')

@section('title', $isTareStage ? 'Catat Tara' : 'Catat Bruto')
@section('breadcrumb', 'TIMBANG / '.($isTareStage ? 'TARA' : 'BRUTO'))

@section('content')
    <div class="internal-page-heading"><div><span class="internal-eyebrow">PETUGAS TIMBANG</span><h1>{{ $isTareStage ? 'Penimbangan pertama · Tara' : 'Penimbangan kedua · Bruto' }}</h1><p>{{ $transaction->transaction_number }} · {{ $transaction->vendor->name }} · {{ $transaction->vehicle->plate_number }}</p></div><a class="internal-button internal-button-secondary" href="{{ route('weighing.index') }}">Kembali ke antrean timbang</a></div>
    <section class="internal-panel internal-form-panel">
        @if ($isTareStage)
            <div class="internal-alert is-warning"><strong>Status: Menunggu Tara</strong><p>Pindai QR telah divalidasi. Isi Tara, simpan, lalu status akan menjadi Menunggu Verifikasi Tara.</p></div>
        @else
            <div class="internal-alert is-success"><strong>Status: Menunggu Bruto</strong><p>Tara sudah terverifikasi. Isi Bruto, simpan, lalu status akan menjadi Menunggu Verifikasi Bruto.</p></div>
        @endif
        <div class="internal-reconciliation-note"><strong>Catat hasil penimbangan</strong><span>Waktu dicatat otomatis oleh server saat disimpan. Dokumen Timbang 1 atau Timbang 2 dibuat otomatis memakai snapshot transaksi dan diperbarui setiap kali nilainya direvisi.</span></div>
        @if ($isTareStage)
            <div class="internal-reconciliation-note"><strong>Catat Tara sebelum pemuatan</strong><span>Catat berat kendaraan kosong. Setelah hasil diverifikasi dan pemuatan ditandai selesai, kendaraan kembali untuk penimbangan Bruto pada transaksi yang sama.</span></div>
            @if ($transaction->currentWeighing)
                <div class="internal-alert is-warning">Catatan v{{ $transaction->currentWeighing->version }} tetap tersimpan sebagai riwayat.</div>
            @endif
        @else
            <div class="internal-reconciliation-note"><strong>Catat Bruto setelah pemuatan</strong><span>Netto dihitung server dari Bruto dikurangi Tara pada transaksi yang sama. Nilai yang sudah dicatat dapat direvisi dari halaman detail transaksi.</span></div>
            <div class="internal-alert is-success">Tara terverifikasi: {{ \App\Support\WeightFormatter::format($transaction->currentWeighing->tare_weight) }} Kg · @if ($transaction->currentWeighing->tare_weighed_at){{ $transaction->currentWeighing->tare_weighed_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB @else Waktu lama tidak tercatat terpisah @endif</div>
        @endif
        <form method="POST" action="{{ route('weighing.store', $transaction) }}" @if (! $isTareStage) data-netto-form data-tare-weight="{{ $transaction->currentWeighing->tare_weight }}" @endif>
            @csrf
            <div class="internal-form-grid">
                @if ($isTareStage)
                    <div class="internal-field"><label for="tare-weight">Tara (Kg)</label><input id="tare-weight" name="tare_weight" type="text" inputmode="decimal" data-weight-input value="{{ old('tare_weight') }}" required><small class="internal-field-help">Gunakan format angka Indonesia, misalnya 1.000 atau 1.000,5. Waktu pencatatan ditentukan otomatis oleh server.</small>@error('tare_weight')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @else
                    <div class="internal-field"><label for="gross-weight">Bruto (Kg)</label><input id="gross-weight" name="gross_weight" type="text" inputmode="decimal" data-weight-input value="{{ old('gross_weight') }}" required><small class="internal-field-help">Bruto harus sama dengan atau lebih besar dari Tara. Gunakan format angka Indonesia, misalnya 5.000 atau 5.000,5. Waktu dicatat otomatis oleh server.</small>@error('gross_weight')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                    <div class="internal-field"><label>Pratinjau Netto</label><output id="net-weight-preview" class="internal-readonly-output">—</output><small class="internal-field-help">Netto = Bruto − Tara. Hasil final selalu dihitung ulang di server.</small></div>
                @endif
            </div>
            @if ($errors->has('transaction'))
                <div class="internal-alert is-error">{{ $errors->first('transaction') }}</div>
            @endif
            <div class="internal-form-actions"><button class="internal-button" type="submit">{{ $isTareStage ? 'Simpan Tara' : 'Simpan Bruto' }}</button></div>
        </form>
    </section>
@endsection

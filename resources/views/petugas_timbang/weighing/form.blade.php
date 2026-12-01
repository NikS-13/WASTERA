@extends('layouts.workspace')

@section('title', $isTareStage ? 'Catat Tara' : 'Catat Bruto')
@section('breadcrumb', 'TIMBANG / '.($isTareStage ? 'TARA' : 'BRUTO'))

@section('content')
    <div class="internal-page-heading"><div><span class="internal-eyebrow">PETUGAS TIMBANG</span><h1>{{ $isTareStage ? 'Penimbangan pertama · Tara' : 'Penimbangan kedua · Bruto' }}</h1><p>{{ $transaction->transaction_number }} · {{ $transaction->vendor->name }} · {{ $transaction->vehicle->plate_number }}</p></div><a class="internal-button internal-button-secondary" href="{{ route('weighing.index') }}">Kembali ke antrean timbang</a></div>
    <section class="internal-panel internal-form-panel">
        <div class="internal-alert is-warning"><strong>Input berat masih manual.</strong> WASTERA belum terhubung langsung ke alat timbang. QR hanya memilih transaksi; masukkan angka dan waktu dari alat timbang, lalu lampirkan bukti timbang.</div>
        @if ($isTareStage)
            <div class="internal-reconciliation-note"><strong>Catat Tara sebelum pemuatan</strong><span>Catat berat kendaraan kosong dan waktu timbang. Setelah pemuatan ditandai selesai oleh Petugas Operasional, kendaraan kembali untuk penimbangan Bruto pada transaksi yang sama.</span></div>
            @if ($transaction->currentWeighing)
                <div class="internal-alert is-warning">Catatan v{{ $transaction->currentWeighing->version }} tetap tersimpan sebagai riwayat. Catatan Tara baru akan menggantikannya setelah koreksi disetujui Supervisor.</div>
            @endif
        @else
            <div class="internal-reconciliation-note"><strong>Catat Bruto setelah pemuatan</strong><span>Netto dihitung server dari Bruto dikurangi Tara pada transaksi yang sama. Hasil tahap pertama tidak dapat diubah dari formulir ini.</span></div>
            <div class="internal-alert is-success">Tara: {{ number_format((float) $transaction->currentWeighing->tare_weight, 3, ',', '.') }} · @if ($transaction->currentWeighing->tare_weighed_at){{ $transaction->currentWeighing->tare_weighed_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB @else Waktu lama tidak tercatat terpisah @endif</div>
        @endif
        <form method="POST" action="{{ route('weighing.store', $transaction) }}" enctype="multipart/form-data" @if (! $isTareStage) data-netto-form @endif>
            @csrf
            <div class="internal-form-grid">
                @if ($isTareStage)
                    <div class="internal-field"><label for="tare-weight">Berat Tara</label><input id="tare-weight" name="tare_weight" type="number" step="0.001" min="0" max="99999999999.999" value="{{ old('tare_weight') }}" required><small class="internal-field-help">Catat berat kendaraan kosong sebelum limbah dimuat. Angka harus mengikuti satuan timbang yang digunakan.</small>@error('tare_weight')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                    <div class="internal-field"><label for="tare-weighed-at">Waktu timbang Tara (WIB)</label><input id="tare-weighed-at" name="tare_weighed_at" type="datetime-local" step="1" value="{{ old('tare_weighed_at', now('Asia/Jakarta')->format('Y-m-d\TH:i:s')) }}" max="{{ now('Asia/Jakarta')->format('Y-m-d\TH:i:s') }}" required><small class="internal-field-help">Masukkan waktu penimbangan Asia/Jakarta; waktu tidak boleh di masa depan.</small>@error('tare_weighed_at')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                    <div class="internal-field"><label for="tare-ticket-reference">Nomor tiket Tara</label><input id="tare-ticket-reference" name="tare_ticket_reference" type="text" value="{{ old('tare_ticket_reference') }}" maxlength="100"><small class="internal-field-help">Isi nomor pada tiket timbang jika tersedia. Kolom ini opsional.</small>@error('tare_ticket_reference')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                    <div class="internal-field"><label for="tare-evidence">Bukti timbang Tara (PDF/JPG/PNG/WebP, maks. 10 MB)</label><input id="tare-evidence" name="evidence" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required><small class="internal-field-help">Bukti untuk tahap Tara ini wajib; pastikan berkas sesuai transaksi.</small>@error('evidence')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @else
                    <div class="internal-field"><label for="tare-weight">Berat Tara tercatat</label><input id="tare-weight" type="number" value="{{ $transaction->currentWeighing->tare_weight }}" readonly><small class="internal-field-help">Berat kendaraan kosong yang sudah dicatat pada tahap pertama.</small></div>
                    <div class="internal-field"><label for="gross-weight">Berat Bruto</label><input id="gross-weight" name="gross_weight" type="number" step="0.001" min="{{ $transaction->currentWeighing->tare_weight }}" max="99999999999.999" value="{{ old('gross_weight') }}" required><small class="internal-field-help">Catat berat kendaraan beserta muatan setelah pemuatan. Bruto harus sama dengan atau lebih besar dari Tara.</small>@error('gross_weight')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                    <div class="internal-field"><label for="net-weight-preview">Netto (pratinjau)</label><input id="net-weight-preview" type="text" value="—" readonly aria-describedby="net-weight-help"><small id="net-weight-help" class="internal-field-help">Netto = Bruto − Tara. Nilai final dihitung ulang oleh server.</small></div>
                    <div class="internal-field"><label for="gross-weighed-at">Waktu timbang Bruto (WIB)</label><input id="gross-weighed-at" name="gross_weighed_at" type="datetime-local" step="1" value="{{ old('gross_weighed_at', now('Asia/Jakarta')->format('Y-m-d\TH:i:s')) }}" max="{{ now('Asia/Jakarta')->format('Y-m-d\TH:i:s') }}" required><small class="internal-field-help">Catat waktu penimbangan Asia/Jakarta; harus setelah waktu Tara dan tidak boleh di masa depan.</small>@error('gross_weighed_at')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                    <div class="internal-field"><label for="gross-ticket-reference">Nomor tiket Bruto</label><input id="gross-ticket-reference" name="gross_ticket_reference" type="text" value="{{ old('gross_ticket_reference') }}" maxlength="100"><small class="internal-field-help">Isi nomor pada tiket timbang Bruto jika tersedia. Kolom ini opsional.</small>@error('gross_ticket_reference')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                    <div class="internal-field"><label for="gross-evidence">Bukti timbang Bruto (PDF/JPG/PNG/WebP, maks. 10 MB)</label><input id="gross-evidence" name="evidence" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required><small class="internal-field-help">Bukti tahap Bruto wajib diunggah terpisah dari bukti Tara.</small>@error('evidence')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @endif
            </div>
            @if ($errors->has('transaction'))
                <div class="internal-alert is-error">{{ $errors->first('transaction') }}</div>
            @endif
            <div class="internal-form-actions"><button class="internal-button" type="submit">{{ $isTareStage ? 'Simpan Tara' : 'Simpan Bruto' }}</button></div>
        </form>
    </section>
@endsection

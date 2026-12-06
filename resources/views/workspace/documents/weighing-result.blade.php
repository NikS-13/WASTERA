<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        body { color: #17241d; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { color: #193d2b; font-size: 20px; margin: 0 0 6px; }
        h2 { color: #193d2b; font-size: 13px; margin: 20px 0 8px; }
        p { color: #68756c; margin: 0 0 18px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #dfe6dc; padding: 9px; text-align: left; vertical-align: top; }
        th { background: #edf2eb; width: 32%; }
        .status { background: #edf2eb; border-radius: 4px; color: #193d2b; display: inline-block; font-weight: bold; padding: 7px 10px; }
    </style>
</head>
<body>
    @php($transportSnapshot = $transport_snapshot)
    @php($origin = $transportSnapshot['origin'])
    @php($destination = $transportSnapshot['destination'])
    @php($warehouse = $transportSnapshot['warehouse'])
    <h1>{{ $stage === 'tare' ? 'Dokumen Timbang 1' : ($stage === 'gross' ? 'Dokumen Timbang 2' : 'Bukti Penimbangan') }}</h1>
    <p>Dokumen dibuat otomatis dari catatan penimbangan WASTERA.</p>

    @if (in_array($stage, ['tare', 'gross'], true))
        <h2>Identitas pengangkutan</h2>
        <table>
            <tr><th>Nomor IML</th><td>{{ $transaction->iml_number ?: '—' }}</td></tr>
            <tr><th>Jenis Kendaraan</th><td>{{ $transportSnapshot['vehicle']['vehicle_type'] ?: '—' }}</td></tr>
            <tr><th>No. Polisi</th><td>{{ $transportSnapshot['vehicle']['plate_number'] ?: '—' }}</td></tr>
            <tr><th>Nama Sopir</th><td>{{ $transportSnapshot['driver']['name'] ?? '—' }}</td></tr>
            <tr><th>Material</th><td>{{ $transportSnapshot['waste_type']['name'] ?: '—' }}</td></tr>
            @if ($stage === 'tare')
                <tr><th>Tara (Kg)</th><td>{{ \App\Support\WeightFormatter::format($record->tare_weight) }}</td></tr>
            @else
                <tr><th>Bruto (Kg)</th><td>{{ \App\Support\WeightFormatter::format($record->gross_weight) }}</td></tr>
                <tr><th>Tara (Kg)</th><td>{{ \App\Support\WeightFormatter::format($record->tare_weight) }}</td></tr>
                <tr><th>Netto (Bruto − Tara) (Kg)</th><td><strong>{{ \App\Support\WeightFormatter::format($record->net_weight) }}</strong></td></tr>
            @endif
            <tr><th>Waktu</th><td>{{ ($stage === 'tare' ? $record->tare_weighed_at : $record->gross_weighed_at)?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Tidak tercatat' }} WIB</td></tr>
            @if (($stage === 'tare' ? $record->tare_corrected_at : $record->gross_corrected_at) !== null)
                <tr><th>Terakhir diubah oleh</th><td>{{ ($stage === 'tare' ? $record->tareCorrector : $record->grossCorrector)?->name ?? 'Pengguna tidak lagi tersedia' }}</td></tr>
                <tr><th>Waktu perubahan terakhir</th><td>{{ ($stage === 'tare' ? $record->tare_corrected_at : $record->gross_corrected_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') }} WIB</td></tr>
            @endif
            <tr><th>Status verifikasi</th><td>{{ $verificationStatus }}</td></tr>
        </table>
    @else
    <h2>Identitas transaksi</h2>
    <table>
        <tr><th>Nomor transaksi</th><td>{{ $transaction->transaction_number }}</td></tr>
        <tr><th>Nomor IML resmi</th><td>{{ $transaction->iml_number }}</td></tr>
        <tr><th>Vendor pengangkut</th><td>{{ $transportSnapshot['vendor']['name'] ?: '—' }}</td></tr>
        <tr><th>Jenis kendaraan</th><td>{{ $transportSnapshot['vehicle']['vehicle_type'] ?: '—' }}</td></tr>
        <tr><th>Nomor polisi</th><td>{{ $transportSnapshot['vehicle']['plate_number'] ?: '—' }}</td></tr>
        <tr><th>Nama sopir</th><td>{{ $transportSnapshot['driver']['name'] ?? '—' }}</td></tr>
        @if ($transportSnapshot['driver']['phone'] ?? false)
            <tr><th>Nomor HP sopir</th><td>{{ $transportSnapshot['driver']['phone'] }}</td></tr>
        @endif
        <tr><th>Nama Barang</th><td>{{ $transportSnapshot['waste_type']['name'] ?: '—' }}{{ $transportSnapshot['waste_type']['category'] ? ' · '.$transportSnapshot['waste_type']['category'] : '' }}</td></tr>
        <tr><th>Lokasi Asal</th><td>{{ $origin['company_name'] ?: '—' }}</td></tr>
        <tr><th>Alamat Lengkap</th><td>{{ $origin['address'] ?: '—' }}</td></tr>
        <tr><th>Lokasi Tujuan</th><td>{{ $destination['company_name'] ?: '—' }}</td></tr>
        <tr><th>Alamat tujuan</th><td>{{ $destination['address'] ?: '—' }}</td></tr>
        <tr><th>Gudang</th><td>{{ $warehouse['name'] ?? '—' }}</td></tr>
        <tr><th>Versi dokumen</th><td>{{ $document_version }}</td></tr>
        <tr><th>Tahap dokumen</th><td>{{ $stage === 'tare' ? 'Tara — belum lengkap' : ($stage === 'gross' ? 'Tara, Bruto, dan Netto' : ($stage === 'approval' ? 'Keputusan Supervisor' : 'Persetujuan koreksi Supervisor')) }}</td></tr>
        <tr><th>Versi catatan timbang</th><td>{{ $record->version }} · {{ $record->status->value === 'current' ? 'Aktif' : 'Digantikan' }}</td></tr>
    </table>

    <h2>Hasil dan pencatatan</h2>
    <table>
        <tr><th>Tara (Kg)</th><td>{{ \App\Support\WeightFormatter::format($record->tare_weight) }}</td></tr>
        <tr><th>Waktu timbang Tara</th><td>{{ $record->tare_weighed_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Tidak tercatat terpisah' }} WIB</td></tr>
        <tr><th>Petugas Tara</th><td>{{ $record->tareWeigher?->name ?? $record->weigher?->name ?? 'Tidak tercatat' }}</td></tr>
        <tr><th>Waktu pencatatan Tara di WASTERA</th><td>{{ $record->created_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Tidak tercatat' }} WIB</td></tr>
        @if ($record->tare_corrected_at)
            <tr><th>Tara terakhir diubah oleh</th><td>{{ $record->tareCorrector?->name ?? 'Pengguna tidak lagi tersedia' }}</td></tr>
            <tr><th>Waktu perubahan Tara terakhir</th><td>{{ $record->tare_corrected_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') }} WIB</td></tr>
        @endif
        <tr><th>Bruto (Kg)</th><td>{{ ! $is_tare_snapshot && $record->gross_weight !== null ? \App\Support\WeightFormatter::format($record->gross_weight) : 'Belum dicatat' }}</td></tr>
        <tr><th>Waktu timbang Bruto</th><td>{{ ! $is_tare_snapshot ? ($record->gross_weighed_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Belum dicatat') : 'Belum dicatat' }}</td></tr>
        <tr><th>Petugas Bruto</th><td>{{ ! $is_tare_snapshot ? ($record->grossWeigher?->name ?? ($record->gross_weighed_at ? $record->weigher?->name : 'Belum dicatat')) : 'Belum dicatat' }}</td></tr>
        <tr><th>Waktu pencatatan Bruto di WASTERA</th><td>{{ ! $is_tare_snapshot && $record->gross_weight !== null ? $record->gross_weighed_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s').' WIB' : 'Belum dicatat' }}</td></tr>
        @if (! $is_tare_snapshot && $record->gross_corrected_at)
            <tr><th>Bruto terakhir diubah oleh</th><td>{{ $record->grossCorrector?->name ?? 'Pengguna tidak lagi tersedia' }}</td></tr>
            <tr><th>Waktu perubahan Bruto terakhir</th><td>{{ $record->gross_corrected_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') }} WIB</td></tr>
        @endif
        <tr><th>Netto (Bruto − Tara) (Kg)</th><td><strong>{{ ! $is_tare_snapshot && $record->net_weight !== null ? \App\Support\WeightFormatter::format($record->net_weight) : 'Belum dihitung' }}</strong></td></tr>
        <tr><th>Status dokumen</th><td><span class="status">{{ $stage === 'tare' ? 'Belum lengkap — menunggu Bruto' : ($stage === 'correction' ? 'Koreksi disetujui — penimbangan ulang menunggu' : 'Catatan timbang '.$record->version) }}</span></td></tr>
        <tr><th>Status verifikasi</th><td><span class="status">{{ $verificationStatus }}</span></td></tr>
        <tr><th>Waktu pencatatan tahap ini di WASTERA</th><td>{{ $recorded_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Tidak tercatat' }} WIB</td></tr>
        <tr><th>PDF dibuat pada</th><td>{{ $generated_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') }} WIB</td></tr>
        @if ($approval)
            <tr><th>Supervisor</th><td>{{ $approval->approver?->name ?? 'Pengguna tidak lagi tersedia' }}</td></tr>
            <tr><th>Waktu keputusan</th><td>{{ $approval->created_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Tidak tercatat' }} WIB</td></tr>
            @if ($approval->note)
                <tr><th>Catatan Supervisor</th><td>{{ $approval->note }}</td></tr>
            @endif
        @endif
        @if ($correction)
            <tr><th>Persetujuan koreksi oleh</th><td>{{ $correction->decider?->name ?? 'Pengguna tidak lagi tersedia' }}</td></tr>
            <tr><th>Waktu persetujuan koreksi</th><td>{{ $correction->decided_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Tidak tercatat' }} WIB</td></tr>
            <tr><th>Alasan koreksi</th><td>{{ $correction->request_reason }}</td></tr>
        @endif
    </table>
    @endif
</body>
</html>

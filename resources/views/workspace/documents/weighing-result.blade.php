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
    <h1>Hasil Penimbangan Pengangkutan</h1>
    <p>Dokumen dibuat otomatis dari catatan penimbangan WASTERA.</p>

    <h2>Identitas transaksi</h2>
    <table>
        <tr><th>Nomor transaksi</th><td>{{ $transaction->transaction_number }}</td></tr>
        <tr><th>Nomor IML resmi</th><td>{{ $transaction->iml_number }}</td></tr>
        <tr><th>Vendor</th><td>{{ $transaction->vendor->name }}</td></tr>
        <tr><th>Kendaraan</th><td>{{ $transaction->vehicle->plate_number }}{{ $transaction->vehicle->vehicle_type ? ' · '.$transaction->vehicle->vehicle_type : '' }}</td></tr>
        <tr><th>Jenis limbah</th><td>{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</td></tr>
        <tr><th>Asal dan tujuan</th><td>{{ $transaction->origin->name }} → {{ $transaction->destination->name }}</td></tr>
        <tr><th>Versi catatan timbang</th><td>{{ $record->version }} · {{ $record->status->value === 'current' ? 'Aktif' : 'Digantikan' }}</td></tr>
    </table>

    <h2>Hasil dan pencatatan</h2>
    <table>
        <tr><th>Tara</th><td>{{ number_format((float) $record->tare_weight, 3, ',', '.') }}</td></tr>
        <tr><th>Waktu timbang Tara</th><td>{{ $record->tare_weighed_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Tidak tercatat terpisah' }} WIB</td></tr>
        <tr><th>Petugas Tara</th><td>{{ $record->tareWeigher?->name ?? $record->weigher?->name ?? 'Tidak tercatat' }}</td></tr>
        <tr><th>Bruto</th><td>{{ $record->gross_weight !== null ? number_format((float) $record->gross_weight, 3, ',', '.') : 'Belum dicatat' }}</td></tr>
        <tr><th>Waktu timbang Bruto</th><td>{{ $record->gross_weighed_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Belum dicatat' }}</td></tr>
        <tr><th>Petugas Bruto</th><td>{{ $record->grossWeigher?->name ?? ($record->gross_weighed_at ? $record->weigher?->name : 'Belum dicatat') }}</td></tr>
        <tr><th>Netto (Bruto − Tara)</th><td><strong>{{ number_format((float) $record->net_weight, 3, ',', '.') }}</strong></td></tr>
        <tr><th>Status verifikasi</th><td><span class="status">{{ $verificationStatus }}</span></td></tr>
        @if ($approval)
            <tr><th>Supervisor</th><td>{{ $approval->approver?->name ?? 'Pengguna tidak lagi tersedia' }}</td></tr>
            <tr><th>Waktu keputusan</th><td>{{ $approval->created_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i:s') ?? 'Tidak tercatat' }} WIB</td></tr>
        @endif
    </table>
</body>
</html>

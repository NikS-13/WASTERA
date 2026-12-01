<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 36px; }
        body { color: #23392b; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { margin: 0 0 5px; color: #183c29; font-size: 22px; }
        h2 { margin: 24px 0 10px; color: #1a402b; font-size: 13px; }
        .notice { margin: 8px 0 20px; color: #805c16; font-size: 9px; }
        .header { border-bottom: 2px solid #287348; padding-bottom: 13px; }
        .code { color: #58705c; font-size: 12px; }
        .grid { width: 100%; border-collapse: collapse; }
        .grid th, .grid td { border: 1px solid #dce6d9; padding: 8px; text-align: left; vertical-align: top; }
        .grid th { width: 32%; color: #526a56; background: #f3f7f1; }
        .qr { margin-top: 20px; text-align: center; }
        .qr img { width: 220px; height: 220px; }
        .qr p { color: #68796b; font-size: 9px; }
        .footer { margin-top: 24px; color: #68796b; font-size: 9px; }
    </style>
</head>
<body>
    @php($origin = $documentSnapshot['origin'])
    @php($destination = $documentSnapshot['destination'])
    @php($warehouse = $documentSnapshot['warehouse'])
    <div class="header">
        <h1>{{ $documentType }}</h1>
        <div class="code">{{ $transaction->transaction_number }} · IML {{ $transaction->iml_number ?: '-' }}</div>
    </div>
    <p class="notice">Dokumen internal berdasarkan data WASTERA. Dokumen ini tidak memuat tanda tangan dan tidak menggantikan dokumen resmi DCO yang diwajibkan.</p>

    <h2>Informasi pengangkutan</h2>
    <table class="grid">
        <tbody>
            <tr><th>Jadwal pengangkutan</th><td>{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d F Y, H:i') }} WIB</td></tr>
            <tr><th>Vendor pengangkut</th><td>{{ $documentSnapshot['vendor']['name'] ?: '—' }}</td></tr>
            <tr><th>Jenis kendaraan</th><td>{{ $documentSnapshot['vehicle']['vehicle_type'] ?: '—' }}</td></tr>
            <tr><th>Nomor polisi</th><td>{{ $documentSnapshot['vehicle']['plate_number'] ?: '—' }}</td></tr>
            <tr><th>Nama sopir</th><td>{{ $documentSnapshot['driver']['name'] ?? '—' }}</td></tr>
            @if ($documentSnapshot['driver']['phone'] ?? false)
                <tr><th>Nomor HP sopir</th><td>{{ $documentSnapshot['driver']['phone'] }}</td></tr>
            @endif
            <tr><th>Nama Barang</th><td>{{ $documentSnapshot['waste_type']['name'] ?: '—' }}{{ $documentSnapshot['waste_type']['category'] ? ' · '.$documentSnapshot['waste_type']['category'] : '' }}</td></tr>
            <tr><th>Perusahaan asal</th><td>{{ $origin['company_name'] ?: '—' }}</td></tr>
            <tr><th>Lokasi asal</th><td>{{ $origin['name'] ?: '—' }}{{ $origin['address'] ? ' · '.$origin['address'] : '' }}</td></tr>
            <tr><th>Perusahaan tujuan</th><td>{{ $destination['company_name'] ?: '—' }}</td></tr>
            <tr><th>Lokasi tujuan</th><td>{{ $destination['name'] ?: '—' }}{{ $destination['address'] ? ' · '.$destination['address'] : '' }}</td></tr>
            <tr><th>Gudang</th><td>{{ $warehouse['name'] ?? '—' }}{{ ($warehouse['address'] ?? null) ? ' · '.$warehouse['address'] : '' }}{{ ($warehouse['company_name'] ?? null) ? ' · '.$warehouse['company_name'] : '' }}</td></tr>
            <tr><th>Status saat dokumen dibuat</th><td>{{ $transaction->status->label() }}</td></tr>
        </tbody>
    </table>

    @if ($qrCodeDataUri)
    <div class="qr">
        <img src="{{ $qrCodeDataUri }}" alt="QR Code transaksi pengangkutan">
        <p>Pindai QR IML untuk membuka informasi IML dan memilih transaksi timbang pada WASTERA.</p>
    </div>
    @endif

    <div class="footer">Dibuat dari data transaksi WASTERA · {{ now('Asia/Jakarta')->format('d F Y, H:i') }} WIB</div>
</body>
</html>

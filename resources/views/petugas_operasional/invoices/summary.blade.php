<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rekap tagihan internal - {{ $invoice->invoice_number ?: 'INV-'.$invoice->id }}</title>
    <style>
        :root { color-scheme: light; font-family: Arial, sans-serif; color: #23392b; }
        @page { margin: 18mm 14mm; }
        body { max-width: 900px; margin: 0 auto; padding: 0; font-size: 11px; line-height: 1.45; }
        h1, h2, p { margin: 0; }
        h1 { font-size: 24px; }
        h2 { margin: 26px 0 10px; font-size: 16px; }
        .notice { margin: 16px 0 24px; padding: 12px 14px; border: 1px solid #e8c879; border-radius: 6px; background: #fff7df; }
        .meta, .totals { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 24px; }
        .meta div, .totals div { padding: 8px 0; border-bottom: 1px solid #e4e9e3; }
        .label { display: block; color: #647568; font-size: 11px; }
        .amount { font-size: 16px; font-weight: 700; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { padding: 7px 6px; border: 1px solid #dfe6de; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        th { background: #f0f5ef; }
        .right { text-align: right; white-space: nowrap; }
        .muted { color: #647568; }
        .footer { margin-top: 28px; padding-top: 12px; border-top: 1px solid #dfe6de; color: #647568; font-size: 11px; }
        @media print {
            body { max-width: none; margin: 0; padding: 0; }
            .notice { print-color-adjust: exact; }
        }
        @media (max-width: 600px) {
            body { margin: 18px auto; padding: 0 12px; }
            .meta, .totals { grid-template-columns: 1fr; }
            .table-wrap { overflow-x: auto; }
        }
    </style>
</head>
<body>
    <header>
        <p class="muted">DOKUMEN INTERNAL</p>
        <h1>Rekap tagihan vendor</h1>
    </header>
    <p class="notice"><strong>Bukan invoice resmi.</strong> Rekap ini hanya merangkum data yang dicatat di sistem dan tidak menggantikan invoice atau bukti resmi dari vendor.</p>

    <section class="meta" aria-label="Informasi tagihan">
        <div><span class="label">Vendor</span><strong>{{ $invoice->vendor->name }}</strong></div>
        <div><span class="label">Nomor invoice vendor</span>{{ $invoice->invoice_number ?: 'Tidak dicatat' }}</div>
        <div><span class="label">Tanggal invoice</span>{{ $invoice->invoice_date?->format('d M Y') ?: 'Tidak dicatat' }}</div>
        <div><span class="label">Jatuh tempo</span>{{ $invoice->due_date?->format('d M Y') ?: 'Tidak dicatat' }}</div>
        <div><span class="label">Status</span>{{ $invoice->display_status }}</div>
        <div><span class="label">Dicatat oleh</span>{{ $invoice->recorder?->name ?: 'Tidak tersedia' }}</div>
    </section>

    <h2>Rincian pengangkutan</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Nomor transaksi</th><th>Jadwal</th><th>Nama Barang</th><th class="right">Tara (kg)</th><th class="right">Bruto (kg)</th><th class="right">Netto (kg)</th><th class="right">Tarif per ton</th><th class="right">Perhitungan tarif (referensi)</th><th class="right">Alokasi historis</th></tr>
            </thead>
            <tbody>
                @foreach ($invoice->transactions as $transaction)
                    <tr>
                        <td>{{ $transaction->transaction_number }}</td>
                        <td>{{ $transaction->scheduled_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?: '—' }} WIB</td>
                        <td>{{ $transaction->wasteType?->name ?: '—' }}</td>
                        <td class="right">{{ is_numeric($transaction->pivot->tare_weight) ? \App\Support\WeightFormatter::format($transaction->pivot->tare_weight) : '—' }}</td>
                        <td class="right">{{ is_numeric($transaction->pivot->gross_weight) ? \App\Support\WeightFormatter::format($transaction->pivot->gross_weight) : '—' }}</td>
                        <td class="right">{{ is_numeric($transaction->pivot->net_weight) ? \App\Support\WeightFormatter::format($transaction->pivot->net_weight) : '—' }}</td>
                        <td class="right">{{ is_numeric($transaction->pivot->tariff_rate) ? 'Rp'.number_format((float) $transaction->pivot->tariff_rate, 0, ',', '.').'/ton' : '—' }}</td>
                        <td class="right">
                            @if (isset($tariffCalculatedAmounts[$transaction->id]))
                                @if (is_numeric($transaction->pivot->tare_weight) && is_numeric($transaction->pivot->gross_weight))
                                    <span class="muted">{{ \App\Support\WeightFormatter::format($transaction->pivot->gross_weight) }} − {{ \App\Support\WeightFormatter::format($transaction->pivot->tare_weight) }} = {{ \App\Support\WeightFormatter::format($transaction->pivot->net_weight) }} kg</span><br>
                                @endif
                                <span class="muted">{{ rtrim(rtrim(number_format((float) $transaction->pivot->net_weight / 1000, 3, ',', '.'), '0'), ',') }} ton × Rp{{ number_format((float) $transaction->pivot->tariff_rate, 0, ',', '.') }}/ton = </span>
                                <strong>Rp{{ number_format((float) $tariffCalculatedAmounts[$transaction->id], 2, ',', '.') }}</strong>
                            @else
                                —
                            @endif
                        </td>
                        <td class="right">{{ $transaction->pivot->billed_amount !== null ? 'Rp '.number_format((float) $transaction->pivot->billed_amount, 2, ',', '.') : 'Tidak dialokasikan per transaksi' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h2>Ringkasan pembayaran</h2>
    <section class="totals" aria-label="Ringkasan nominal">
        <div><span class="label">Grand Total tagihan</span><span class="amount">{{ $invoice->total_amount !== null ? 'Rp '.number_format((float) $invoice->total_amount, 2, ',', '.') : 'Belum tercatat' }}</span></div>
        <div><span class="label">Sudah dibayar</span><span class="amount">Rp {{ number_format((float) $invoice->paid_amount, 2, ',', '.') }}</span></div>
        <div><span class="label">Sisa tagihan</span><span class="amount">{{ $invoice->outstanding_amount !== null ? 'Rp '.number_format((float) $invoice->outstanding_amount, 2, ',', '.') : '—' }}</span></div>
        <div><span class="label">Status pembayaran</span>{{ $invoice->display_status }}</div>
    </section>

    <h2>Riwayat pembayaran</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Tanggal dicatat</th><th>Status</th><th>Referensi</th><th class="right">Jumlah</th><th>Tanggal bayar</th><th>Integritas bukti</th></tr></thead>
            <tbody>
                @forelse ($invoice->payments as $payment)
                    <tr>
                        <td>{{ $payment->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?: '—' }} WIB</td>
                        <td>{{ ['processing' => 'Diproses', 'paid' => 'Dibayar', 'failed' => 'Gagal/tertunda'][$payment->status] ?? $payment->status }}</td>
                        <td>{{ $payment->payment_reference ?: '—' }}@if ($payment->payment_provider === 'xendit')<br><span class="muted">Transfer melalui sistem · {{ $payment->provider_reference ?: 'Referensi belum tersedia' }}</span>@endif</td>
                        <td class="right">Rp {{ number_format((float) $payment->amount, 2, ',', '.') }}</td>
                        <td>{{ $payment->paid_at?->format('d M Y') ?: '—' }}</td>
                        <td>{{ $payment->evidence_path ? 'Versi '.($payment->evidence_version ?: 1).' · SHA-256 '.($payment->evidence_sha256 ?: 'belum tersedia') : 'Tidak ada berkas bukti' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Belum ada riwayat pembayaran.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($invoice->administrative_note)
        <h2>Catatan administrasi</h2>
        <p>{{ $invoice->administrative_note }}</p>
    @endif
    <footer class="footer">Dibuat {{ $generatedAt->format('d M Y, H:i') }} WIB · Rekap data internal sistem.</footer>
</body>
</html>

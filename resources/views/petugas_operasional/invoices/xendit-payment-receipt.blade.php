<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Bukti transfer Xendit - {{ $payment->payment_reference }}</title>
    <style>
        @page { margin: 20mm; }
        body { color: #23392b; font-family: DejaVu Sans, sans-serif; font-size: 12px; line-height: 1.5; }
        h1 { margin: 0 0 8px; font-size: 22px; }
        h2 { margin: 24px 0 10px; font-size: 15px; }
        .notice { margin: 16px 0 24px; padding: 12px; border: 1px solid #e8c879; background: #fff7df; }
        .meta { width: 100%; border-collapse: collapse; }
        .meta th, .meta td { padding: 9px 8px; border-bottom: 1px solid #e4e9e3; text-align: left; vertical-align: top; }
        .meta th { width: 34%; color: #647568; font-weight: normal; }
        .amount { font-size: 20px; font-weight: bold; }
        .muted { color: #647568; }
    </style>
</head>
<body>
    <p class="muted">DOKUMEN INTERNAL</p>
    <h1>Bukti konfirmasi transfer vendor</h1>
    <p class="notice"><strong>Bukan dokumen resmi Xendit.</strong> Bukti ini dibuat oleh sistem WASTERA berdasarkan status transfer <strong>SUCCEEDED</strong> yang dikonfirmasi melalui Xendit.</p>

    <p class="amount">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</p>
    <h2>Rincian transfer</h2>
    <table class="meta">
        <tbody>
            <tr><th>Status konfirmasi</th><td>SUCCEEDED</td></tr>
            <tr><th>Vendor</th><td>{{ $invoice->vendor->name }}</td></tr>
            <tr><th>Nomor invoice vendor</th><td>{{ $invoice->invoice_number ?: 'Tidak dicatat' }}</td></tr>
            <tr><th>Referensi payout Xendit</th><td>{{ $payment->provider_reference ?: 'Tidak tersedia' }}</td></tr>
            <tr><th>Referensi pembayaran WASTERA</th><td>{{ $payment->payment_reference ?: 'Tidak tersedia' }}</td></tr>
            <tr><th>Bank tujuan</th><td>{{ $bankAccount ? ($bankOptions[$bankAccount->bank_code] ?? 'Bank tujuan lama') : 'Tidak tersedia' }}</td></tr>
            @php($accountNumberData = $bankAccount?->accountNumberData() ?? ['value' => null, 'status' => 'missing'])
            <tr>
                <th>Rekening tujuan</th>
                <td>
                    @if ($accountNumberData['status'] === 'unreadable')
                        Tidak dapat dibaca · perlu diperbarui
                    @elseif ($accountNumberData['value'] !== null)
                        •••• {{ substr($accountNumberData['value'], -4) }}
                    @else
                        Tidak tersedia
                    @endif
                </td>
            </tr>
            <tr><th>Tanggal pembayaran</th><td>{{ $payment->paid_at?->timezone('Asia/Jakarta')->format('d M Y') ?: 'Tidak tersedia' }} WIB</td></tr>
            <tr><th>Bukti dibuat</th><td>{{ $generatedAt->format('d M Y, H:i') }} WIB</td></tr>
        </tbody>
    </table>
</body>
</html>

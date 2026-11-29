@php($xenditProcessingPayment = $invoice->payments->first(fn ($payment) => $payment->payment_provider === 'xendit' && $payment->status === 'processing'))
@php($xenditMaximumAmount = $invoice->outstanding_amount !== null ? (int) floor((float) $invoice->outstanding_amount) : 0)
@php($availableVendorBankAccounts = $invoice->vendor->bankAccounts->filter(fn ($account) => $account->is_active && isset($vendorBankOptions[$account->bank_code]) && filled($account->account_holder_name) && $account->accountNumberData()['status'] === 'readable'))
@php($unreadableVendorBankAccounts = $invoice->vendor->bankAccounts->filter(fn ($account) => $account->accountNumberData()['status'] === 'unreadable'))

<section class="internal-panel internal-form-panel internal-section-gap" id="bank-transfer">
    <div class="internal-panel-heading">
        <div>
            <span class="internal-eyebrow">TRANSFER KE REKENING VENDOR</span>
            <h2>Transfer ke vendor</h2>
        </div>
    </div>
    <p class="internal-field-help">Invoice {{ $invoice->invoice_number ?: '#'.$invoice->id }} · {{ $invoice->vendor->name }}. Periksa rekening tujuan, nama pemilik, dan nominal sebelum mengirim.</p>
    <p class="internal-field-help">Status invoice akan diperbarui setelah pembayaran berhasil dikonfirmasi. Transfer yang masih diproses tidak dapat dikirim ulang agar tidak terjadi pembayaran ganda.</p>
    <p class="internal-field-help">{{ $xenditProductionMode ? 'Transfer akan menggunakan saldo akun pembayaran perusahaan; biaya layanan bank dapat berlaku.' : 'Mode uji coba aktif. Jika payout berhasil, saldo uji coba Xendit berkurang; tidak ada uang sungguhan yang berpindah.' }}</p>
    @if ($unreadableVendorBankAccounts->isNotEmpty())
        <p class="internal-field-error">Ada rekening vendor yang tidak dapat dibaca. Rekening tersebut tidak ditampilkan sebagai opsi transfer; minta Administrator memperbaruinya di Administrasi Vendor.</p>
    @endif

    @if ($invoice->status === 'cancelled')
        <p class="internal-field-error">Invoice ini dibatalkan dan tidak dapat dibayarkan.</p>
    @elseif ($invoice->source === 'automatic' && $invoice->vendor_confirmation_status !== 'confirmed')
        <p class="invoice-step-next">Transfer belum dapat diajukan sampai invoice resmi Vendor dikonfirmasi dan nomor dokumen resmi tercatat.</p>
    @elseif ($invoice->outstanding_amount === null || (float) $invoice->outstanding_amount <= 0)
        <p class="invoice-step-next">Tidak ada sisa tagihan yang dapat dibayarkan.</p>
    @elseif ($xenditProcessingPayment)
        <p class="invoice-step-next">Transfer masih diproses ({{ $xenditProcessingPayment->provider_reference ?: 'Referensi belum tersedia' }}). Tunggu pembaruan status sebelum membuat transfer lain.</p>
    @elseif ($xenditMaximumAmount < 1)
        <p class="invoice-step-next">Sisa tagihan belum mencapai Rp 1. Transfer hanya dapat menggunakan nominal Rupiah bulat.</p>
    @elseif (! $xenditPayoutReady)
        <p class="internal-field-error">Fitur transfer belum siap. Hubungi administrator sistem.</p>
    @elseif (! $xenditPayoutDefaultsReady)
        <p class="internal-field-error">Kategori transfer belum dikonfigurasi. Hubungi bagian keuangan atau administrator.</p>
    @elseif (! $xenditVendorReady)
        <p class="internal-field-error">Data vendor atau rekening belum lengkap. Periksa {{ implode(', ', $xenditVendorMissingDetails) }} di master data dan Administrasi Vendor sebelum transfer.</p>
    @else
        <form method="POST" action="{{ route('vendor-invoices.xendit-payouts.store', ['invoice' => $invoice, 'context' => request()->attributes->get('tab_auth_context')]) }}" data-confirm="Kirim transfer ke rekening vendor ini? Periksa kembali rekening tujuan dan nominal.">
            @csrf
            <div class="internal-form-grid">
                <div class="internal-field internal-field-full">
                    <label for="vendor-bank-account">Rekening tujuan</label>
                    <select id="vendor-bank-account" name="bank_account_id" required>
                        <option value="">Pilih rekening vendor</option>
                        @foreach ($availableVendorBankAccounts as $bankAccount)
                            @php($accountNumber = $bankAccount->accountNumberData()['value'])
                            <option value="{{ $bankAccount->id }}" @selected((string) old('bank_account_id') === (string) $bankAccount->id)>
                                {{ $vendorBankOptions[$bankAccount->bank_code] }} · {{ $bankAccount->account_holder_name }} · •••• {{ substr($accountNumber, -4) }}
                            </option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Pilih rekening yang sudah dikonfirmasi kepada vendor.</small>
                    @error('bank_account_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="xendit-amount">Jumlah transfer (Rp)</label>
                    <input id="xendit-amount" name="amount" type="text" inputmode="numeric" value="{{ old('amount', $xenditMaximumAmount) }}" required>
                    <small class="internal-field-help">Sisa tagihan Rp {{ number_format((float) $invoice->outstanding_amount, 2, ',', '.') }}. Maksimal transfer Rupiah bulat Rp {{ number_format($xenditMaximumAmount, 0, ',', '.') }}; boleh membayar sebagian.</small>
                    @error('amount')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field internal-field-full vendor-transfer-confirm">
                    <label><input type="checkbox" name="confirm" value="1" @checked(old('confirm')) required> Saya sudah memeriksa vendor, rekening tujuan, dan nominal transfer.</label>
                    @error('confirm')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            @error('xendit')<small class="internal-field-error">{{ $message }}</small>@enderror
            <div class="internal-form-actions"><button class="internal-button" type="submit">Kirim transfer</button></div>
        </form>
    @endif
</section>

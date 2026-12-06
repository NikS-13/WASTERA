@extends('layouts.workspace')

@section('title', $invoice->exists ? 'Kelola Tagihan Vendor' : 'Catat Tagihan Vendor')
@section('breadcrumb', 'PENGANGKUTAN / ADMINISTRASI')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">ADMINISTRASI VENDOR</span>
            <h1>{{ $invoice->exists ? 'Kelola tagihan dan pembayaran' : 'Catat tagihan vendor' }}</h1>
            <p>{{ $transaction->transaction_number }} · {{ $transaction->vendor->name }}</p>
        </div>
        <div class="internal-heading-actions">
            @if ($invoice->exists)
                <button class="internal-button internal-button-secondary" type="button" data-open-dialog="invoice-change-history-dialog">Riwayat perubahan</button>
                <a class="internal-button internal-button-secondary" href="{{ route('vendor-invoices.summary.download', $invoice) }}">Unduh rekap invoice</a>
            @endif
            <a class="internal-button internal-button-secondary" href="{{ route('transactions.show', $transaction) }}">Kembali</a>
        </div>
    </div>

    <section class="internal-panel internal-form-panel">
        <form method="POST" enctype="multipart/form-data" action="{{ $invoice->exists ? route('transactions.invoices.update', [$transaction, $invoice]) : route('transactions.invoices.store', $transaction) }}" @if (! $invoice->exists) data-vendor-invoice-calculator @endif>
            @csrf
            @if ($invoice->exists)
                @method('PUT')
            @endif
            @if (! $invoice->exists)
                <div class="internal-panel-heading">
                    <div><span class="internal-eyebrow">LANGKAH 1 · DATA DOKUMEN</span><h2>Catat informasi dari invoice yang diterima</h2></div>
                </div>
                <p class="internal-field-help">Masukkan nomor invoice sesuai dokumen vendor. Nomor invoice dapat dikosongkan jika memang tidak tersedia.</p>
            @endif
            <div class="internal-form-grid">
                <div class="internal-field">
                    <label for="invoice-number">Nomor invoice (bila tersedia)</label>
                    <input id="invoice-number" name="invoice_number" type="text" maxlength="100" value="{{ old('invoice_number', $invoice->invoice_number) }}">
                    @error('invoice_number')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                @if (! $invoice->exists)
                    <div class="internal-field">
                        <label>Tanggal tagihan</label>
                        <input type="text" value="{{ now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') }} WIB" disabled>
                        <small class="internal-field-help">Ditentukan otomatis saat tagihan berhasil dicatat.</small>
                    </div>
                @endif
                <div class="internal-field">
                    <label for="due-date">Tanggal jatuh tempo (opsional)</label>
                    <input id="due-date" name="due_date" type="date" value="{{ old('due_date', $invoice->due_date?->format('Y-m-d')) }}">
                    @error('due_date')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                @if ($invoice->exists)
                    @if ($invoice->source !== 'automatic' && $invoice->transactions->every(fn ($item) => $item->pivot->billed_amount === null))
                        <div class="internal-field">
                            <label for="official-invoice-amount">Total Invoice Resmi Vendor (Rp)</label>
                            <div class="internal-money-input"><span>Rp</span><input id="official-invoice-amount" name="official_invoice_amount" type="text" inputmode="decimal" value="{{ old('official_invoice_amount', $invoice->total_amount) }}" required></div>
                            <small class="internal-field-help">Perbarui sesuai nominal pada dokumen invoice vendor. Nilai ini tidak dibagi ke tiap transaksi.</small>
                            @error('official_invoice_amount')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                    @endif
                    <div class="internal-field">
                        <label for="invoice-status">Status administrasi</label>
                        <select id="invoice-status" name="status" required>
                            @foreach (['received' => 'Invoice diterima', 'under_review' => 'Menunggu pemeriksaan', 'awaiting_payment' => 'Menunggu pembayaran', 'cancelled' => 'Dibatalkan'] as $status => $label)
                                <option value="{{ $status }}" @selected(old('status', in_array($invoice->status, ['received', 'under_review', 'awaiting_payment', 'cancelled'], true) ? $invoice->status : 'received') === $status)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <small class="internal-field-help">Status lunas, pembayaran sebagian, diproses, atau terlambat dihitung dari riwayat pembayaran dan jatuh tempo.</small>
                        @error('status')<small class="internal-field-error">{{ $message }}</small>@enderror
                    </div>
                @endif
                <div class="internal-field internal-field-full">
                    <label for="administrative-note">Catatan administrasi</label>
                    <textarea id="administrative-note" name="administrative_note" rows="3" maxlength="2000">{{ old('administrative_note', $invoice->administrative_note) }}</textarea>
                    @error('administrative_note')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field internal-field-full">
                    <label for="invoice-document">{{ $invoice->exists ? 'Dokumen invoice asli vendor (opsional)' : 'Dokumen invoice asli vendor (wajib)' }}</label>
                    <input id="invoice-document" name="invoice_document" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" @required(! $invoice->exists)>
                    <small class="internal-field-help">PDF, JPG, JPEG, PNG, atau WEBP; maksimal 10 MB. Dokumen baru menjadi versi terbaru; versi sebelumnya tetap tersimpan.</small>
                    @error('invoice_document')<small class="internal-field-error">{{ $message }}</small>@enderror
                    @if ($invoice->exists && $invoice->documentVersions->isNotEmpty())
                        <div class="internal-payment-evidence-actions">
                            @foreach ($invoice->documentVersions->sortByDesc('version') as $documentVersion)
                                <span>Versi {{ $documentVersion->version }} · {{ $documentVersion->original_name }} · {{ $documentVersion->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                                <a class="internal-table-link" href="{{ route('vendor-invoices.documents.preview', [$invoice, $documentVersion]) }}" target="_blank" rel="noopener">Lihat</a>
                                <a class="internal-table-link" href="{{ route('vendor-invoices.documents.download', [$invoice, $documentVersion]) }}">Unduh</a>
                            @endforeach
                        </div>
                    @elseif ($invoice->exists)
                        <small class="internal-field-help">Belum ada dokumen invoice vendor yang diunggah.</small>
                    @endif
                </div>
            </div>

            @if (! $invoice->exists)
                <div class="internal-panel-heading internal-section-gap">
                    <div><span class="internal-eyebrow">LANGKAH 2 · RINCIAN TAGIHAN</span><h2>Pilih tarif dan pengangkutan</h2></div>
                </div>
                <div class="invoice-step-guide">
                    <strong>Kapan invoice dicatat?</strong>
                    <p>Mulai pencatatan ini setelah invoice atau surat tagihan benar-benar diterima dari vendor. Pengangkutan harus sudah selesai. Jika vendor menggabungkan beberapa pengangkutan dalam satu invoice, pilih semua transaksi terkait dari vendor yang sama.</p>
                    <p class="invoice-step-next">Menyimpan invoice belum berarti dibayar. Catat pembayaran secara terpisah setelah ada informasi pembayaran aktual dari proses keuangan perusahaan.</p>
                </div>
                <div class="internal-form-grid internal-section-gap">
                    <div class="internal-field internal-field-full">
                        <label for="official-invoice-amount">Total Invoice Resmi Vendor (Rp)</label>
                        <div class="internal-money-input"><span>Rp</span><input id="official-invoice-amount" name="official_invoice_amount" type="text" inputmode="decimal" placeholder="Contoh: 750.000" value="{{ old('official_invoice_amount') }}" required data-official-invoice-amount></div>
                        <small class="internal-field-help">Catat total yang tertera pada invoice resmi vendor. Nilai ini disimpan pada invoice gabungan; sistem tidak membaginya ke setiap transaksi.</small>
                        @error('official_invoice_amount')<small class="internal-field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="internal-field internal-field-full">
                        <label for="vendor-rate-id">Tarif vendor (nilai perhitungan referensi)</label>
                        <select id="vendor-rate-id" name="vendor_rate_id">
                            <option value="">Tarif belum dipilih</option>
                            @foreach (($availableVendorRates ?? collect()) as $vendorRate)
                                <option
                                    value="{{ $vendorRate->id }}"
                                    data-rate-value="{{ $vendorRate->rate }}"
                                    data-waste-type-id="{{ $vendorRate->waste_type_id }}"
                                    data-effective-from="{{ $vendorRate->effective_from->toDateString() }}"
                                    data-effective-to="{{ $vendorRate->effective_to?->toDateString() }}"
                                    @selected((string) old('vendor_rate_id') === (string) $vendorRate->id)
                                >
                                    {{ $vendorRate->wasteType?->name ?? 'Material tidak tercatat' }} · {{ $vendorRate->wasteType?->category ?? 'Klasifikasi tidak tercatat' }} · Rp{{ number_format((float) $vendorRate->rate, 0, ',', '.') }}/ton · berlaku {{ $vendorRate->effective_from->format('d/m/Y') }}{{ $vendorRate->effective_to ? ' s.d. '.$vendorRate->effective_to->format('d/m/Y') : '' }}
                                </option>
                            @endforeach
                        </select>
                        @if (($availableVendorRates ?? collect())->isEmpty())
                            <small class="internal-field-help">Belum ada tarif aktif yang cocok untuk vendor, material, klasifikasi, dan tanggal pengangkutan. Total tarif tidak dibuat otomatis.</small>
                        @else
                            <small class="internal-field-help">Nilai ini hanya pembanding berdasarkan Master Data dan Netto terverifikasi. Total invoice resmi tetap dicatat sesuai dokumen vendor.</small>
                        @endif
                        @error('vendor_rate_id')<small class="internal-field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <section class="invoice-step-guide" data-vendor-invoice-calculation-summary aria-live="polite">
                    <strong>Rincian Perhitungan Tarif</strong>
                    <p data-rate-calculation-status>Tarif belum dipilih. Perhitungan tarif tidak tersedia.</p>
                    <p>Tara: <span data-rate-tare>—</span> · Bruto: <span data-rate-gross>—</span> · Netto: <span data-rate-net>—</span></p>
                    <p>Konversi Netto: <span data-rate-conversion>—</span></p>
                    <p>Tarif jasa: <span data-rate-per-ton>—</span></p>
                    <p>Perhitungan: <span data-rate-formula>—</span></p>
                    <p>Total perhitungan tarif (referensi): <strong data-rate-total>—</strong></p>
                    <p>Total Invoice Resmi Vendor: <strong data-official-invoice-total>Belum diisi</strong></p>
                </section>
                <div class="internal-table-wrap">
                    <table class="internal-table">
                        <thead><tr><th>Pilih</th><th>Transaksi</th><th>Vendor</th><th>Material</th><th>Tara (kg)</th><th>Bruto (kg)</th><th>Netto (kg)</th><th>Tarif vendor per ton</th><th>Perhitungan tarif (referensi)</th><th>Status tagihan</th></tr></thead>
                        <tbody>
                            @forelse ($transactions as $candidate)
                                @php($selected = in_array($candidate->id, old('transaction_ids', [$transaction->id]), true) || in_array((string) $candidate->id, old('transaction_ids', [$transaction->id]), true))
                                @php($weighing = $candidate->currentWeighing)
                                <tr
                                    data-invoice-transaction
                                    data-waste-type-id="{{ $candidate->waste_type_id }}"
                                    data-scheduled-date="{{ $candidate->scheduled_at->timezone('Asia/Jakarta')->toDateString() }}"
                                    data-tare-weight="{{ $weighing?->tare_weight ?? '' }}"
                                    data-gross-weight="{{ $weighing?->gross_weight ?? '' }}"
                                    data-net-weight="{{ $weighing?->net_weight ?? '' }}"
                                >
                                    <td data-label="Pilih"><input type="checkbox" name="transaction_ids[]" value="{{ $candidate->id }}" @checked($selected) aria-label="Masukkan transaksi {{ $candidate->transaction_number }} ke invoice" data-invoice-transaction-toggle></td>
                                    <td data-label="Transaksi"><strong>{{ $candidate->transaction_number }}</strong><br><small>{{ $candidate->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB · {{ $candidate->vehicle->plate_number }}</small></td>
                                    <td data-label="Vendor">{{ $candidate->vendor->name }}</td>
                                    <td data-label="Material">{{ $candidate->wasteType->name }} · {{ $candidate->wasteType->category }}</td>
                                    <td data-label="Tara (kg)">{{ $weighing?->tare_weight !== null ? \App\Support\WeightFormatter::format($weighing->tare_weight).' kg' : 'Belum tersedia' }}</td>
                                    <td data-label="Bruto (kg)">{{ $weighing?->gross_weight !== null ? \App\Support\WeightFormatter::format($weighing->gross_weight).' kg' : 'Belum tersedia' }}</td>
                                    <td data-label="Netto (kg)">{{ $weighing?->net_weight !== null ? \App\Support\WeightFormatter::format($weighing->net_weight).' kg' : 'Belum tersedia' }}</td>
                                    <td data-label="Tarif vendor per ton"><span data-transaction-rate>Tarif belum dipilih</span></td>
                                    <td data-label="Perhitungan tarif (referensi)"><span data-transaction-calculation>Belum dihitung</span></td>
                                    <td data-label="Status tagihan">Disetujui · siap dicatat</td>
                                </tr>
                            @empty
                                <tr><td class="internal-table-empty" colspan="10">Tidak ada transaksi vendor yang tersedia untuk invoice baru.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @error('transaction_ids')<div class="internal-alert is-error">{{ $message }}</div>@enderror
            @else
                <div class="internal-reconciliation-note">
                    <strong>Sisa tagihan Rp {{ number_format((float) $invoice->outstanding_amount, 2, ',', '.') }}</strong>
                    <span>Total invoice Rp {{ number_format((float) $invoice->total_amount, 2, ',', '.') }} · Sudah dibayar Rp {{ number_format((float) $invoice->paid_amount, 2, ',', '.') }} · Status {{ $invoice->display_status }}. Sisa tagihan berkurang setelah pembayaran berhasil dicatat; pembayaran yang masih diproses belum dihitung sebagai lunas.</span>
                </div>
                <div class="internal-panel-heading internal-section-gap">
                    <div><span class="internal-eyebrow">RINCIAN INVOICE</span><h2>Transaksi terkait</h2></div>
                </div>
                <div class="invoice-step-guide">
                    <strong>Total invoice resmi dicatat pada invoice gabungan</strong>
                    <p>Nominal resmi tersimpan pada invoice vendor dan tidak dibagi otomatis ke tiap transaksi. Data alokasi yang sudah ada pada invoice historis tetap dapat dikoreksi melalui kontrol di bawah bila tersedia.</p>
                </div>
                <div class="internal-table-wrap">
                    <table class="internal-table">
                        <thead><tr><th>Transaksi</th><th>Biaya layanan historis (Rp)</th><th>Perhitungan tarif (referensi)</th><th>Alokasi invoice historis (Rp)</th></tr></thead>
                        <tbody>
                            @foreach ($invoice->transactions as $item)
                                <tr>
                                    <td data-label="Transaksi">{{ $item->transaction_number }}</td>
                                    <td data-label="Biaya layanan historis">{{ $item->pivot->service_cost !== null ? 'Rp '.number_format((float) $item->pivot->service_cost, 2, ',', '.') : '—' }}</td>
                                    <td data-label="Perhitungan tarif (referensi)">
                                        @if (isset($tariffCalculatedAmounts[$item->id]))
                                            @php($formattedTariffCalculation = number_format((float) $tariffCalculatedAmounts[$item->id], 2, ',', '.'))
                                            <strong>Rp{{ preg_replace('/,00$/', '', $formattedTariffCalculation) }}</strong>
                                            <small class="internal-field-help">{{ \App\Support\WeightFormatter::format($item->pivot->net_weight) }} kg ÷ 1.000 × Rp{{ number_format((float) $item->pivot->tariff_rate, 0, ',', '.') }}/ton</small>
                                        @else
                                            Belum tersedia
                                        @endif
                                    </td>
                                    <td data-label="Alokasi invoice historis">
                                        @if ($item->pivot->billed_amount !== null)
                                            <label class="sr-only" for="invoice-allocation-{{ $item->id }}">Koreksi alokasi historis untuk {{ $item->transaction_number }}</label>
                                            <div class="internal-money-input"><span>Rp</span><input id="invoice-allocation-{{ $item->id }}" name="allocations[{{ $item->id }}]" type="text" inputmode="decimal" placeholder="Contoh: 1.250.000,50" value="{{ old('allocations.'.$item->id, $item->pivot->billed_amount) }}" aria-describedby="invoice-allocation-help-{{ $item->id }}"></div>
                                            <small id="invoice-allocation-help-{{ $item->id }}" class="internal-field-help">Koreksi hanya untuk alokasi historis. Total tagihan resmi tetap tersimpan pada invoice.</small>
                                            @error('allocations.'.$item->id)<small class="internal-field-error">{{ $message }}</small>@enderror
                                        @else
                                            Tidak dialokasikan per transaksi
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @error('allocations')<div class="internal-alert is-error">{{ $message }}</div>@enderror
                <p class="invoice-step-next">Invoice ini mencatat tagihan vendor, bukan status penyelesaian pengangkutan. Tambahkan riwayat pembayaran hanya berdasarkan pembayaran yang benar-benar diproses atau dibayarkan.</p>
            @endif

            @if (! $invoice->exists)
                <p class="invoice-step-next"><strong>Langkah 3:</strong> periksa transaksi yang dipilih dan catat satu total invoice resmi dari dokumen vendor. Perhitungan tarif hanya menjadi nilai pembanding dan tidak dibagi ke tiap transaksi.</p>
            @endif
            <div class="internal-form-actions"><button class="internal-button" type="submit">{{ $invoice->exists ? 'Simpan perubahan' : 'Simpan invoice' }}</button></div>
        </form>
    </section>

    @if ($invoice->exists)
        @if ($invoice->source === 'automatic' && $invoice->vendor_confirmation_status === 'pending')
            <section class="internal-panel internal-section-gap">
                <span class="internal-eyebrow">KONFIRMASI TAGIHAN RESMI</span>
                <h2>Menunggu dokumen dan nomor invoice dari Vendor</h2>
                <p>Nilai yang ditampilkan berasal dari tarif vendor dan berat Netto. Konfirmasi hanya setelah surat tagihan atau invoice resmi Vendor diterima. Sistem tidak mengklaim penerbitan atas nama Vendor.</p>
                <form method="POST" enctype="multipart/form-data" action="{{ route('transactions.invoices.confirm-vendor', [$transaction, $invoice]) }}" data-async-internal-action="1">
                    @csrf
                    <div class="internal-form-grid">
                        <div class="internal-field">
                            <label for="vendor-confirmed-invoice-number">Nomor invoice resmi Vendor</label>
                            <input id="vendor-confirmed-invoice-number" name="invoice_number" type="text" maxlength="100" value="{{ old('invoice_number', $invoice->invoice_number) }}" required>
                            @error('invoice_number')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label>Tanggal tagihan</label>
                            <input type="text" value="{{ $invoice->invoice_date?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') ?? now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') }} WIB" disabled>
                            <small class="internal-field-help">Tanggal dicatat otomatis dan tidak diubah saat konfirmasi.</small>
                        </div>
                        <div class="internal-field internal-field-full">
                            <label for="vendor-confirmed-invoice-document">Dokumen invoice resmi dari Vendor (wajib)</label>
                            <input id="vendor-confirmed-invoice-document" name="invoice_document" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                            <small class="internal-field-help">PDF, JPG, JPEG, PNG, atau WEBP; maksimal 10 MB. Versi sebelumnya tetap tersimpan.</small>
                            @error('invoice_document')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field internal-field-full">
                            <label><input type="checkbox" name="confirm" value="1" required> Saya telah menerima dan memeriksa dokumen invoice resmi dari Vendor.</label>
                            @error('confirm')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                    </div>
                    <div class="internal-form-actions">
                        <button class="internal-button" type="submit">Konfirmasi tagihan Vendor</button>
                    </div>
                </form>
            </section>
        @endif
        @php($auditEventLabels = [
            'vendor_invoice.recorded' => 'Invoice dicatat',
            'vendor_invoice.updated' => 'Informasi invoice dikoreksi',
            'vendor_invoice.document_uploaded' => 'Dokumen invoice diunggah',
            'vendor_invoice.vendor_confirmed' => 'Tagihan vendor dikonfirmasi',
            'vendor_invoice.payment_recorded' => 'Pembayaran dicatat',
            'vendor_invoice.payment_status_updated' => 'Pembayaran dikoreksi',
            'vendor_invoice.xendit_payout_started' => 'Instruksi transfer dikirim',
            'vendor_invoice.xendit_payout_accepted' => 'Instruksi transfer diterima',
            'vendor_invoice.xendit_payout_uncertain' => 'Status transfer perlu diperiksa',
            'vendor_invoice.xendit_payout_rejected' => 'Transfer ditolak',
            'vendor_invoice.xendit_payout_status_updated' => 'Status transfer diperbarui',
            'vendor_invoice.xendit_receipt_generated' => 'Bukti transfer otomatis dibuat',
        ])
        @php($auditFields = [
            'invoice_number' => 'Nomor invoice',
            'invoice_date' => 'Tanggal invoice',
            'due_date' => 'Jatuh tempo',
            'total_amount' => 'Total tagihan',
            'amount' => 'Jumlah pembayaran',
            'status' => 'Status',
            'paid_at' => 'Tanggal pembayaran',
            'payment_reference' => 'Referensi pembayaran',
            'administrative_note' => 'Catatan administrasi',
            'provider_status' => 'Status transfer',
            'provider_reference' => 'Referensi transfer',
            'provider_failure_code' => 'Kode kegagalan',
            'evidence_version' => 'Versi bukti',
            'evidence_sha256' => 'Hash SHA-256 bukti',
        ])
        @php($auditStatusLabels = [
            'received' => 'Invoice diterima',
            'under_review' => 'Menunggu pemeriksaan',
            'awaiting_payment' => 'Menunggu pembayaran',
            'processing' => 'Diproses',
            'paid' => 'Dibayar',
            'failed' => 'Gagal/tertunda',
            'cancelled' => 'Dibatalkan',
        ])
        <dialog class="internal-modal internal-history-modal" id="invoice-change-history-dialog" aria-labelledby="invoice-change-history-title">
            <div class="internal-modal-shell">
                <div class="internal-modal-heading">
                    <div><span class="internal-eyebrow">JEJAK PERUBAHAN</span><h2 id="invoice-change-history-title">Riwayat invoice dan pembayaran</h2></div>
                    <button class="internal-modal-close" type="button" aria-label="Tutup riwayat" data-close-dialog>&times;</button>
                </div>
                <p class="internal-modal-description">Catatan lama dan baru, waktu, pengguna, serta alasan perubahan ditampilkan dari audit log. Bukti yang sudah tersimpan tidak ditimpa.</p>
                <div class="internal-history-list">
                    @forelse ($auditHistory as $historyEntry)
                        @php($properties = is_array($historyEntry->properties) ? $historyEntry->properties : [])
                        @php($beforeValues = data_get($properties, 'before', []))
                        @php($afterValues = data_get($properties, 'after', []))
                        @php($currentValues = $afterValues !== [] ? $afterValues : $properties)
                        @php($historyPayment = $invoice->payments->firstWhere('id', $historyEntry->subject_id))
                        @php($subjectLabel = $historyPayment ? 'Pembayaran #'.$historyPayment->id : 'Invoice')
                        <article class="internal-history-item">
                            <strong>{{ $auditEventLabels[$historyEntry->event] ?? str_replace(['.', '_'], ' ', $historyEntry->event) }}</strong>
                            <span>{{ $subjectLabel }} · {{ $historyEntry->user?->name ?? 'Sistem' }} · {{ $historyEntry->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i:s') }} WIB</span>
                            <dl class="internal-audit-change-list">
                                @foreach ($auditFields as $auditField => $auditLabel)
                                    @php($hasBeforeValue = is_array($beforeValues) && array_key_exists($auditField, $beforeValues))
                                    @php($hasCurrentValue = is_array($currentValues) && array_key_exists($auditField, $currentValues))
                                    @if ($hasBeforeValue || $hasCurrentValue)
                                        <div>
                                            <dt>{{ $auditLabel }}</dt>
                                            <dd>
                                                @if ($auditField === 'status')
                                                    @if ($hasBeforeValue){{ $auditStatusLabels[$beforeValues[$auditField]] ?? $beforeValues[$auditField] }} → @else Dicatat: @endif
                                                    {{ $auditStatusLabels[$currentValues[$auditField] ?? ''] ?? ($currentValues[$auditField] ?? '—') }}
                                                @elseif (in_array($auditField, ['amount', 'total_amount'], true))
                                                    @if ($hasBeforeValue)Rp {{ number_format((float) $beforeValues[$auditField], 2, ',', '.') }} → @else Dicatat: @endif
                                                    Rp {{ number_format((float) ($currentValues[$auditField] ?? 0), 2, ',', '.') }}
                                                @else
                                                    @if ($hasBeforeValue){{ $beforeValues[$auditField] ?: '—' }} → @else Dicatat: @endif
                                                    {{ $currentValues[$auditField] ?? '—' }}
                                                @endif
                                            </dd>
                                        </div>
                                    @endif
                                @endforeach
                            </dl>
                            @php($allocationBefore = data_get($properties, 'allocations.before', []))
                            @php($allocationAfter = data_get($properties, 'allocations.after', []))
                            @if (is_array($allocationAfter) && $allocationAfter !== [])
                                <details class="internal-log-details">
                                    <summary>Lihat perubahan alokasi</summary>
                                    <div class="internal-audit-allocation-list">
                                        @foreach ($allocationAfter as $transactionId => $amount)
                                            @php($previousAmount = is_array($allocationBefore) ? ($allocationBefore[$transactionId] ?? null) : null)
                                            <span>{{ $invoice->transactions->firstWhere('id', (int) $transactionId)?->transaction_number ?? 'Transaksi #'.$transactionId }} · {{ $previousAmount !== null ? 'Rp '.number_format((float) $previousAmount, 2, ',', '.').' → ' : 'Dicatat: ' }}Rp {{ number_format((float) $amount, 2, ',', '.') }}</span>
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                            @if ($historyEntry->reason)
                                <p>Alasan/catatan: {{ $historyEntry->reason }}</p>
                            @endif
                        </article>
                    @empty
                        <div class="internal-empty"><strong>Belum ada riwayat perubahan.</strong><span>Perubahan invoice dan pembayaran berikutnya akan tercatat di sini.</span></div>
                    @endforelse
                </div>
            </div>
        </dialog>
        @php($canAddManualPayment = $invoice->status !== 'cancelled' && $invoice->outstanding_amount !== null && (float) $invoice->outstanding_amount > 0)
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading internal-payment-history-heading">
                <div><span class="internal-eyebrow">RIWAYAT PEMBAYARAN</span><h2>Pembayaran vendor</h2></div>
                @if ($canAddManualPayment)
                    <button class="internal-button" type="button" data-open-dialog="manual-payment-create-dialog">Catat pembayaran</button>
                @endif
            </div>
            <p class="internal-field-help">Pembayaran manual dicatat setelah transfer dilakukan di luar aplikasi. Untuk mengirim transfer dari sistem, gunakan bagian “Transfer ke vendor”. Status transfer dari sistem diperbarui otomatis.</p>
            <div class="internal-table-wrap">
                @if (($xenditStatusSyncErrors ?? []) !== [])
                    <p class="internal-field-error">Status transfer belum dapat disegarkan otomatis: {{ implode(' ', $xenditStatusSyncErrors) }}</p>
                @endif
                <table class="internal-table internal-payment-history-table">
                    <thead><tr><th>Tanggal dicatat</th><th>Jumlah</th><th>Status</th><th>Referensi</th><th>Tanggal bayar</th><th>Bukti / status transfer</th><th>Dicatat oleh</th></tr></thead>
                    <tbody>
                        @forelse ($invoice->payments as $payment)
                            <tr>
                                <td data-label="Tanggal dicatat">{{ $payment->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                <td data-label="Jumlah">Rp {{ number_format((float) $payment->amount, 2, ',', '.') }}</td>
                                <td data-label="Status">
                                    <span @class([
                                        'internal-status-pill',
                                        'is-processing' => $payment->status === 'processing',
                                        'is-paid' => $payment->status === 'paid',
                                        'is-failed' => $payment->status === 'failed',
                                    ])>{{ ['processing' => 'Diproses', 'paid' => 'Dibayar', 'failed' => 'Gagal/tertunda'][$payment->status] }}</span>
                                    @if ($payment->payment_provider === 'xendit')
                                        <br><small>Transfer melalui sistem · {{ $payment->provider_status ?: 'status belum tersedia' }}</small>
                                    @else
                                        <br><small>Transfer manual</small>
                                    @endif
                                    @if ($payment->vendorBankAccount)
                                        @php($paymentAccountNumber = $payment->vendorBankAccount->accountNumberData())
                                        <br><small>{{ $vendorBankOptions[$payment->vendorBankAccount->bank_code] ?? 'Bank tujuan lama' }} ·
                                            @if ($paymentAccountNumber['status'] === 'unreadable')
                                                tidak dapat dibaca · perlu diperbarui
                                            @elseif ($paymentAccountNumber['value'] !== null)
                                                •••• {{ substr($paymentAccountNumber['value'], -4) }}
                                            @else
                                                —
                                            @endif
                                        </small>
                                    @endif
                                    @if ($payment->payment_provider === 'xendit'
                                        && $payment->approval_status === 'awaiting_approval'
                                        && auth()->user()->role->value === 'supervisor'
                                        && auth()->user()->hasPermission('verification.approve'))
                                        <form method="POST" action="{{ route('vendor-invoices.payments.xendit-approve', [$invoice, $payment]) }}" class="internal-inline-verify" data-confirm="Setujui permintaan transfer ini lalu kirim instruksi ke Xendit?">
                                            @csrf
                                            <button class="internal-button" type="submit">Setujui & kirim ke Xendit</button>
                                        </form>
                                    @elseif ($payment->payment_provider === 'xendit' && $payment->approval_status === 'awaiting_approval')
                                        <br><small>Menunggu persetujuan Supervisor; instruksi belum dikirim.</small>
                                    @endif
                                </td>
                                <td data-label="Referensi">
                                    @if ($payment->payment_provider === 'xendit')
                                        Referensi transfer · {{ $payment->provider_reference ?: 'belum tersedia' }}<br><small>Referensi pembayaran: {{ $payment->payment_reference }}</small>
                                    @else
                                        {{ $payment->payment_reference ?: '—' }}
                                    @endif
                                    @if ($payment->administrative_note)<br><small>{{ $payment->administrative_note }}</small>@endif
                                </td>
                                <td data-label="Tanggal bayar">{{ $payment->paid_at?->format('d M Y') ?: '—' }}</td>
                                <td data-label="Bukti">
                                    @if ($payment->evidence_path)
                                        <div class="internal-payment-evidence-actions">
                                            <a class="internal-table-link" href="{{ route('vendor-invoices.payments.evidence.preview', [$invoice, $payment]) }}" target="_blank" rel="noopener">Lihat bukti</a>
                                            <a class="internal-table-link" href="{{ route('vendor-invoices.payments.evidence', [$invoice, $payment]) }}">Unduh</a>
                                        </div>
                                        <small>{{ $payment->payment_provider === 'xendit' ? 'Bukti konfirmasi otomatis dari Xendit' : 'Bukti pembayaran yang diunggah' }} · Versi {{ $payment->evidence_version ?: 1 }} · SHA-256 <code>{{ $payment->evidence_sha256 ?: 'belum tersedia untuk berkas lama' }}</code></small>
                                    @elseif ($payment->payment_provider === 'xendit')
                                        Menunggu konfirmasi final Xendit (SUCCEEDED). Status saat ini: {{ $payment->provider_status ?: 'belum diketahui' }}
                                    @else
                                        —
                                    @endif
                                    @if ($payment->payment_provider === 'xendit' && $payment->status === 'processing' && $payment->provider_reference)
                                        <form method="POST" action="{{ route('vendor-invoices.payments.xendit-refresh', [$invoice, $payment]) }}" class="internal-inline-verify">
                                            @csrf
                                            <button class="internal-button internal-button-secondary" type="submit">Perbarui status</button>
                                        </form>
                                    @endif
                                    @if ($payment->payment_provider !== 'xendit' && $invoice->status !== 'cancelled')
                                        <button class="internal-table-link" type="button" aria-label="Edit pembayaran manual {{ $payment->id }}" data-open-dialog="manual-payment-edit-dialog-{{ $payment->id }}">Edit</button>
                                    @endif
                                </td>
                                <td data-label="Dicatat oleh">{{ $payment->recorder->name }}</td>
                            </tr>
                        @empty
                            <tr><td class="internal-table-empty" colspan="7">Belum ada riwayat pembayaran.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($canAddManualPayment || (old('_payment_action') === 'create' && $errors->any()))
                <dialog class="internal-modal internal-payment-modal" id="manual-payment-create-dialog" aria-labelledby="manual-payment-create-title" @if (old('_payment_action') === 'create' && $errors->any()) data-open-on-load @endif>
                    <div class="internal-modal-shell">
                        <div class="internal-modal-heading">
                            <div><span class="internal-eyebrow">PEMBAYARAN MANUAL</span><h2 id="manual-payment-create-title">Catat pembayaran</h2></div>
                            <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>&times;</button>
                        </div>
                        <p class="internal-modal-description">Gunakan formulir ini untuk mencatat pembayaran yang sudah dilakukan di luar aplikasi. Untuk mengirim transfer dari sistem, gunakan bagian “Transfer ke vendor”.</p>
                        <form method="POST" action="{{ route('vendor-invoices.payments.store', $invoice) }}" enctype="multipart/form-data" data-async-internal-action="1">
                            @csrf
                            <input type="hidden" name="_payment_action" value="create">
                            <div class="internal-form-grid">
                                <div class="internal-field">
                                    <label for="manual-payment-amount">Jumlah yang dibayarkan (Rp)</label>
                                    <input id="manual-payment-amount" name="amount" type="text" inputmode="decimal" placeholder="Contoh: 100000 atau 100.000" value="{{ old('_payment_action') === 'create' ? old('amount', $invoice->outstanding_amount) : $invoice->outstanding_amount }}" required>
                                    <small class="internal-field-help">Sisa tagihan Rp {{ number_format((float) $invoice->outstanding_amount, 2, ',', '.') }}. Boleh membayar sebagian, tidak melebihi sisa tagihan.</small>
                                    @error('amount')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="internal-field">
                                    <label for="manual-payment-status">Status pencatatan</label>
                                    <select id="manual-payment-status" name="status" required>
                                        <option value="processing" @selected(old('_payment_action') === 'create' ? old('status', 'processing') === 'processing' : true)>Pembayaran diproses</option>
                                        <option value="paid" @selected(old('_payment_action') === 'create' && old('status') === 'paid')>Sudah dibayar</option>
                                        <option value="failed" @selected(old('_payment_action') === 'create' && old('status') === 'failed')>Gagal atau tertunda</option>
                                    </select>
                                    <small class="internal-field-help">Pilih “Sudah dibayar” hanya setelah transfer berhasil.</small>
                                    @error('status')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="internal-field">
                                    <label for="manual-payment-reference">Referensi pembayaran</label>
                                    <input id="manual-payment-reference" name="payment_reference" type="text" maxlength="120" value="{{ old('_payment_action') === 'create' ? old('payment_reference') : '' }}">
                                    @error('payment_reference')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="internal-field">
                                    <label for="manual-payment-paid-at">Tanggal pembayaran aktual</label>
                                    <input id="manual-payment-paid-at" name="paid_at" type="date" value="{{ old('_payment_action') === 'create' ? old('paid_at') : '' }}">
                                    <small class="internal-field-help">Wajib jika statusnya “Sudah dibayar”.</small>
                                    @error('paid_at')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="internal-field">
                                    <label for="manual-payment-evidence">Bukti pembayaran (wajib)</label>
                                    <input id="manual-payment-evidence" name="evidence" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                                    <small class="internal-field-help">PDF, JPG, JPEG, PNG, atau WEBP; maksimal 10 MB.</small>
                                    @error('evidence')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="internal-field internal-field-full">
                                    <label for="manual-payment-note">Catatan atau alasan gagal/tertunda</label>
                                    <textarea id="manual-payment-note" name="administrative_note" rows="3" maxlength="2000">{{ old('_payment_action') === 'create' ? old('administrative_note') : '' }}</textarea>
                                    <small class="internal-field-help">Wajib diisi jika statusnya gagal atau tertunda.</small>
                                    @error('administrative_note')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                            </div>
                            <div class="internal-modal-actions">
                                <button class="internal-button" type="submit">Catat pembayaran</button>
                                <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                            </div>
                        </form>
                    </div>
                </dialog>
            @endif

            @foreach ($invoice->payments->filter(fn ($payment) => $payment->payment_provider !== 'xendit') as $payment)
                @php($restorePaymentInput = old('_payment_action') === 'edit' && (string) old('_payment_id') === (string) $payment->id)
                @if ($invoice->status !== 'cancelled')
                    <dialog class="internal-modal internal-payment-modal" id="manual-payment-edit-dialog-{{ $payment->id }}" aria-labelledby="manual-payment-edit-title-{{ $payment->id }}" @if ($restorePaymentInput && $errors->any()) data-open-on-load @endif>
                        <div class="internal-modal-shell">
                            <div class="internal-modal-heading">
                                <div><span class="internal-eyebrow">RIWAYAT PEMBAYARAN MANUAL</span><h2 id="manual-payment-edit-title-{{ $payment->id }}">Edit pembayaran</h2></div>
                                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>&times;</button>
                            </div>
                            <p class="internal-modal-description">Perubahan nominal atau status akan memengaruhi ringkasan pembayaran invoice dan dicatat di riwayat. Status transfer yang dikirim dari sistem diperbarui otomatis dan tidak dapat diubah di sini.</p>
                            <form method="POST" action="{{ route('vendor-invoices.payments.update', [$invoice, $payment]) }}" enctype="multipart/form-data" data-async-internal-action="1">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="_payment_action" value="edit">
                                <input type="hidden" name="_payment_id" value="{{ $payment->id }}">
                                <div class="internal-form-grid">
                                    <div class="internal-field">
                                        <label for="manual-payment-edit-amount-{{ $payment->id }}">Jumlah pembayaran (Rp)</label>
                                        <input id="manual-payment-edit-amount-{{ $payment->id }}" name="amount" type="text" inputmode="decimal" value="{{ $restorePaymentInput ? old('amount', $payment->amount) : $payment->amount }}" required>
                                        @error('amount')<small class="internal-field-error">{{ $message }}</small>@enderror
                                    </div>
                                    <div class="internal-field">
                                        <label for="manual-payment-edit-status-{{ $payment->id }}">Status pencatatan</label>
                                        @php($editPaymentStatus = $restorePaymentInput ? old('status', $payment->status) : $payment->status)
                                        <select id="manual-payment-edit-status-{{ $payment->id }}" name="status" required>
                                            <option value="processing" @selected($editPaymentStatus === 'processing')>Pembayaran diproses</option>
                                            <option value="paid" @selected($editPaymentStatus === 'paid')>Sudah dibayar</option>
                                            <option value="failed" @selected($editPaymentStatus === 'failed')>Gagal atau tertunda</option>
                                        </select>
                                        @error('status')<small class="internal-field-error">{{ $message }}</small>@enderror
                                    </div>
                                    <div class="internal-field">
                                        <label for="manual-payment-edit-reference-{{ $payment->id }}">Referensi pembayaran</label>
                                        <input id="manual-payment-edit-reference-{{ $payment->id }}" name="payment_reference" type="text" maxlength="120" value="{{ $restorePaymentInput ? old('payment_reference', $payment->payment_reference) : $payment->payment_reference }}">
                                        @error('payment_reference')<small class="internal-field-error">{{ $message }}</small>@enderror
                                    </div>
                                    <div class="internal-field">
                                        <label for="manual-payment-edit-paid-at-{{ $payment->id }}">Tanggal pembayaran aktual</label>
                                        <input id="manual-payment-edit-paid-at-{{ $payment->id }}" name="paid_at" type="date" value="{{ $restorePaymentInput ? old('paid_at', $payment->paid_at?->format('Y-m-d')) : $payment->paid_at?->format('Y-m-d') }}">
                                        <small class="internal-field-help">Wajib jika statusnya “Sudah dibayar”.</small>
                                        @error('paid_at')<small class="internal-field-error">{{ $message }}</small>@enderror
                                    </div>
                                    <div class="internal-field">
                                        @if ($payment->evidence_path)
                                            <span class="internal-payment-evidence-label">Bukti pembayaran</span>
                                            <a class="internal-table-link" href="{{ route('vendor-invoices.payments.evidence', [$invoice, $payment]) }}">Unduh bukti yang tersimpan</a>
                                            <small class="internal-field-help">Bukti yang sudah tersimpan tidak dapat ditimpa.</small>
                                        @else
                                            <label for="manual-payment-edit-evidence-{{ $payment->id }}">Bukti pembayaran (wajib)</label>
                                            <input id="manual-payment-edit-evidence-{{ $payment->id }}" name="evidence" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                                            @error('evidence')<small class="internal-field-error">{{ $message }}</small>@enderror
                                        @endif
                                    </div>
                                    <div class="internal-field internal-field-full">
                                        <label for="manual-payment-edit-note-{{ $payment->id }}">Catatan atau alasan gagal/tertunda</label>
                                        <textarea id="manual-payment-edit-note-{{ $payment->id }}" name="administrative_note" rows="3" maxlength="2000">{{ $restorePaymentInput ? old('administrative_note', $payment->administrative_note) : $payment->administrative_note }}</textarea>
                                        <small class="internal-field-help">Wajib diisi jika statusnya gagal atau tertunda.</small>
                                        @error('administrative_note')<small class="internal-field-error">{{ $message }}</small>@enderror
                                    </div>
                                </div>
                                <div class="internal-modal-actions">
                                    <button class="internal-button" type="submit">{{ $payment->status === 'processing' ? 'Simpan hasil pembayaran' : 'Simpan perubahan pembayaran' }}</button>
                                    <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                                </div>
                            </form>
                        </div>
                    </dialog>
                @endif
            @endforeach
        </section>

        @include('petugas_operasional.invoices.partials.xendit-payout-form')
    @endif
@endsection

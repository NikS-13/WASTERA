@extends('layouts.workspace')

@section('title', 'Transaksi '.$transaction->transaction_number)
@section('breadcrumb', 'PENGANGKUTAN / '.$transaction->transaction_number)

@section('content')
    @php($transportSnapshot = $transaction->document_snapshot ?? [])
    @php($originSnapshot = $transportSnapshot['origin'] ?? [])
    @php($destinationSnapshot = $transportSnapshot['destination'] ?? [])
    @php($warehouseSnapshot = $transportSnapshot['warehouse'] ?? null)
    @if (session('document_generation_failures'))
        <div class="internal-alert internal-alert-warning" role="status">
            PDF belum tersedia untuk: {{ collect(session('document_generation_failures'))->map(fn ($type) => $type === 'iml' ? 'IML' : 'Surat Jalan')->join(', ') }}.
            Gunakan tindakan pembuatan ulang pada bagian dokumen.
        </div>
    @endif
    @error('generated_document')
        <div class="internal-alert internal-alert-warning" role="alert">{{ $message }}</div>
    @enderror
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">DETAIL PENGANGKUTAN</span><h1>{{ $transaction->transaction_number }}</h1><p>{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB · <span @class([
            'internal-status-pill',
            'is-completed' => in_array($transaction->status, [\App\Enums\TransactionStatus::Completed, \App\Enums\TransactionStatus::Approved], true),
            'is-scheduled' => $transaction->status === \App\Enums\TransactionStatus::Scheduled,
            'is-progress' => in_array($transaction->status, [\App\Enums\TransactionStatus::InTransit, \App\Enums\TransactionStatus::AwaitingWeighing, \App\Enums\TransactionStatus::AwaitingTareVerification, \App\Enums\TransactionStatus::AwaitingLoading, \App\Enums\TransactionStatus::AwaitingGrossWeighing, \App\Enums\TransactionStatus::AwaitingGrossVerification, \App\Enums\TransactionStatus::AwaitingAdministration], true),
            'is-revision' => in_array($transaction->status, [\App\Enums\TransactionStatus::RevisionRequired, \App\Enums\TransactionStatus::SupervisorRejected, \App\Enums\TransactionStatus::ReverificationRequired], true),
            'is-cancelled' => in_array($transaction->status, [\App\Enums\TransactionStatus::Rejected, \App\Enums\TransactionStatus::Cancelled], true),
            'is-approval' => in_array($transaction->status, [\App\Enums\TransactionStatus::AwaitingApproval, \App\Enums\TransactionStatus::ReverificationRequired], true),
        ])>{{ $transaction->status->label() }}</span></p></div>
        @if (auth()->user()->hasPermission('transactions.view'))
            <a class="internal-button internal-button-secondary" href="{{ route('transactions.index') }}">Kembali ke daftar</a>
        @endif
    </div>

    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">STATUS PENIMBANGAN</span><h2>{{ \App\Support\WeighingStatus::label($transaction) }}</h2></div></div>
        <p class="internal-field-help">{{ \App\Support\WeighingStatus::nextAction($transaction) }}</p>
        @if ($transaction->status === \App\Enums\TransactionStatus::SupervisorRejected)
            <div class="internal-alert is-warning"><strong>Alasan penolakan atau perbaikan</strong><p>Periksa riwayat keputusan Supervisor pada bagian Persetujuan dan koreksi, lalu perbaiki data yang ditolak.</p></div>
        @endif
    </section>

    <section class="internal-panel">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">RINGKASAN TRANSAKSI</span><h2>Informasi pengangkutan</h2></div></div>
        <p class="internal-field-help">Nilai berat menggunakan kilogram (Kg). Data historis dipertahankan tanpa konversi.</p>
        <dl class="internal-detail-grid">
            <div><dt>Vendor</dt><dd>{{ $transaction->vendor->name }}</dd></div>
            <div><dt>Kendaraan</dt><dd>{{ $transaction->vehicle->plate_number }}{{ $transaction->vehicle->vehicle_type ? ' · '.$transaction->vehicle->vehicle_type : '' }}</dd></div>
            <div><dt>Nama Barang</dt><dd>{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</dd></div>
            <div><dt>Nomor IML</dt><dd>{{ $transaction->iml_number ?: 'Belum dicatat' }}</dd></div>
            <div><dt>Kedatangan kendaraan</dt><dd>{{ $transaction->arrived_at ? $transaction->arrived_at->timezone('Asia/Jakarta')->format('d M Y, H:i') : 'Belum dicatat' }}@if ($transaction->arrived_at)<br><small>Dicatat oleh {{ $transaction->arrivalRecorder?->name ?? 'pengguna yang tidak lagi tersedia' }} · @if ($transaction->arrival_delay_minutes > 0) terlambat {{ intdiv($transaction->arrival_delay_minutes, 60) }} jam {{ $transaction->arrival_delay_minutes % 60 }} menit @else tepat waktu atau lebih awal @endif</small>@endif</dd></div>
            <div><dt>Tonase dokumen (Kg)</dt><dd>{{ $transaction->document_tonnage !== null ? \App\Support\WeightFormatter::format($transaction->document_tonnage) : 'Belum dicatat' }}</dd></div>
            <div><dt>Lokasi Asal</dt><dd>{{ $originSnapshot['company_name'] ?? $transaction->origin->company?->name ?? '—' }}</dd></div>
            <div><dt>Alamat Lengkap</dt><dd>{{ $originSnapshot['address'] ?? $transaction->origin->address ?? '—' }}</dd></div>
            <div><dt>Gudang</dt><dd>{{ $warehouseSnapshot['name'] ?? 'Tanpa gudang' }}</dd></div>
            <div><dt>Lokasi Tujuan</dt><dd>{{ $destinationSnapshot['company_name'] ?? $transaction->destination->company?->name ?? '—' }}</dd></div>
            <div><dt>Alamat tujuan</dt><dd>{{ $destinationSnapshot['address'] ?? $transaction->destination->address }}</dd></div>
            <div><dt>Dibuat oleh</dt><dd>{{ $transaction->creator->name }}</dd></div>
            <div><dt>Catatan</dt><dd>{{ $transaction->notes ?: '—' }}</dd></div>
        </dl>
    </section>

    @if (auth()->user()->hasPermission('documents.download'))
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">DOKUMEN OTOMATIS</span><h2>IML dan Surat Jalan</h2></div></div>
            <p class="internal-field-help">Pilih dokumen untuk membukanya di penampil PDF. Cetak dan unduh tersedia pada toolbar penampil PDF. QR transaksi hanya dicetak pada IML.</p>
            <div class="internal-action-toolbar">
                @if ($generatedDocuments['iml'])
                    <a class="internal-button internal-button-secondary" href="{{ route('transactions.documents.generated', [$transaction, 'iml'], false) }}" target="_blank" rel="noopener">Lihat IML</a>
                @else
                    <span class="internal-status-pill is-inactive">IML belum tersedia</span>
                @endif
                @if ($generatedDocuments['surat-jalan'])
                    <a class="internal-button internal-button-secondary" href="{{ route('transactions.documents.generated', [$transaction, 'surat-jalan'], false) }}" target="_blank" rel="noopener">Lihat Surat Jalan</a>
                @else
                    <span class="internal-status-pill is-inactive">Surat Jalan belum tersedia</span>
                @endif
                @if (auth()->user()->hasPermission('transport.update') && ! $generatedDocuments['iml'])
                    <form method="POST" action="{{ route('transactions.documents.generated.regenerate', [$transaction, 'iml']) }}">
                        @csrf
                        <button class="internal-button internal-button-secondary" type="submit">Buat ulang PDF IML</button>
                    </form>
                @endif
                @if (auth()->user()->hasPermission('transport.update') && ! $generatedDocuments['surat-jalan'])
                    <form method="POST" action="{{ route('transactions.documents.generated.regenerate', [$transaction, 'surat-jalan']) }}">
                        @csrf
                        <button class="internal-button internal-button-secondary" type="submit">Buat ulang PDF Surat Jalan</button>
                    </form>
                @endif
                @if (auth()->user()->hasPermission('weighing.access') || auth()->user()->hasPermission('weighing.record') || auth()->user()->hasPermission('transport.submit'))
                    <a class="internal-button" href="{{ route('qr-scan.index', [], false) }}">Buka pemindai QR</a>
                @endif
            </div>
        </section>
    @endif

    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">RIWAYAT JADWAL</span><h2>Perubahan waktu rencana</h2></div></div>
        <div class="internal-history-list">
            @forelse ($scheduleHistory as $event)
                <article class="internal-history-item">
                    <strong>{{ \Illuminate\Support\Carbon::parse(data_get($event->properties, 'before.scheduled_at'))->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB → {{ \Illuminate\Support\Carbon::parse(data_get($event->properties, 'after.scheduled_at'))->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</strong>
                    <span>{{ $event->user?->name ?? 'Pengguna tidak lagi tersedia' }} · {{ $event->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                    <p>Alasan: {{ $event->reason ?: 'Tidak tercatat' }}</p>
                </article>
            @empty
                <div class="internal-empty"><strong>Belum ada perubahan jadwal.</strong><span>Jadwal awal tercatat {{ $transaction->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB.</span></div>
            @endforelse
        </div>
    </section>

    @include('workspace.transactions.partials.progress-timeline')

    @if (auth()->user()->hasPermission('transport.update') || auth()->user()->hasPermission('transport.submit') || auth()->user()->hasPermission('documents.manage') || auth()->user()->hasPermission('invoices.manage'))
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">TINDAKAN OPERASIONAL</span><h2>Kelola tahap pengangkutan</h2></div></div>
            <div class="internal-action-toolbar transaction-operational-toolbar">
                @if (auth()->user()->hasPermission('transport.update') && $transaction->isEditableByOperational())
                    <a class="internal-button internal-button-secondary" href="{{ route('transactions.edit', $transaction) }}" data-open-internal-form data-modal-title="Edit jadwal {{ $transaction->transaction_number }}">Edit data jadwal</a>
                @endif
                @if (auth()->user()->hasPermission('transport.update') && $transaction->status === \App\Enums\TransactionStatus::Scheduled)
                    @if ($hasWaybill)
                        <form method="POST" action="{{ route('transactions.in-transit', $transaction) }}" data-confirm="Tandai pengangkutan sedang dalam perjalanan?">
                            @csrf @method('PATCH')<button class="internal-button" type="submit">Tandai dalam perjalanan</button>
                        </form>
                    @else
                        <div class="internal-action-blocked">
                            <button class="internal-button" type="button" disabled>Tandai dalam perjalanan</button>
                            <span>PDF Surat Jalan sistem belum tersedia. Dokumen tidak perlu diunggah ulang.</span>
                            @if (auth()->user()->hasPermission('transport.update'))
                                <form method="POST" action="{{ route('transactions.documents.generated.regenerate', [$transaction, 'surat-jalan']) }}">
                                    @csrf
                                    <button class="internal-button internal-button-secondary" type="submit">Buat ulang PDF Surat Jalan</button>
                                </form>
                            @endif
                        </div>
                    @endif
                @endif
                @if (auth()->user()->hasPermission('transport.submit') && $transaction->status === \App\Enums\TransactionStatus::InTransit)
                    <form class="internal-correction-form transaction-arrival-form" method="POST" action="{{ route('transactions.send-to-weighing', $transaction) }}" data-confirm="Catat waktu kedatangan aktual yang diisi dan kirim transaksi ke antrean Petugas Timbang?">
                        @csrf @method('PATCH')
                        <label for="actual-arrival-at">Waktu kedatangan aktual (WIB)</label>
                        <input
                            id="actual-arrival-at"
                            name="arrived_at"
                            type="datetime-local"
                            value="{{ old('arrived_at', now('Asia/Jakarta')->format('Y-m-d\TH:i')) }}"
                            aria-describedby="actual-arrival-help"
                            required
                        >
                        <small id="actual-arrival-help" class="internal-field-help">Masukkan waktu kendaraan benar-benar tiba. Keterlambatan dihitung otomatis dari jadwal. Waktu pencatatan dan petugas tetap tersimpan di riwayat.</small>
                        @error('arrived_at')<small class="internal-validation-error">{{ $message }}</small>@enderror
                        <button class="internal-button" type="submit">Catat kedatangan &amp; kirim untuk penimbangan</button>
                    </form>
                @endif
                @if (auth()->user()->hasPermission('transport.update') && $transaction->status === \App\Enums\TransactionStatus::AwaitingLoading && $transaction->currentWeighing?->tare_verified_at !== null)
                    <form method="POST" action="{{ route('transactions.loading-complete', $transaction) }}" data-confirm="Tandai pemuatan limbah pada transaksi ini telah selesai?">
                        @csrf @method('PATCH')<button class="internal-button" type="submit">Tandai pemuatan selesai</button>
                    </form>
                @endif
                @if (auth()->user()->hasPermission('documents.manage') && ! in_array($transaction->status, [\App\Enums\TransactionStatus::Approved, \App\Enums\TransactionStatus::Rejected, \App\Enums\TransactionStatus::Cancelled], true))
                    <div class="transaction-action-card">
                        <strong>Dokumen pendukung</strong>
                        <a class="internal-button internal-button-secondary" href="{{ route('transactions.documents.create', $transaction) }}" data-open-internal-form data-modal-title="Unggah dokumen pendukung · {{ $transaction->transaction_number }}">Unggah dokumen pendukung</a>
                    </div>
                @endif
                @if (auth()->user()->hasPermission('invoices.manage') && ! $transaction->vendorInvoices->contains(fn ($invoice) => ! in_array($invoice->status, ['cancelled', 'unrecorded'], true)))
                    @if ($transaction->isReadyForVendorInvoice())
                        <div class="transaction-action-card">
                            <strong>Invoice vendor</strong>
                            <a class="internal-button internal-button-secondary" href="{{ route('transactions.invoices.create', $transaction) }}" data-open-internal-form data-modal-title="Catat invoice · {{ $transaction->transaction_number }} · {{ $transaction->vendor->name }}">Catat invoice vendor</a>
                        </div>
                    @elseif (! in_array($transaction->status, [\App\Enums\TransactionStatus::Rejected, \App\Enums\TransactionStatus::Cancelled], true))
                        <div class="internal-action-blocked transaction-action-card">
                            <strong>Invoice vendor</strong>
                            <button class="internal-button internal-button-secondary" type="button" disabled>Catat invoice vendor</button>
                            <span>Aktif setelah pengangkutan selesai dan tagihan dari vendor diterima.</span>
                        </div>
                    @endif
                @endif
                @if (auth()->user()->hasPermission('transport.update') && $transaction->status === \App\Enums\TransactionStatus::Scheduled)
                    <form class="internal-cancel-form transaction-cancel-form" method="POST" action="{{ route('transactions.cancel', $transaction) }}" data-confirm="Transaksi akan ditandai dibatalkan. Alasan pembatalan wajib dicatat.">
                        @csrf @method('PATCH')
                        <input aria-label="Alasan pembatalan" name="reason" type="text" minlength="5" maxlength="2000" placeholder="Alasan pembatalan" required>
                        <small class="internal-field-help">Alasan pembatalan wajib diisi minimal 5 karakter.</small>
                        <button class="internal-table-link internal-danger-link" type="submit">Batalkan</button>
                    </form>
                @elseif (auth()->user()->hasPermission('transport.update') && in_array($transaction->status, [\App\Enums\TransactionStatus::InTransit, \App\Enums\TransactionStatus::RevisionRequired], true))
                    <form class="internal-cancel-form transaction-cancel-form" method="POST" action="{{ route('transactions.cancel', $transaction) }}" data-confirm="Transaksi akan ditandai dibatalkan. Alasan pembatalan wajib dicatat.">
                        @csrf @method('PATCH')
                        <input aria-label="Alasan pembatalan" name="reason" type="text" minlength="5" maxlength="2000" placeholder="Alasan pembatalan" required>
                        <small class="internal-field-help">Alasan pembatalan wajib diisi minimal 5 karakter.</small>
                        <button class="internal-table-link internal-danger-link" type="submit">Batalkan</button>
                    </form>
                @endif
            </div>
        </section>
    @endif

    @if (auth()->user()->hasPermission('documents.manage') || auth()->user()->hasPermission('documents.verify') || auth()->user()->hasPermission('documents.download'))
    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">DOKUMEN</span><h2>Dokumen pengangkutan</h2></div></div>
        <div class="internal-table-wrap"><table class="internal-table">
            <thead><tr><th>Jenis</th><th>Nama berkas</th><th>Diunggah oleh</th><th>Status</th><th>Catatan pemeriksaan</th><th></th></tr></thead>
            <tbody>
                @forelse ($transaction->documents as $document)
                    <tr>
                        <td data-label="Jenis">{{ $document->document_type }}</td>
                        <td data-label="Nama berkas">{{ $document->original_name }}<br><small>{{ number_format($document->file_size / 1024, 0) }} KB</small></td>
                        <td data-label="Diunggah oleh">{{ $document->uploader?->name ?? 'Pengguna tidak lagi tersedia' }}<br><small>{{ $document->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</small>@if ($document->archived_at)<br><small>Diarsipkan {{ $document->archived_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB oleh {{ $document->archiver?->name ?? 'pengguna tidak lagi tersedia' }}</small>@endif</td>
                        <td data-label="Status"><span class="internal-status-pill">{{ $document->archived_at ? 'Diarsipkan' : match ($document->verification_status) {'verified' => 'Terverifikasi', 'needs_revision' => 'Perlu diperbaiki', default => 'Menunggu pemeriksaan'} }}</span></td>
                        <td data-label="Catatan pemeriksaan">{{ $document->verification_note ?: '—' }}</td>
                        <td data-label="Tindakan">
                            @if (auth()->user()->hasPermission('documents.download'))
                                <a class="internal-table-link" href="{{ route('transactions.documents.preview', [$transaction, $document]) }}" target="_blank" rel="noopener">Lihat</a>
                                <a class="internal-table-link" href="{{ route('transactions.documents.download', [$transaction, $document]) }}">Unduh</a>
                            @endif
                            @if (auth()->user()->hasPermission('documents.manage') && ! $document->archived_at && $transaction->latestDocuments->contains('id', $document->id))
                                <a class="internal-table-link" href="{{ route('transactions.documents.replace-form', [$transaction, $document]) }}" data-open-internal-form data-modal-title="Ganti dokumen · {{ $transaction->transaction_number }}">Ganti</a>
                            @endif
                            @if (auth()->user()->hasPermission('documents.manage') && ! $document->archived_at)
                                <form method="POST" action="{{ route('transactions.documents.archive', [$transaction, $document]) }}" data-confirm="Arsipkan dokumen ini? Berkas dan riwayatnya tetap disimpan." data-async-internal-action="1">
                                    @csrf @method('DELETE')
                                    <button class="internal-table-link internal-danger-link" type="submit">Arsipkan</button>
                                </form>
                            @endif
                            @if (auth()->user()->hasPermission('documents.verify') && ! $document->archived_at && $document->verification_status === 'pending')
                                <button class="internal-table-link" type="button" data-open-dialog="document-review-dialog-{{ $document->id }}">Periksa</button>
                                <dialog class="internal-modal internal-payment-modal" id="document-review-dialog-{{ $document->id }}" aria-labelledby="document-review-title-{{ $document->id }}" @if (old('_modal_context') === 'document-review-'.$document->id) data-open-on-load @endif>
                                    <div class="internal-modal-shell">
                                        <div class="internal-modal-heading">
                                            <div><span class="internal-eyebrow">PEMERIKSAAN DOKUMEN</span><h2 id="document-review-title-{{ $document->id }}">{{ $document->document_type }}</h2></div>
                                            <button class="internal-modal-close" type="button" aria-label="Tutup pemeriksaan" data-close-dialog>&times;</button>
                                        </div>
                                        <form class="internal-inline-verify" method="POST" action="{{ route('transactions.documents.verify', [$transaction, $document]) }}" data-async-internal-action="1">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="_modal_context" value="document-review-{{ $document->id }}">
                                            <label for="document-review-note-{{ $document->id }}">Catatan (wajib bila perlu revisi)</label>
                                            <textarea id="document-review-note-{{ $document->id }}" name="note" rows="3" maxlength="2000">{{ old('_modal_context') === 'document-review-'.$document->id ? old('note') : '' }}</textarea>
                                            <small class="internal-field-help">Periksa berkas sebelum memutuskan. Catatan wajib diisi jika dokumen perlu diperbaiki.</small>
                                            @error('note')<small class="internal-field-error">{{ $message }}</small>@enderror
                                            <div class="internal-modal-actions">
                                                <button class="internal-button" type="submit" name="decision" value="verified">Verifikasi</button>
                                                <button class="internal-button internal-button-danger" type="submit" name="decision" value="needs_revision">Perlu revisi</button>
                                                <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                                            </div>
                                        </form>
                                    </div>
                                </dialog>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="internal-table-empty" colspan="6">Belum ada dokumen. Surat Jalan wajib untuk menyelesaikan transaksi; dokumen lain mengikuti kebutuhan operasional.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
    @endif

    @if (auth()->user()->hasPermission('transactions.view') || auth()->user()->hasPermission('weighing.access') || auth()->user()->hasPermission('weighing.record') || auth()->user()->hasPermission('approvals.access'))
    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">HASIL TIMBANG</span><h2>Riwayat penimbangan</h2></div>
            @if (auth()->user()->hasPermission('weighing.record') && ($transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing || ($transaction->status === \App\Enums\TransactionStatus::AwaitingGrossWeighing && $transaction->currentWeighing?->tare_verified_at !== null)))
                <a class="internal-button" href="{{ route('weighing.create', $transaction) }}" data-open-internal-form data-modal-title="{{ ($transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing ? 'Catat Tara' : 'Catat Bruto').' · '.$transaction->transaction_number }}">{{ $transaction->status === \App\Enums\TransactionStatus::AwaitingWeighing ? 'Catat Tara' : 'Catat Bruto' }}</a>
            @endif
        </div>
        <p class="internal-field-help">Semua nilai berat menggunakan kilogram (Kg). Catatan lama tidak memiliki waktu timbang per tahap dan tidak dikonversi.</p>
        <div class="internal-table-wrap"><table class="internal-table">
            <thead><tr><th>Tara</th><th>Waktu Tara</th><th>Bruto</th><th>Waktu Bruto</th><th>Netto</th><th>Petugas timbang</th><th>Bukti timbang dan laporan</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($transaction->weighingRecords->sortByDesc('version') as $record)
                    <tr>
                        <td data-label="Tara">{{ \App\Support\WeightFormatter::format($record->tare_weight) }}</td>
                        <td data-label="Waktu Tara">{{ $record->tare_weighed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i:s') ?? 'Tidak tercatat terpisah' }}</td>
                        <td data-label="Bruto">{{ $record->gross_weight !== null ? \App\Support\WeightFormatter::format($record->gross_weight) : 'Menunggu Bruto' }}</td>
                        <td data-label="Waktu Bruto">{{ $record->gross_weighed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i:s') ?? 'Tidak tercatat terpisah' }}</td>
                        <td data-label="Netto"><strong>{{ $record->net_weight !== null ? \App\Support\WeightFormatter::format($record->net_weight) : 'Belum dihitung' }}</strong></td>
                        <td data-label="Petugas timbang">Tara: {{ $record->tareWeigher?->name ?? $record->weigher?->name ?? 'Tidak tercatat' }}<br>Bruto: {{ $record->grossWeigher?->name ?? ($record->gross_weighed_at ? $record->weigher?->name : 'Belum dicatat') }}</td>
                        <td data-label="Bukti">
                            @php($tareEvidenceVersions = $record->evidenceVersions->where('stage', 'tare')->sortBy('version'))
                            @php($grossEvidenceVersions = $record->evidenceVersions->where('stage', 'gross')->sortBy('version'))
                            @if (auth()->user()->hasPermission('documents.download'))
                                @if ($record->tare_evidence_path && ! str_starts_with($record->tare_evidence_path, 'generated-weighing/') && ! $tareEvidenceVersions->contains('storage_path', $record->tare_evidence_path))
                                    <a class="internal-table-link" href="{{ route('weighing.evidence', ['transaction' => $transaction, 'record' => $record, 'stage' => 'tare', 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti Tara awal</a>
                                    <a class="internal-table-link" href="{{ route('weighing.evidence', ['transaction' => $transaction, 'record' => $record, 'stage' => 'tare']) }}">Unduh bukti Tara awal</a>
                                @elseif ($record->evidence_path && ! str_starts_with($record->evidence_path, 'generated-weighing/') && ! $record->gross_evidence_path && $tareEvidenceVersions->isEmpty())
                                    <a class="internal-table-link" href="{{ route('weighing.evidence', ['transaction' => $transaction, 'record' => $record, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti timbang</a>
                                    <a class="internal-table-link" href="{{ route('weighing.evidence', [$transaction, $record]) }}">Unduh bukti timbang</a>
                                @endif
                                @if ($record->gross_evidence_path && ! str_starts_with($record->gross_evidence_path, 'generated-weighing/') && ! $grossEvidenceVersions->contains('storage_path', $record->gross_evidence_path))
                                    <a class="internal-table-link" href="{{ route('weighing.evidence', ['transaction' => $transaction, 'record' => $record, 'stage' => 'gross', 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti Bruto awal</a>
                                    <a class="internal-table-link" href="{{ route('weighing.evidence', ['transaction' => $transaction, 'record' => $record, 'stage' => 'gross']) }}">Unduh bukti Bruto awal</a>
                                @endif
                                <div class="internal-evidence-history">
                                @foreach ($record->evidenceVersions->sortBy('version') as $evidence)
                                    <div class="internal-evidence-history-item">
                                        <small>Bukti {{ $evidence->stage === 'tare' ? 'Tara' : 'Bruto' }} · {{ $evidence->original_name }}<br>{{ $evidence->uploader?->name ?? 'Pengunggah tidak lagi tersedia' }} · {{ $evidence->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</small>
                                        <span>
                                            <a class="internal-table-link" href="{{ route('weighing.evidence.version', ['transaction' => $transaction, 'record' => $record, 'evidence' => $evidence, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat</a>
                                            <a class="internal-table-link" href="{{ route('weighing.evidence.version', [$transaction, $record, $evidence]) }}">Unduh</a>
                                        </span>
                                    </div>
                                @endforeach
                                </div>
                            @endif
                            @if ($record->tare_weight !== null)
                                @php($tareResultVersions = $record->resultDocuments->where('snapshot', 'tare')->sortBy('version'))
                                @php($latestTareResult = $tareResultVersions->last())
                                <div class="internal-evidence-history">
                                    <a class="internal-table-link" href="{{ route('weighing.result-document', ['transaction' => $transaction, 'record' => $record, 'snapshot' => 'tare', 'version' => $latestTareResult?->version]) }}" target="_blank" rel="noopener">Lihat Tara</a>
                                    <a class="internal-table-link" href="{{ route('weighing.result-document', ['transaction' => $transaction, 'record' => $record, 'snapshot' => 'tare', 'version' => $latestTareResult?->version, 'download' => 1]) }}">Unduh Tara</a>
                                    @if ($tareResultVersions->count() > 1)
                                        <details class="internal-evidence-history"><summary>Arsip versi Tara sebelumnya</summary>
                                            @foreach ($tareResultVersions->take($tareResultVersions->count() - 1) as $archivedResult)
                                                <div class="internal-evidence-history-item">
                                                    <small>Tara v{{ $archivedResult->version }} · {{ $archivedResult->generated_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</small>
                                                    <span>
                                                        <a class="internal-table-link" href="{{ route('weighing.result-document', ['transaction' => $transaction, 'record' => $record, 'snapshot' => 'tare', 'version' => $archivedResult->version]) }}" target="_blank" rel="noopener">Lihat Tara</a>
                                                        <a class="internal-table-link" href="{{ route('weighing.result-document', ['transaction' => $transaction, 'record' => $record, 'snapshot' => 'tare', 'version' => $archivedResult->version, 'download' => 1]) }}">Unduh Tara</a>
                                                    </span>
                                                </div>
                                            @endforeach
                                        </details>
                                    @endif
                                    @if ($record->gross_weight !== null)
                                        @php($grossResultVersions = $record->resultDocuments->where('snapshot', 'gross')->sortBy('version'))
                                        @php($latestGrossResult = $grossResultVersions->last())
                                        <a class="internal-table-link" href="{{ route('weighing.result-document', ['transaction' => $transaction, 'record' => $record, 'snapshot' => 'gross', 'version' => $latestGrossResult?->version]) }}" target="_blank" rel="noopener">Lihat Bruto</a>
                                        <a class="internal-table-link" href="{{ route('weighing.result-document', ['transaction' => $transaction, 'record' => $record, 'snapshot' => 'gross', 'version' => $latestGrossResult?->version, 'download' => 1]) }}">Unduh Bruto</a>
                                        @if ($grossResultVersions->count() > 1)
                                            <details class="internal-evidence-history"><summary>Arsip versi Bruto sebelumnya</summary>
                                                @foreach ($grossResultVersions->take($grossResultVersions->count() - 1) as $archivedResult)
                                                    <div class="internal-evidence-history-item">
                                                        <small>Bruto v{{ $archivedResult->version }} · {{ $archivedResult->generated_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</small>
                                                        <span>
                                                            <a class="internal-table-link" href="{{ route('weighing.result-document', ['transaction' => $transaction, 'record' => $record, 'snapshot' => 'gross', 'version' => $archivedResult->version]) }}" target="_blank" rel="noopener">Lihat Bruto</a>
                                                            <a class="internal-table-link" href="{{ route('weighing.result-document', ['transaction' => $transaction, 'record' => $record, 'snapshot' => 'gross', 'version' => $archivedResult->version, 'download' => 1]) }}">Unduh Bruto</a>
                                                        </span>
                                                    </div>
                                                @endforeach
                                            </details>
                                        @endif
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td data-label="Status"><span class="internal-status-pill">{{ $record->status === \App\Enums\WeighingRecordStatus::Current ? ($record->net_weight === null ? 'Menunggu Bruto' : 'Aktif') : 'Riwayat' }}</span></td>
                    </tr>
                @empty
                    <tr><td class="internal-table-empty" colspan="8">Belum ada catatan timbang.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
    @endif

    @if ($transaction->currentWeighing)
        @php($currentWeighing = $transaction->currentWeighing)
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">VERIFIKASI HASIL TIMBANG</span><h2>Periksa Tara, Bruto, dan Netto</h2></div></div>
            <div class="internal-reconciliation-grid">
                <article><span>Tara (Kg)</span><strong>{{ \App\Support\WeightFormatter::format($currentWeighing->tare_weight) }}</strong><small>{{ $currentWeighing->tare_weighed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i:s') ?? 'Waktu lama tidak tercatat terpisah' }} WIB</small></article>
                <article><span>Bruto (Kg)</span><strong>{{ $currentWeighing->gross_weight !== null ? \App\Support\WeightFormatter::format($currentWeighing->gross_weight) : 'Belum dicatat' }}</strong><small>{{ $currentWeighing->gross_weighed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i:s') ?? '—' }}@if ($currentWeighing->gross_weighed_at) WIB @endif</small></article>
                <article><span>Netto (Kg)</span><strong>{{ $currentWeighing->net_weight !== null ? \App\Support\WeightFormatter::format($currentWeighing->net_weight) : 'Belum dihitung' }}</strong><small>Bruto − Tara</small></article>
            </div>
            @php($legacyVerificationStatuses = [\App\Enums\TransactionStatus::AwaitingLoading, \App\Enums\TransactionStatus::AwaitingGrossWeighing, \App\Enums\TransactionStatus::AwaitingAdministration, \App\Enums\TransactionStatus::Completed, \App\Enums\TransactionStatus::AwaitingApproval])
            @php($canVerifyTare = $currentWeighing->tare_weight !== null && $currentWeighing->tare_verified_at === null && ($transaction->status === \App\Enums\TransactionStatus::AwaitingTareVerification || in_array($transaction->status, $legacyVerificationStatuses, true)))
            @php($canVerifyGross = $currentWeighing->gross_weight !== null && $currentWeighing->tare_verified_at !== null && $currentWeighing->gross_verified_at === null && ($transaction->status === \App\Enums\TransactionStatus::AwaitingGrossVerification || in_array($transaction->status, [\App\Enums\TransactionStatus::AwaitingAdministration, \App\Enums\TransactionStatus::Completed, \App\Enums\TransactionStatus::AwaitingApproval], true)))
            @if (auth()->user()->role === \App\Enums\Role::Weighing && auth()->user()->hasPermission('weighing.record') && ($canVerifyTare || $canVerifyGross))
                <form method="POST" action="{{ route($canVerifyTare ? 'weighing.verify-tare' : 'weighing.verify-gross', [$transaction, $currentWeighing]) }}">
                    @csrf @method('PATCH')
                    <button class="internal-button" type="submit">{{ $canVerifyTare ? 'Verifikasi Tara sudah benar' : 'Verifikasi Bruto dan Netto sudah benar' }}</button>
                </form>
            @endif
            @php($canVerifySupervisorTare = auth()->user()->role === \App\Enums\Role::Supervisor && auth()->user()->hasPermission('verification.approve') && $transaction->status === \App\Enums\TransactionStatus::ReverificationRequired && $currentWeighing->tare_weight !== null && $currentWeighing->tare_weighed_at !== null && $currentWeighing->tare_verified_at === null)
            @php($canVerifySupervisorGross = auth()->user()->role === \App\Enums\Role::Supervisor && auth()->user()->hasPermission('verification.approve') && $transaction->status === \App\Enums\TransactionStatus::ReverificationRequired && $currentWeighing->tare_verified_at !== null && $currentWeighing->gross_weight !== null && $currentWeighing->gross_weighed_at !== null && $currentWeighing->gross_verified_at === null)
            @if ($canVerifySupervisorTare || $canVerifySupervisorGross)
                <div class="internal-action-toolbar internal-section-gap">
                    <p class="internal-field-help">Nilai yang diubah diverifikasi Supervisor tanpa mengulang pencatatan timbang.</p>
                    @if ($canVerifySupervisorTare)
                        <form method="POST" action="{{ route('weighing.supervisor-verify', [$transaction, $currentWeighing, 'tare']) }}">
                            @csrf @method('PATCH')
                            <button class="internal-button" type="submit">Verifikasi Tara terbaru</button>
                        </form>
                    @endif
                    @if ($canVerifySupervisorGross)
                        <form method="POST" action="{{ route('weighing.supervisor-verify', [$transaction, $currentWeighing, 'gross']) }}">
                            @csrf @method('PATCH')
                            <button class="internal-button" type="submit">Verifikasi Bruto dan Netto terbaru</button>
                        </form>
                    @endif
                </div>
            @endif
            @php($editableWeighingStatuses = [\App\Enums\TransactionStatus::AwaitingTareVerification, \App\Enums\TransactionStatus::AwaitingLoading, \App\Enums\TransactionStatus::AwaitingGrossWeighing, \App\Enums\TransactionStatus::AwaitingGrossVerification, \App\Enums\TransactionStatus::AwaitingApproval, \App\Enums\TransactionStatus::RevisionRequired, \App\Enums\TransactionStatus::SupervisorRejected, \App\Enums\TransactionStatus::ReverificationRequired, \App\Enums\TransactionStatus::Approved, \App\Enums\TransactionStatus::AwaitingAdministration, \App\Enums\TransactionStatus::Completed])
            @php($canCorrectByWeigher = auth()->user()->role === \App\Enums\Role::Weighing && auth()->user()->hasPermission('weighing.record') && (in_array($transaction->status, $editableWeighingStatuses, true) || (($canVerifyTare || $canVerifyGross) && in_array($transaction->status, $legacyVerificationStatuses, true))))
            @php($canCorrectBySupervisor = auth()->user()->role === \App\Enums\Role::Supervisor && auth()->user()->hasPermission('verification.approve') && in_array($transaction->status, $editableWeighingStatuses, true))
            @if ($canCorrectByWeigher || $canCorrectBySupervisor)
                <div class="internal-form-grid">
                    @foreach (['tare' => 'Tara', 'gross' => 'Bruto'] as $stage => $label)
                        @if ($currentWeighing->{$stage.'_weight'} !== null && ($stage === 'tare' || $currentWeighing->tare_weight !== null))
                            <form method="POST" action="{{ route('weighing.correct', [$transaction, $currentWeighing]) }}" class="internal-correction-form">
                                @csrf @method('PATCH')
                                <input type="hidden" name="stage" value="{{ $stage }}">
                                <label for="weight-{{ $stage }}">Ubah {{ $label }} (Kg)</label>
                                <input id="weight-{{ $stage }}" name="weight" type="text" inputmode="decimal" data-weight-input value="{{ \App\Support\WeightFormatter::format($currentWeighing->{$stage.'_weight'}) }}" required>
                                @error('weight')<small class="internal-field-error">{{ $message }}</small>@enderror
                                <small class="internal-field-help">Perubahan dicatat otomatis, dokumen diperbarui, dan verifikasi lama dibatalkan.</small>
                                <button class="internal-button internal-button-secondary" type="submit">Simpan {{ $label }} terbaru</button>
                            </form>
                        @endif
                    @endforeach
                </div>
            @endif
            @php($canDecideAsSupervisor = auth()->user()->role === \App\Enums\Role::Supervisor && (auth()->user()->hasPermission('verification.approve') || auth()->user()->hasPermission('verification.reject') || auth()->user()->hasPermission('verification.revision')) && in_array($transaction->status, [\App\Enums\TransactionStatus::AwaitingApproval, \App\Enums\TransactionStatus::ReverificationRequired], true) && $currentWeighing->tare_verified_at !== null && $currentWeighing->gross_verified_at !== null)
            @if ($canDecideAsSupervisor)
                <div class="internal-section-gap">
                    <div class="internal-panel-heading"><div><span class="internal-eyebrow">PERSETUJUAN HASIL TIMBANG</span><h3>Keputusan akhir Supervisor</h3></div></div>
                    <div class="internal-approval-form">
                        <small class="internal-field-help">Tara dan Bruto terbaru sudah diverifikasi. Setujui hasil ini atau minta revisi/tolak bila masih belum benar.</small>
                        <div class="internal-action-toolbar">
                            @if (auth()->user()->hasPermission('verification.approve'))
                                <form method="POST" action="{{ route('supervisor.approvals.decide', $transaction) }}" data-confirm="Setujui hasil penimbangan terbaru?">
                                    @csrf
                                    <input type="hidden" name="decision" value="approved">
                                    <button class="internal-button" type="submit">Setujui hasil timbang</button>
                                </form>
                            @endif
                            @if (auth()->user()->hasPermission('verification.revision'))
                                <form method="POST" action="{{ route('supervisor.approvals.decide', $transaction) }}">
                                    @csrf
                                    <input type="hidden" name="decision" value="revision_required">
                                    <button class="internal-button internal-button-secondary" type="submit">Minta revisi</button>
                                </form>
                            @endif
                            @if (auth()->user()->hasPermission('verification.reject'))
                                <form method="POST" action="{{ route('supervisor.approvals.decide', $transaction) }}" data-confirm="Tolak transaksi ini?">
                                    @csrf
                                    <input type="hidden" name="decision" value="rejected">
                                    <button class="internal-table-link internal-danger-link" type="submit">Tolak</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </section>
    @endif

    @if (auth()->user()->hasPermission('approvals.access'))
    <section class="internal-panel internal-section-gap">
        <div class="internal-panel-heading"><div><span class="internal-eyebrow">RIWAYAT KEPUTUSAN</span><h2>Persetujuan dan koreksi</h2></div></div>
        <div class="internal-history-list">
            @forelse ($transaction->approvals->sortByDesc('created_at') as $approval)
                <article class="internal-history-item"><strong>{{ $approval->decision->label() }}</strong><span>{{ $approval->approver->name }} · Supervisor · {{ $approval->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span><p>Aktual {{ \App\Support\WeightFormatter::format($approval->actual_tonnage) }} Kg · Dokumen {{ $approval->document_tonnage !== null ? \App\Support\WeightFormatter::format($approval->document_tonnage) : 'tidak tersedia' }} Kg · Selisih {{ $approval->tonnage_difference !== null ? \App\Support\WeightFormatter::format($approval->tonnage_difference) : 'tidak dihitung' }} Kg</p>@if ($approval->note)<p>{{ $approval->note }}</p>@endif</article>
            @empty
                <div class="internal-empty"><strong>Belum ada keputusan Supervisor</strong></div>
            @endforelse
            @foreach ($transaction->correctionRequests->sortByDesc('created_at') as $correction)
                <article class="internal-history-item"><strong>Permintaan koreksi timbang · {{ ucfirst($correction->status) }}</strong><span>{{ $correction->requester->name }} · {{ $correction->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span><p>{{ $correction->request_reason }}</p>@if ($correction->decider)<p>Keputusan {{ $correction->decider->name }}: {{ $correction->decision_note }}</p>@endif</article>
            @endforeach
        </div>
    </section>
    @endif

    @if (auth()->user()->hasPermission('weighing.access') || auth()->user()->hasPermission('approvals.access'))
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">AUDIT PENIMBANGAN</span><h2>Riwayat verifikasi dan koreksi</h2></div></div>
            <div class="internal-history-list">
                @forelse ($weighingAuditHistory as $event)
                    @php($properties = $event->properties ?? [])
                    @php($activityLabel = match ($event->event) {
                        'weighing.tare_recorded' => 'Tara berhasil dicatat',
                        'weighing.tare_verified' => 'Tara telah diverifikasi',
                        'weighing.gross_recorded' => 'Bruto berhasil dicatat',
                        'weighing.gross_verified' => 'Bruto telah diverifikasi',
                        'weighing.value_corrected' => data_get($properties, 'stage') === 'tare' ? 'Angka Tara diubah' : 'Angka Bruto diubah',
                        default => 'Aktivitas penimbangan',
                    })
                    @php($activityRoleValue = (string) (data_get($properties, 'role') ?? $event->user?->role?->value ?? ''))
                    @php($activityRole = \App\Enums\Role::tryFrom($activityRoleValue)?->label() ?? 'Peran tidak tercatat')
                    <article class="internal-history-item">
                        <strong>{{ $activityLabel }}</strong>
                        <span>{{ $event->user?->name ?? 'Pengguna tidak lagi tersedia' }} · {{ $activityRole }} · {{ $event->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i:s') }} WIB</span>
                        @if ($event->event === 'weighing.value_corrected')
                            <p>Nilai berubah dari {{ \App\Support\WeightFormatter::format((string) data_get($properties, 'old_value')) }} Kg menjadi {{ \App\Support\WeightFormatter::format((string) data_get($properties, 'new_value')) }} Kg.</p>
                        @elseif ($event->event === 'weighing.tare_recorded')
                            <p>Tara dicatat sebesar {{ \App\Support\WeightFormatter::format((string) data_get($properties, 'tare_weight')) }} Kg.</p>
                        @elseif ($event->event === 'weighing.gross_recorded')
                            <p>Bruto dicatat sebesar {{ \App\Support\WeightFormatter::format((string) data_get($properties, 'gross_weight')) }} Kg · Netto {{ \App\Support\WeightFormatter::format((string) data_get($properties, 'net_weight')) }} Kg.</p>
                        @elseif ($event->event === 'weighing.tare_verified')
                            <p>Tara {{ \App\Support\WeightFormatter::format((string) data_get($properties, 'tare_weight')) }} Kg dinyatakan benar.</p>
                        @else
                            <p>Bruto {{ \App\Support\WeightFormatter::format((string) data_get($properties, 'gross_weight')) }} Kg dan Netto {{ \App\Support\WeightFormatter::format((string) data_get($properties, 'net_weight')) }} Kg dinyatakan benar.</p>
                        @endif
                    </article>
                @empty
                    <div class="internal-empty"><strong>Belum ada tindakan verifikasi atau koreksi.</strong></div>
                @endforelse
            </div>
        </section>
    @endif

    @if (auth()->user()->hasPermission('transactions.view'))
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading">
                <div><span class="internal-eyebrow">ADMINISTRASI VENDOR</span><h2>Biaya dan invoice</h2></div>
                @if (auth()->user()->hasPermission('invoices.manage'))
                    <button class="internal-button" type="button" data-open-dialog="vendor-bank-account-create-dialog">Tambah rekening vendor</button>
                @endif
            </div>
            <p class="internal-field-help">Nilai tagihan invoice gabungan ditampilkan dalam Rupiah dan dialokasikan per transaksi. Rekening vendor dikelola di sini dan dapat dipilih saat membuat transfer.</p>
            <h3>Rekening vendor</h3>
            @if ($transaction->vendor->bankAccounts->isEmpty())
                <div class="internal-empty"><strong>Belum ada rekening vendor.</strong><span>Tambahkan rekening untuk menggunakannya pada transfer.</span></div>
            @else
                <div class="internal-table-wrap">
                    <table class="internal-table">
                        <thead><tr><th>Bank tujuan</th><th>Pemilik rekening</th><th>Nomor rekening</th><th>Status</th>@if (auth()->user()->hasPermission('invoices.manage'))<th>Tindakan</th>@endif</tr></thead>
                        <tbody>
                            @foreach ($transaction->vendor->bankAccounts as $bankAccount)
                                @php($bankAccountNumber = $bankAccount->accountNumberData())
                                <tr>
                                    <td data-label="Bank tujuan">{{ $vendorBankOptions[$bankAccount->bank_code] ?? 'Bank belum tersedia untuk transfer' }}</td>
                                    <td data-label="Pemilik rekening">{{ $bankAccount->account_holder_name }}</td>
                                    <td data-label="Nomor rekening">
                                        @if ($bankAccountNumber['status'] === 'unreadable')
                                            Tidak dapat dibaca · perlu diperbarui
                                        @elseif ($bankAccountNumber['value'] !== null)
                                            •••• {{ substr($bankAccountNumber['value'], -4) }}
                                        @else
                                            Belum tercatat
                                        @endif
                                    </td>
                                    <td data-label="Status">
                                        <span @class(['internal-status-pill', 'is-paid' => $bankAccount->is_active, 'is-failed' => ! $bankAccount->is_active])>{{ $bankAccount->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                        @if ($bankAccountNumber['status'] === 'unreadable')
                                            <br><small class="internal-field-error">Rekening tidak dapat dibaca dan tidak tersedia untuk transfer.</small>
                                        @endif
                                    </td>
                                    @if (auth()->user()->hasPermission('invoices.manage'))
                                        <td data-label="Tindakan">
                                            <div class="internal-action-group">
                                                <button class="internal-table-link" type="button" data-open-dialog="vendor-bank-account-edit-dialog-{{ $bankAccount->id }}">Edit</button>
                                                <form method="POST" action="{{ route('transactions.vendor-bank-accounts.status', [$transaction, $bankAccount]) }}" data-confirm="{{ $bankAccount->is_active ? 'Nonaktifkan rekening ini? Rekening tetap tersimpan dan bisa diaktifkan kembali.' : 'Aktifkan kembali rekening ini?' }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button class="internal-table-link" type="submit">{{ $bankAccount->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                                </form>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (auth()->user()->hasPermission('invoices.manage'))
                    @foreach ($transaction->vendor->bankAccounts as $bankAccount)
                        @php($restoreBankAccountInput = old('_modal_context') === 'vendor-bank-account-edit-'.$bankAccount->id)
                        <dialog class="internal-modal internal-payment-modal" id="vendor-bank-account-edit-dialog-{{ $bankAccount->id }}" aria-labelledby="vendor-bank-account-edit-title-{{ $bankAccount->id }}" @if ($restoreBankAccountInput && $errors->any()) data-open-on-load @endif>
                            <div class="internal-modal-shell">
                                <div class="internal-modal-heading">
                                    <div><span class="internal-eyebrow">ADMINISTRASI VENDOR</span><h2 id="vendor-bank-account-edit-title-{{ $bankAccount->id }}">Edit rekening vendor</h2></div>
                                    <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>&times;</button>
                                </div>
                                @php($editAccountNumber = $bankAccount->accountNumberData())
                                @if ($editAccountNumber['status'] === 'unreadable')
                                    <p class="internal-modal-description internal-field-error">Nomor rekening tersimpan tidak dapat dibaca. Masukkan nomor rekening baru untuk memperbaikinya.</p>
                                @else
                                    <p class="internal-modal-description">Rekening tersimpan {{ $editAccountNumber['value'] !== null ? 'berakhiran •••• '.substr($editAccountNumber['value'], -4) : 'belum tercatat' }}. Nomor rekening yang sudah tersimpan tetap digunakan jika kolom nomor baru dikosongkan.</p>
                                @endif
                                <form method="POST" action="{{ route('transactions.vendor-bank-accounts.update', [$transaction, $bankAccount]) }}" data-async-internal-action="1">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="_modal_context" value="vendor-bank-account-edit-{{ $bankAccount->id }}">
                                    <div class="internal-form-grid">
                                        <div class="internal-field">
                                            <label for="vendor-bank-code-{{ $bankAccount->id }}">Bank tujuan</label>
                                            <select id="vendor-bank-code-{{ $bankAccount->id }}" name="bank_code" required>
                                                <option value="">Pilih bank</option>
                                                @foreach ($vendorBankOptions as $bankCode => $bankLabel)
                                                    <option value="{{ $bankCode }}" @selected(($restoreBankAccountInput ? old('bank_code') : $bankAccount->bank_code) === $bankCode)>{{ $bankLabel }}</option>
                                                @endforeach
                                            </select>
                                            @if (! $restoreBankAccountInput && ! isset($vendorBankOptions[$bankAccount->bank_code]))
                                                <small class="internal-field-error">Bank lama belum tersedia. Pilih bank tujuan yang benar sebelum menyimpan.</small>
                                            @endif
                                            @if ($restoreBankAccountInput)
                                                @error('bank_code')<small class="internal-field-error">{{ $message }}</small>@enderror
                                            @endif
                                        </div>
                                        <div class="internal-field">
                                            <label for="vendor-bank-account-holder-{{ $bankAccount->id }}">Nama pemilik rekening</label>
                                            <input id="vendor-bank-account-holder-{{ $bankAccount->id }}" name="account_holder_name" type="text" maxlength="255" value="{{ $restoreBankAccountInput ? old('account_holder_name', $bankAccount->account_holder_name) : $bankAccount->account_holder_name }}" required>
                                            @if ($restoreBankAccountInput)
                                                @error('account_holder_name')<small class="internal-field-error">{{ $message }}</small>@enderror
                                            @endif
                                        </div>
                                        <div class="internal-field">
                                            <label for="vendor-bank-account-number-{{ $bankAccount->id }}">Nomor rekening baru{{ $editAccountNumber['status'] === 'unreadable' ? ' (wajib untuk perbaikan)' : ' (opsional)' }}</label>
                                            <input id="vendor-bank-account-number-{{ $bankAccount->id }}" name="account_number" type="password" inputmode="numeric" autocomplete="new-password" maxlength="34" @required($editAccountNumber['status'] === 'unreadable')>
                                            <small class="internal-field-help">{{ $editAccountNumber['status'] === 'unreadable' ? 'Rekening rusak tidak dapat dipertahankan. Masukkan nomor rekening baru; nomor akan disimpan terenkripsi.' : 'Kosongkan untuk tetap memakai nomor rekening yang sekarang. Nomor baru disimpan terenkripsi dan tidak ditampilkan kembali.' }}</small>
                                            @if ($restoreBankAccountInput)
                                                @error('account_number')<small class="internal-field-error">{{ $message }}</small>@enderror
                                            @endif
                                        </div>
                                    </div>
                                    <div class="internal-modal-actions">
                                        <button class="internal-button" type="submit">Simpan perubahan</button>
                                        <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                                    </div>
                                </form>
                            </div>
                        </dialog>
                    @endforeach
                @endif
            @endif
            @if (auth()->user()->hasPermission('invoices.manage'))
                <dialog class="internal-modal internal-payment-modal" id="vendor-bank-account-create-dialog" aria-labelledby="vendor-bank-account-create-title" @if (old('_modal_context') === 'vendor-bank-account' && $errors->any()) data-open-on-load @endif>
                    <div class="internal-modal-shell">
                        <div class="internal-modal-heading">
                            <div><span class="internal-eyebrow">ADMINISTRASI VENDOR</span><h2 id="vendor-bank-account-create-title">Tambah rekening vendor</h2></div>
                            <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>&times;</button>
                        </div>
                        <p class="internal-modal-description">Rekening disimpan dengan aman dan hanya empat digit terakhir ditampilkan. Rekening yang dinonaktifkan tetap tersimpan dalam riwayat.</p>
                        <form method="POST" action="{{ route('transactions.vendor-bank-accounts.store', $transaction) }}" data-async-internal-action="1">
                            @csrf
                            <input type="hidden" name="_modal_context" value="vendor-bank-account">
                            <div class="internal-form-grid">
                                <div class="internal-field">
                                    <label for="vendor-bank-code">Bank tujuan</label>
                                    <select id="vendor-bank-code" name="bank_code" required>
                                        <option value="">Pilih bank</option>
                                        @foreach ($vendorBankOptions as $bankCode => $bankLabel)
                                            <option value="{{ $bankCode }}" @selected(old('bank_code') === $bankCode)>{{ $bankLabel }}</option>
                                        @endforeach
                                    </select>
                                    @error('bank_code')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="internal-field">
                                    <label for="vendor-bank-account-holder">Nama pemilik rekening</label>
                                    <input id="vendor-bank-account-holder" name="account_holder_name" type="text" maxlength="255" value="{{ old('account_holder_name') }}" required>
                                    @error('account_holder_name')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="internal-field">
                                    <label for="vendor-bank-account-number">Nomor rekening</label>
                                    <input id="vendor-bank-account-number" name="account_number" type="password" inputmode="numeric" autocomplete="new-password" maxlength="34" required>
                                    <small class="internal-field-help">Nomor rekening disimpan terenkripsi dan tidak ditampilkan kembali.</small>
                                    @error('account_number')<small class="internal-field-error">{{ $message }}</small>@enderror
                                </div>
                            </div>
                            <div class="internal-modal-actions">
                                <button class="internal-button" type="submit">Simpan rekening</button>
                                <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                            </div>
                        </form>
                    </div>
                </dialog>
            @endif
            <div class="internal-table-wrap"><table class="internal-table internal-vendor-invoice-table"><thead><tr><th>Nomor invoice</th><th>Tanggal / jatuh tempo</th><th>Biaya layanan</th><th>Porsi invoice</th><th>Status</th><th>Pembayaran</th><th>Tindakan</th></tr></thead><tbody>
                @forelse ($transaction->vendorInvoices as $invoice)
                    @php($invoiceLine = $invoice->pivot)
                    <tr>
                        <td data-label="Nomor invoice"><strong>{{ $invoice->invoice_number ?: 'Data lama tanpa nomor invoice' }}</strong><br><small>{{ $invoice->vendor->name }}</small></td>
                        <td data-label="Tanggal / jatuh tempo">{{ $invoice->invoice_date?->format('d M Y') ?: '—' }}<br><small>Jatuh tempo: {{ $invoice->due_date?->format('d M Y') ?: 'tidak dicatat' }}</small></td>
                        <td data-label="Biaya layanan">{{ $invoiceLine->service_cost !== null ? 'Rp '.number_format((float) $invoiceLine->service_cost, 2, ',', '.') : '—' }}</td>
                        <td data-label="Alokasi tagihan">{{ $invoiceLine->billed_amount !== null ? 'Rp '.number_format((float) $invoiceLine->billed_amount, 2, ',', '.') : '—' }}</td>
                        <td data-label="Status administrasi">
                            <span @class([
                                'internal-status-pill',
                                'is-paid' => $invoice->display_status === 'Lunas',
                                'is-partial' => $invoice->display_status === 'Dibayar sebagian',
                                'is-processing' => str_contains($invoice->display_status, 'diproses'),
                                'is-overdue' => str_contains($invoice->display_status, 'Terlambat'),
                                'is-failed' => $invoice->display_status === 'Gagal/tertunda',
                                'is-cancelled' => $invoice->display_status === 'Dibatalkan',
                                'is-review' => $invoice->display_status === 'Menunggu pemeriksaan',
                                'is-unpaid' => in_array($invoice->display_status, ['Invoice diterima', 'Menunggu pembayaran'], true),
                            ])>{{ $invoice->display_status }}</span>
                        </td>
                        <td data-label="Pembayaran">
                            <strong>Terbayar Rp {{ number_format((float) $invoice->paid_amount, 2, ',', '.') }}</strong><br>
                            <strong>Sisa {{ $invoice->outstanding_amount !== null ? 'Rp '.number_format((float) $invoice->outstanding_amount, 2, ',', '.') : '—' }}</strong>
                            @foreach ($invoice->payments as $payment)
                                <br><span @class([
                                    'internal-status-pill',
                                    'is-processing' => $payment->status === 'processing',
                                    'is-paid' => $payment->status === 'paid',
                                    'is-failed' => $payment->status === 'failed',
                                ])>{{ ['processing' => 'Diproses', 'paid' => 'Dibayar', 'failed' => 'Gagal/tertunda'][$payment->status] }} · Rp {{ number_format((float) $payment->amount, 2, ',', '.') }}</span> @if ($payment->paid_at)<small>{{ $payment->paid_at->format('d M Y') }}</small>@endif
                                @if ($payment->evidence_path && (auth()->user()->hasPermission('invoices.manage') || auth()->user()->hasPermission('invoices.reports')))
                                    <a class="internal-table-link" href="{{ route('vendor-invoices.payments.evidence.preview', [$invoice, $payment]) }}" target="_blank" rel="noopener">Lihat bukti</a>
                                @endif
                                @if ($payment->vendorBankAccount)
                                    @php($paymentAccountNumber = $payment->vendorBankAccount->accountNumberData())
                                    <br><small>Rekening: {{ $vendorBankOptions[$payment->vendorBankAccount->bank_code] ?? 'Bank tujuan lama' }} ·
                                        @if ($paymentAccountNumber['status'] === 'unreadable')
                                            tidak dapat dibaca · perlu diperbarui
                                        @elseif ($paymentAccountNumber['value'] !== null)
                                            •••• {{ substr($paymentAccountNumber['value'], -4) }}
                                        @else
                                            —
                                        @endif
                                    </small>
                                @endif
                            @endforeach
                        </td>
                        <td data-label="Tindakan">
                            @if (auth()->user()->hasPermission('invoices.manage'))
                                <div class="internal-action-group internal-vendor-invoice-actions">
                                    <a class="internal-table-link" href="{{ route('transactions.invoices.edit', [$transaction, $invoice]) }}">Kelola</a>
                                @if ($invoice->status !== 'cancelled' && $invoice->outstanding_amount !== null && (float) $invoice->outstanding_amount > 0)
                                    <a class="internal-table-link" href="{{ route('vendor-invoices.xendit-payouts.create', ['invoice' => $invoice, 'context' => request()->attributes->get('tab_auth_context')]) }}">Transfer</a>
                                @endif
                                </div>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="internal-table-empty" colspan="7">Belum ada biaya atau invoice yang dicatat.</td></tr>
                @endforelse
            </tbody></table></div>
            <p class="internal-field-help">Jika masih ada sisa tagihan, pilih Transfer dan periksa kembali rekening tujuan serta nominal sebelum mengirim.</p>
        </section>
    @endif
@endsection

@extends('layouts.workspace')

@section('title', 'Dashboard Internal')
@section('breadcrumb', 'DASHBOARD')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">{{ mb_strtoupper(auth()->user()->role->label()) }}</span>
            <h1>Dashboard internal</h1>
            <p>Ringkasan ini menampilkan data dan modul sesuai permission akun Anda.</p>
        </div>
        <div class="internal-heading-actions">
            @if ($canCreateTransactions)
                <a class="internal-button" href="{{ route('transactions.create') }}" data-open-internal-form data-modal-title="Buat jadwal pengangkutan">Buat pengangkutan</a>
            @endif
            @if ($canAccessWeighing || $canRecordWeighing || $canRequestWeighingCorrection)
                <a class="internal-button internal-button-secondary" href="{{ route('weighing.index') }}">Antrean timbang</a>
            @endif
            @if ($canAccessApprovals)
                <a class="internal-button internal-button-secondary" href="{{ route('supervisor.approvals.index') }}">Pemeriksaan</a>
            @endif
        </div>
    </div>

    @if ($isWeighingRole)
        <section class="internal-metric-grid" aria-label="Ringkasan status penimbangan">
            <article class="internal-metric"><span>Menunggu Tara</span><strong>{{ number_format($weighingMetricCounts['waiting_tare']) }}</strong><small>Belum dicatat</small></article>
            <article class="internal-metric"><span>Menunggu Verifikasi Tara</span><strong>{{ number_format($weighingMetricCounts['waiting_tare_verification']) }}</strong><small>Tara perlu diperiksa</small></article>
            <article class="internal-metric"><span>Menunggu Bruto</span><strong>{{ number_format($weighingMetricCounts['waiting_gross']) }}</strong><small>Siap setelah pemuatan</small></article>
            <article class="internal-metric"><span>Menunggu Verifikasi Bruto</span><strong>{{ number_format($weighingMetricCounts['waiting_gross_verification']) }}</strong><small>Bruto dan Netto perlu diperiksa</small></article>
            <article class="internal-metric"><span>Menunggu Persetujuan Supervisor</span><strong>{{ number_format($weighingMetricCounts['waiting_supervisor']) }}</strong><small>Bukan tindakan Petugas Timbang</small></article>
            <article class="internal-metric"><span>Disetujui</span><strong>{{ number_format($weighingMetricCounts['approved']) }}</strong><small>Final Supervisor</small></article>
        </section>

        <section class="internal-panel">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">PERLU DITINDAKLANJUTI</span><h2>Tindakan Petugas Timbang</h2></div></div>
            <div class="internal-table-wrap">
                <table class="internal-table">
                    <thead><tr><th>Prioritas</th><th>Nomor IML</th><th>Jadwal</th><th>Vendor</th><th>Polisi</th><th>Barang</th><th>Status</th><th>Tindakan berikutnya</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($weighingNeedAction as $transaction)
                            <tr>
                                <td data-label="Prioritas"><span class="internal-status-pill is-progress">{{ $loop->iteration }}</span></td>
                                <td data-label="Nomor IML"><strong>{{ $transaction->iml_number ?: 'Belum ada IML' }}</strong></td>
                                <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                                <td data-label="Polisi">{{ $transaction->vehicle->plate_number }}</td>
                                <td data-label="Barang">{{ $transaction->wasteType->name }}</td>
                                <td data-label="Status"><span class="internal-status-pill">{{ \App\Support\WeighingStatus::label($transaction) }}</span></td>
                                <td data-label="Tindakan berikutnya">{{ \App\Support\WeighingStatus::nextAction($transaction) }}</td>
                                <td data-label="Tindakan"><a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td class="internal-table-empty" colspan="9">Tidak ada transaksi penimbangan yang perlu ditindaklanjuti.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading"><div><span class="internal-eyebrow">DAFTAR PENIMBANGAN</span><h2>Semua transaksi timbang</h2></div></div>
            <form method="GET" action="{{ route('dashboard') }}" class="internal-filter-form" aria-label="Filter dashboard penimbangan">
                <label for="dashboard-weighing-search">Pencarian</label>
                <input id="dashboard-weighing-search" name="search" type="search" value="{{ $weighingSearch }}" placeholder="Nomor IML, vendor, polisi, atau barang">
                <label for="dashboard-weighing-status">Status</label>
                <select id="dashboard-weighing-status" name="status">
                    @foreach ($weighingStatusFilters as $value => $label)
                        <option value="{{ $value }}" @selected($selectedWeighingStatus === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="internal-button" type="submit">Terapkan</button>
            </form>
            <div class="internal-table-wrap">
                <table class="internal-table">
                    <thead><tr><th>Jadwal</th><th>Nomor IML</th><th>Vendor</th><th>Polisi</th><th>Barang</th><th>Status</th><th>Tindakan berikutnya</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($weighingList as $transaction)
                            <tr>
                                <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                <td data-label="Nomor IML"><strong>{{ $transaction->iml_number ?: 'Belum ada IML' }}</strong></td>
                                <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                                <td data-label="Polisi">{{ $transaction->vehicle->plate_number }}</td>
                                <td data-label="Barang">{{ $transaction->wasteType->name }}</td>
                                <td data-label="Status"><span class="internal-status-pill">{{ \App\Support\WeighingStatus::label($transaction) }}</span></td>
                                <td data-label="Tindakan berikutnya">{{ \App\Support\WeighingStatus::nextAction($transaction) }}</td>
                                <td data-label="Tindakan"><a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td class="internal-table-empty" colspan="8">Tidak ada transaksi sesuai filter penimbangan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="internal-pagination">{{ $weighingList->links() }}</div>
        </section>
    @endif

    @unless ($isWeighingRole)
    @if ($metrics !== [])
        <section class="internal-metric-grid" aria-label="Statistik sesuai hak akses">
            @foreach ($metrics as $metric)
                <article class="internal-metric">
                    <span>{{ $metric['label'] }}</span>
                    <strong>{{ number_format($metric['value']) }}</strong>
                    <small>{{ $metric['note'] }}</small>
                </article>
            @endforeach
        </section>
    @endif
    @endunless

    @if ($canViewReports && ! $isWeighingRole)
        <section class="internal-tonnage-summary">
            @foreach ($tonnageByCategory as $category => $totals)
                <article class="internal-tonnage-chart">
                    <span>Tonase disetujui · {{ $category }}</span>
                    <strong>{{ \App\Support\WeightFormatter::format($totals['actual']) }} Kg aktual</strong>
                    <div class="internal-chart-row"><span>Aktual</span><div class="internal-chart-track"><i class="is-actual" style="width: {{ $totals['actual_percent'] }}%"></i></div></div>
                    <div class="internal-chart-row"><span>Dokumen</span><div class="internal-chart-track"><i class="is-document" style="width: {{ $totals['document_percent'] }}%"></i></div></div>
                    <small>Dokumen {{ \App\Support\WeightFormatter::format($totals['document']) }} Kg · Selisih {{ \App\Support\WeightFormatter::format($totals['difference']) }} Kg</small>
                </article>
            @endforeach
            <p>Hanya transaksi yang telah disetujui yang dihitung. Semua nilai berat menggunakan kilogram (Kg); catatan lama tidak dikonversi.</p>
        </section>
    @endif

    @if ($canViewTransactions && ! $isWeighingRole)
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading">
                <div><span class="internal-eyebrow">PENGANGKUTAN</span><h2>Aktivitas pengangkutan</h2></div>
                <a class="internal-table-link" href="{{ route('transactions.index') }}">Semua pengangkutan</a>
            </div>
            <div class="internal-table-wrap">
                <table class="internal-table">
                    <thead><tr><th>Jadwal</th><th>Dibuat</th><th>Nomor transaksi</th><th>Vendor</th><th>Nama Barang</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($transactions as $transaction)
                            <tr>
                                <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                <td data-label="Dibuat">{{ $transaction->created_at ? $transaction->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H:i').' WIB' : '-' }}</td>
                                <td data-label="Nomor transaksi"><strong>{{ $transaction->transaction_number }}</strong></td>
                                <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                                <td data-label="Nama Barang">{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</td>
                                <td data-label="Status"><span class="internal-status-pill">{{ $transaction->status->label() }}</span></td>
                                <td data-label="Detail"><a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td class="internal-table-empty" colspan="7">Belum ada pengangkutan aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($canAccessWeighing && ! $isWeighingRole)
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading">
                <div><span class="internal-eyebrow">PENIMBANGAN</span><h2>Antrean siap ditimbang</h2></div>
                <a class="internal-table-link" href="{{ route('weighing.index') }}">Buka antrean</a>
            </div>
            <div class="internal-table-wrap">
                <table class="internal-table">
                    <thead><tr><th>Jadwal</th><th>Dibuat</th><th>Nomor transaksi</th><th>Vendor</th><th>Nama Barang</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($waitingForWeighing as $transaction)
                            <tr>
                                <td data-label="Jadwal">{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                <td data-label="Dibuat">{{ $transaction->created_at ? $transaction->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H:i').' WIB' : '-' }}</td>
                                <td data-label="Nomor transaksi"><strong>{{ $transaction->transaction_number }}</strong></td>
                                <td data-label="Vendor">{{ $transaction->vendor->name }}</td>
                                <td data-label="Nama Barang">{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</td>
                                <td data-label="Detail"><a class="internal-table-link" href="{{ route('transactions.show', $transaction) }}">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td class="internal-table-empty" colspan="6">Tidak ada antrean timbang saat ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($canAccessApprovals)
        <section class="internal-panel internal-section-gap">
            <div class="internal-panel-heading">
                <div><span class="internal-eyebrow">PERSETUJUAN</span><h2>Keputusan terbaru</h2></div>
                <a class="internal-table-link" href="{{ route('supervisor.approvals.index') }}">Buka antrean</a>
            </div>
            <div class="internal-table-wrap">
                <table class="internal-table">
                    <thead><tr><th>Waktu</th><th>Nomor transaksi</th><th>Vendor</th><th>Keputusan</th><th>Supervisor</th></tr></thead>
                    <tbody>
                        @forelse ($recentApprovals as $approval)
                            <tr>
                                <td data-label="Waktu">{{ $approval->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                <td data-label="Nomor transaksi"><a class="internal-table-link" href="{{ route('transactions.show', $approval->transaction) }}">{{ $approval->transaction->transaction_number }}</a></td>
                                <td data-label="Vendor">{{ $approval->transaction->vendor->name }}</td>
                                <td data-label="Keputusan">{{ $approval->decision->label() }}</td>
                                <td data-label="Supervisor">{{ $approval->approver->name }}</td>
                            </tr>
                        @empty
                            <tr><td class="internal-table-empty" colspan="5">Belum ada keputusan persetujuan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @unless ($canViewTransactions || $canManageDocuments || $canVerifyDocuments || $canAccessWeighing || $canRecordWeighing || $canRequestWeighingCorrection || $canAccessApprovals || $canViewReports || $canExportReports || $canManageInvoices || $canViewInvoiceReports)
        <div class="internal-empty"><strong>Belum ada modul yang diberikan kepada akun ini.</strong><p>Hubungi Administrator untuk meninjau permission akun atau role Anda.</p></div>
    @endunless
@endsection

@extends('guest_public.layouts.guest')

@section('title', 'Verifikasi Dokumen Pengangkutan')

@section('content')
    <section class="section section-soft transport-verification">
        <div class="container">
            <div class="section-heading">
                <div>
                    <div class="section-kicker">VERIFIKASI DOKUMEN</div>
                    <h1>Dokumen {{ $documentType }}</h1>
                    <p>Informasi verifikasi publik WASTERA</p>
                </div>
            </div>

            <article class="education-card transport-verification-card">
                @if ($isValid && $transaction)
                    <span class="category-pill pill-green">DOKUMEN VALID</span>
                    <h2>Dokumen terdaftar di WASTERA</h2>
                    <dl>
                        <dt>Jenis dokumen</dt>
                        <dd>{{ $documentType }}</dd>
                        <dt>Nomor transaksi</dt>
                        <dd>{{ $transaction->transaction_number }}</dd>
                        <dt>Nomor IML resmi</dt>
                        <dd>{{ $transaction->iml_number }}</dd>
                        <dt>Vendor pengangkut</dt>
                        <dd>{{ $documentSnapshot['vendor']['name'] ?: '—' }}</dd>
                        <dt>Tanggal pengangkutan</dt>
                        <dd>{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i') }} WIB</dd>
                        <dt>Nama Barang</dt>
                        <dd>{{ $documentSnapshot['waste_type']['name'] ?: '—' }} · {{ $documentSnapshot['waste_type']['category'] }}</dd>
                        <dt>Lokasi Asal</dt>
                        <dd>{{ $documentSnapshot['origin']['company_name'] ?: '—' }}</dd>
                        <dt>Alamat Lengkap</dt>
                        <dd>{{ $documentSnapshot['origin']['address'] ?: 'Alamat belum tersedia' }}</dd>
                        <dt>Lokasi Tujuan</dt>
                        <dd>{{ $documentSnapshot['destination']['company_name'] ?: '—' }}</dd>
                        <dt>Alamat tujuan</dt>
                        <dd>{{ $documentSnapshot['destination']['address'] ?: 'Alamat belum tersedia' }}</dd>
                        <dt>Jenis kendaraan</dt>
                        <dd>{{ $documentSnapshot['vehicle']['vehicle_type'] ?: '—' }}</dd>
                        <dt>Nomor polisi</dt>
                        <dd>{{ $documentSnapshot['vehicle']['plate_number'] ?: '—' }}</dd>
                        <dt>Nama sopir</dt>
                        <dd>{{ $documentSnapshot['driver']['name'] ?? '—' }}</dd>
                        <dt>Gudang</dt>
                        <dd>{{ $documentSnapshot['warehouse']['name'] ?? '—' }}</dd>
                        <dt>Status tahapan</dt>
                        <dd>{{ $transaction->status->label() }}</dd>
                    </dl>
                    <p>Halaman verifikasi hanya menampilkan informasi pengangkutan yang dapat dibagikan dan tidak mengubah status transaksi.</p>
                    @if ($documentType === 'IML')
                        <div class="transport-verification-actions" aria-label="Tindakan IML">
                            <a
                                class="internal-button"
                                href="{{ route('documents.public-iml-download', ['token' => request()->route('token'), 'inline' => 1]) }}"
                                target="_blank"
                                rel="noopener"
                                data-public-iml-print
                                data-label="Cetak IML"
                            >Cetak IML</a>
                            <a class="internal-button internal-button-secondary" href="{{ route('documents.public-iml-download', ['token' => request()->route('token')]) }}">Unduh PDF</a>
                        </div>
                    @endif
                @else
                    <span class="category-pill pill-amber">DOKUMEN TIDAK VALID</span>
                    <h2>Verifikasi tidak dapat dilakukan</h2>
                    <p>{{ $invalidReason }}</p>
                    <p>Tidak ada informasi transaksi yang ditampilkan.</p>
                @endif
            </article>
        </div>
    </section>
@endsection

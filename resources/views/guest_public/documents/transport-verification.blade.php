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
                        <dt>Vendor</dt>
                        <dd>{{ $transaction->vendor->name }}</dd>
                        <dt>Tanggal pengangkutan</dt>
                        <dd>{{ $transaction->scheduled_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i') }} WIB</dd>
                        <dt>Jenis limbah</dt>
                        <dd>{{ $transaction->wasteType->name }} · {{ $transaction->wasteType->category }}</dd>
                        <dt>Asal pengangkutan</dt>
                        <dd>{{ $transaction->origin->name }}</dd>
                        <dt>Tujuan pengangkutan</dt>
                        <dd>{{ $transaction->destination->name }}</dd>
                        <dt>Kendaraan</dt>
                        <dd>{{ $transaction->vehicle->plate_number }}{{ $transaction->vehicle->vehicle_type ? ' · '.$transaction->vehicle->vehicle_type : '' }}</dd>
                        <dt>Status tahapan</dt>
                        <dd>{{ $transaction->status->label() }}</dd>
                    </dl>
                    <p>Halaman verifikasi hanya menampilkan informasi pengangkutan yang dapat dibagikan dan tidak mengubah status transaksi.</p>
                    @if ($documentType === 'IML')
                        <div class="transport-verification-actions" aria-label="Tindakan IML">
                            <button class="internal-button" type="button" data-print-page>Cetak IML</button>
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

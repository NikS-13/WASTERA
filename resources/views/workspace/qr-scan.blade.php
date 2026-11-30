@extends('layouts.workspace')

@section('title', 'Scan QR IML')
@section('breadcrumb', 'PENGANGKUTAN / SCAN QR')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">IDENTIFIKASI PENGANGKUTAN</span>
            <h1>Scan QR Code IML</h1>
            <p>Arahkan kamera ke QR Code transaksi atau masukkan nomor IML secara manual. Pemindaian hanya mengidentifikasi transaksi; berat tetap dicatat di form penimbangan.</p>
        </div>
    </div>

    <section class="internal-panel internal-qr-scan-panel" data-qr-scanner
        data-resolve-url="{{ route('qr-scan.resolve', [], false) }}"
        data-arrival-url="{{ route('qr-scan.arrival', [], false) }}">
        <div class="internal-panel-heading">
            <div><span class="internal-eyebrow">PEMINDAIAN KAMERA</span><h2>Posisikan QR di dalam bingkai</h2></div>
            <button class="internal-button internal-button-secondary" type="button" data-camera-toggle aria-pressed="false">Nyalakan kamera</button>
        </div>
        <p class="internal-field-help">Kamera baru meminta izin saat tombol dinyalakan. Akses kamera browser memerlukan koneksi HTTPS atau localhost.</p>
        <div class="internal-qr-camera-frame">
            <div id="qr-reader" aria-label="Pratinjau kamera untuk scan QR"></div>
            <span class="internal-qr-camera-guide" aria-hidden="true"></span>
        </div>
        <p class="internal-qr-camera-status" data-camera-status role="status" aria-live="polite">Kamera belum dinyalakan.</p>

        <form class="internal-qr-manual-form" data-qr-lookup>
            @csrf
            <label for="qr-scan-code">Nomor IML atau hasil QR</label>
            <div class="internal-qr-manual-row">
                <input id="qr-scan-code" name="code" type="text" maxlength="160" autocomplete="off" placeholder="Masukkan nomor IML" value="{{ request()->query('code') }}" required>
                <button class="internal-button" type="submit" data-lookup-button>Periksa transaksi</button>
            </div>
        </form>

        <div class="internal-alert is-error" data-scan-error role="alert" hidden></div>
        <div class="internal-qr-result" data-scan-result hidden>
            <div class="internal-panel-heading">
                <div><span class="internal-eyebrow">HASIL PEMINDAIAN</span><h2 data-result-transaction></h2></div>
                <span class="internal-status-pill" data-result-status></span>
            </div>
            <div class="internal-qr-result-grid">
                <div><span>Nomor IML</span><strong data-result-iml></strong></div>
                <div><span>Vendor</span><strong data-result-vendor></strong></div>
                <div><span>Kendaraan</span><strong data-result-vehicle></strong></div>
                <div><span>Jenis limbah</span><strong data-result-waste></strong></div>
                <div><span>Jadwal</span><strong data-result-schedule></strong></div>
            </div>
            <div class="internal-alert is-warning" data-date-warning hidden>Perhatian: tanggal pemindaian WIB berbeda dari tanggal jadwal. Transaksi tetap dapat diproses sesuai status dan kewenangan yang berlaku.</div>
            <div class="internal-alert is-warning" data-completed-warning hidden>Transaksi ini sudah selesai dan tidak dapat digunakan untuk membuat penimbangan baru.</div>
            <div class="internal-alert is-warning" data-stage-message hidden></div>
            <div class="internal-action-toolbar">
                <a class="internal-button internal-button-secondary" data-detail-link hidden>Lihat detail transaksi</a>
                <a class="internal-button" data-weighing-link hidden></a>
                <button class="internal-button" type="button" data-arrival-button hidden>Catat kedatangan melalui scan</button>
            </div>
            <p class="internal-qr-arrival-status" data-arrival-status role="status" aria-live="polite" hidden></p>
        </div>
    </section>
@endsection

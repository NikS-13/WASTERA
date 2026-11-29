@extends('layouts.admin')

@section('title', 'Pengingat Invoice Vendor')
@section('breadcrumb', 'PENGATURAN / PENGINGAT INVOICE')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">PENGATURAN PEMBAYARAN</span>
            <h1>Pengingat jatuh tempo invoice</h1>
            <p>Pengingat dikirim ke Petugas Operasional dan Supervisor yang memiliki akses laporan invoice.</p>
        </div>
        <a class="internal-button internal-button-secondary" href="{{ route('admin.dashboard') }}">Kembali</a>
    </div>

    <section class="internal-panel internal-form-panel">
        <div class="invoice-step-guide">
            <strong>Jadwal bawaan</strong>
            <p>Pengingat diberikan beberapa hari sebelum jatuh tempo, pada tanggal jatuh tempo, lalu berulang sesuai jarak hari yang Anda tentukan selama masih ada sisa tagihan.</p>
            <p>Pengingat dibuat setiap hari pukul 09.00 WIB. Perubahan jadwal berlaku untuk pengingat yang belum dikirim. Pembayaran yang sudah lunas tidak lagi menerima pengingat.</p>
        </div>
        <form method="POST" action="{{ route('admin.vendor-invoice-reminders.update') }}">
            @csrf
            @method('PUT')
            <div class="internal-form-grid">
                <div class="internal-field">
                    <label for="days-before-due">Ingatkan berapa hari sebelum jatuh tempo</label>
                    <div class="internal-money-input"><input id="days-before-due" name="days_before_due" type="number" min="1" max="30" value="{{ old('days_before_due', $settings->days_before_due) }}" required><span>hari</span></div>
                    <small class="internal-field-help">Bawaan: 3 hari sebelum jatuh tempo.</small>
                    @error('days_before_due')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="overdue-interval-days">Ulangi pengingat jika terlambat</label>
                    <div class="internal-money-input"><input id="overdue-interval-days" name="overdue_interval_days" type="number" min="1" max="30" value="{{ old('overdue_interval_days', $settings->overdue_interval_days) }}" required><span>hari sekali</span></div>
                    <small class="internal-field-help">Bawaan: setiap 7 hari selama tagihan belum lunas.</small>
                    @error('overdue_interval_days')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field internal-field-full">
                    <input type="hidden" name="remind_on_due_date" value="0">
                    <label class="invoice-reminder-checkbox"><input id="remind-on-due-date" name="remind_on_due_date" type="checkbox" value="1" @checked(old('remind_on_due_date', $settings->remind_on_due_date))> Kirim pengingat pada tanggal jatuh tempo</label>
                    @error('remind_on_due_date')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="internal-form-actions">
                <button class="internal-button" type="submit">Simpan pengaturan pengingat</button>
            </div>
        </form>
    </section>
@endsection

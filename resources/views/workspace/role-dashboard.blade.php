@extends('layouts.workspace')

@section('title', 'Ruang Kerja')
@section('breadcrumb', 'RINGKASAN')

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">{{ mb_strtoupper($role->label()) }}</span><h1>Ruang kerja</h1><p>Anda Login menggunakan akun dengan peran {{ $role->label() }}.</p></div>
    </div>
    <section class="internal-panel internal-role-empty">
        <span class="internal-empty-mark" aria-hidden="true">○</span>
        <span class="internal-eyebrow">MODUL OPERASIONAL BELUM AKTIF</span>
        <h2>Fondasi akses sudah tersedia</h2>
        <p>Hak akses akun Anda telah dibatasi sesuai peran. Antrean pengangkutan, penimbangan, dan persetujuan akan muncul setelah modul operasional terkait dibangun dan data tersedia.</p>
        <a class="internal-text-link" href="{{ route('guest.home') }}">Kembali ke website publik</a>
    </section>
@endsection

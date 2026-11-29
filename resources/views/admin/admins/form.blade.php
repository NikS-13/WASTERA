@extends('layouts.admin')

@section('title', $admin->exists ? 'Edit Admin' : 'Tambah Admin')
@section('breadcrumb', 'ADMINISTRASI / KELOLA ADMIN / '.($admin->exists ? 'EDIT' : 'TAMBAH'))

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">ADMINISTRASI AKUN</span>
            <h1>{{ $admin->exists ? 'Edit Admin' : 'Tambah Admin' }}</h1>
            <p>Atur profil dan akses Administrator per modul. Perubahan hak akses Admin Utama selain yang pertama harus mendapat persetujuan Admin Utama pertama.</p>
        </div>
        <a class="internal-button internal-button-secondary" href="{{ route('admin.admins.index') }}">Kembali</a>
    </div>

    <section class="internal-panel internal-form-panel">
        @include('admin.admins._form')
    </section>
@endsection

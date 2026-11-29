@extends($layout)

@section('title', 'Profil Pengguna')
@section('breadcrumb', 'PROFIL')

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">AKUN INTERNAL</span><h1>Profil pengguna</h1><p>Informasi akun ini dikelola oleh Administrator sistem.</p></div>
    </div>
    <section class="internal-panel">
        <dl class="internal-detail-grid">
            <div><dt>Nama</dt><dd>{{ $user->name }}</dd></div>
            <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
            <div><dt>Role</dt><dd>{{ $user->role->label() }}</dd></div>
            <div><dt>Status akun</dt><dd>{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</dd></div>
        </dl>
        <p class="internal-field-help">Perubahan data profil belum tersedia. Hubungi Administrator jika data akun perlu diperbarui.</p>
    </section>
@endsection

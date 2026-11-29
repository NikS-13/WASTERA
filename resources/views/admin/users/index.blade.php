@extends('layouts.admin')

@section('title', 'Kelola Pengguna')
@section('breadcrumb', 'PENGGUNA')

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">ADMINISTRASI AKUN</span><h1>Kelola Pengguna</h1><p>Atur akses dan peran petugas. Akun dinonaktifkan, bukan dihapus, agar jejak audit dan transaksi tetap utuh.</p></div>
        @if (auth()->user()->hasPermission('users.create'))
            <a class="internal-button" href="{{ route('admin.users.create') }}" data-open-user-create-dialog>Tambah pengguna</a>
        @endif
    </div>

    <section class="internal-panel">
        <form class="internal-filter" method="GET" action="{{ route('admin.users.index') }}">
            <label class="sr-only" for="user-search">Cari nama atau email</label>
            <input id="user-search" name="q" type="search" value="{{ request('q') }}" placeholder="Cari nama atau email">
            <label class="sr-only" for="user-filter-role">Filter peran</label>
            <select id="user-filter-role" name="role">
                <option value="">Semua peran</option>
                @foreach ($roles as $value => $label)
                    <option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <label class="sr-only" for="user-status">Filter status</label>
            <select id="user-status" name="status">
                <option value="">Semua status</option>
                <option value="active" @selected(request('status') === 'active')>Aktif</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
            </select>
            <button class="internal-button internal-button-secondary" type="submit">Terapkan</button>
        </form>

        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Hak akses</th><th>Status</th><th class="internal-actions-heading">Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td data-label="Nama"><strong>{{ $user->name }}</strong></td>
                            <td data-label="Email">{{ $user->email }}</td>
                            <td data-label="Peran"><span class="internal-role-pill">{{ $user->role->label() }}</span></td>
                            <td data-label="Hak akses">
                                @if ($user->permissionOverrides()->exists())
                                    {{ count($user->effectivePermissionKeys()) }} permission khusus
                                @else
                                    Mengikuti role ({{ count($user->effectivePermissionKeys()) }} permission)
                                @endif
                            </td>
                            <td data-label="Status"><span @class(['internal-status-pill', 'is-active' => $user->is_active, 'is-inactive' => ! $user->is_active])>{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td data-label="Tindakan">
                                <div class="internal-action-group">
                                    @if (auth()->user()->hasPermission('users.update'))
                                        <a class="internal-table-link" href="{{ route('admin.users.edit', $user) }}" data-open-internal-form data-modal-url="{{ route('admin.users.index', ['edit' => $user->getKey()]) }}" data-modal-title="Edit pengguna {{ $user->name }}">Edit</a>
                                        <form method="POST" action="{{ route('admin.users.password-reset', $user) }}" data-confirm="Kirim tautan reset kata sandi ke {{ $user->email }}?">
                                            @csrf
                                            <button class="internal-table-link" type="submit">Kirim reset</button>
                                        </form>
                                    @endif
                                    @if (auth()->user()->hasPermission('users.deactivate'))
                                        <form method="POST" action="{{ route('admin.users.status', $user) }}" data-confirm="{{ $user->is_active ? 'Nonaktifkan akun ini?' : 'Aktifkan akun ini?' }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="internal-table-link" type="submit">{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="6">Tidak ada pengguna yang cocok dengan filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="internal-pagination">{{ $users->links() }}</div>
    </section>

    @if (auth()->user()->hasPermission('users.create'))
        <dialog
            class="internal-modal user-account-modal"
            id="user-create-dialog"
            aria-labelledby="user-create-title"
            data-user-create-dialog
            @if ($showCreateModal) data-open-user-create-on-load @endif
        >
            <div class="internal-modal-shell">
                <div class="internal-modal-heading">
                    <div>
                        <span class="internal-eyebrow">ADMINISTRASI AKUN</span>
                        <h2 id="user-create-title">Tambah pengguna</h2>
                    </div>
                    <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-user-create-dialog>&times;</button>
                </div>
                @include('admin.users._form', [
                    'user' => $createUser,
                    'roles' => $roles,
                    'permissionGroupsByRole' => $permissionGroupsByRole,
                    'roleAccessDefaults' => $roleAccessDefaults,
                    'selectedModules' => $createSelectedModules,
                    'formId' => 'user-create',
                    'context' => 'create',
                    'closeDialogAttribute' => 'data-close-user-create-dialog',
                ])
            </div>
        </dialog>
    @endif

    @if ($editingUser && auth()->user()->hasPermission('users.update'))
        <dialog
            class="internal-modal user-account-modal"
            id="user-edit-dialog"
            aria-labelledby="user-edit-title"
            data-user-edit-dialog
            @if ($showEditModal) data-open-user-edit-on-load @endif
        >
            <div class="internal-modal-shell">
                <div class="internal-modal-heading">
                    <div>
                        <span class="internal-eyebrow">ADMINISTRASI AKUN</span>
                        <h2 id="user-edit-title">Edit pengguna</h2>
                    </div>
                    <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-user-edit-dialog>&times;</button>
                </div>
                @include('admin.users._form', [
                    'user' => $editingUser,
                    'roles' => $roles,
                    'permissionGroupsByRole' => $permissionGroupsByRole,
                    'roleAccessDefaults' => $roleAccessDefaults,
                    'selectedModules' => $editSelectedModules,
                    'formId' => 'user-edit-'.$editingUser->getKey(),
                    'context' => 'edit',
                    'closeDialogAttribute' => 'data-close-user-edit-dialog',
                ])
            </div>
        </dialog>
    @endif
@endsection

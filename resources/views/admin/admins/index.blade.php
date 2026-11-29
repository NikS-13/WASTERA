@extends('layouts.admin')

@section('title', 'Kelola Admin')
@section('breadcrumb', 'ADMINISTRASI / KELOLA ADMIN')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">ADMINISTRASI AKUN</span>
            <h1>Kelola Admin</h1>
            <p>Buat dan atur akses Administrator. Akun dinonaktifkan, bukan dihapus, agar jejak audit tetap utuh.</p>
        </div>
        <a class="internal-button" href="{{ route('admin.admins.create') }}" data-open-admin-create-dialog>Tambah Admin</a>
    </div>

    @if ($accessChangeRequests->isNotEmpty())
        <section class="internal-panel admin-access-requests" aria-labelledby="access-requests-heading">
            <div class="internal-panel-heading">
                <div>
                    <span class="internal-eyebrow">PERSETUJUAN AKSES</span>
                    <h2 id="access-requests-heading">Permintaan hak akses</h2>
                    <p>{{ auth()->user()->is_primary_admin ? 'Tinjau perubahan sebelum akses diterapkan.' : 'Perubahan akses menunggu Admin Utama pertama.' }}</p>
                </div>
                <span class="internal-status-pill">{{ $accessChangeRequests->count() }} menunggu</span>
            </div>
            <div class="admin-access-request-list">
                @foreach ($accessChangeRequests as $accessChangeRequest)
                    @php($changes = $accessChangeRequest->requested_changes ?? [])
                    <article class="admin-access-request">
                        <div>
                            <strong>
                                @if ($accessChangeRequest->change_type === 'role_permissions')
                                    {{ $accessChangeRequest->targetRole?->name ?? $accessChangeRequest->target_role_key }} · Hak Akses
                                @else
                                    {{ $accessChangeRequest->targetUser?->name ?? 'Akun baru' }}
                                    <small>{{ $accessChangeRequest->targetUser?->email }}</small>
                                @endif
                            </strong>
                            <p>
                                Diminta oleh {{ $accessChangeRequest->requester?->name ?? 'Admin' }}.
                                @if ($accessChangeRequest->change_type === 'admin_access')
                                    Modul: {{ implode(', ', \App\Support\AdminPermissionModules::labelsFor($changes['modules'] ?? [])) ?: 'tanpa modul tambahan' }}.
                                    · {{ ! empty($changes['is_super_admin']) ? 'Admin Utama' : 'Admin biasa' }}
                                    · {{ ! empty($changes['is_active']) ? 'Aktif' : 'Nonaktif' }}
                                @elseif ($accessChangeRequest->change_type === 'user_access')
                                    Role: {{ \App\Enums\Role::tryFrom($changes['role'] ?? '')?->label() ?? 'Tidak berubah' }}
                                    · {{ ! empty($changes['is_active']) ? 'Aktif' : 'Nonaktif' }}
                                    @if (($changes['permission_mode'] ?? '') === 'custom')
                                        <br>Permission: {{ collect($changes['permissions'] ?? [])->map(fn ($key) => $permissionLabels[$key] ?? $key)->implode(', ') ?: 'tidak ada' }}
                                    @endif
                                @else
                                    Permission role: {{ collect($changes['permissions'] ?? [])->map(fn ($key) => $permissionLabels[$key] ?? $key)->implode(', ') ?: 'tidak ada' }}
                                @endif
                            </p>
                        </div>
                        @if (auth()->user()->is_primary_admin)
                            <div class="internal-action-group">
                                <form method="POST" action="{{ route('admin.access-requests.approve', $accessChangeRequest) }}">
                                    @csrf
                                    <button class="internal-table-link" type="submit">Setujui</button>
                                </form>
                                <form method="POST" action="{{ route('admin.access-requests.reject', $accessChangeRequest) }}">
                                    @csrf
                                    <button class="internal-table-link internal-danger-link" type="submit">Tolak</button>
                                </form>
                            </div>
                        @else
                            <span class="internal-status-pill">Menunggu Admin Utama</span>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="internal-panel">
        <form class="internal-filter" method="GET" action="{{ route('admin.admins.index') }}">
            <label class="sr-only" for="admin-search">Cari nama atau email</label>
            <input id="admin-search" name="q" type="search" value="{{ request('q') }}" placeholder="Cari nama atau email">
            <label class="sr-only" for="admin-status">Filter status</label>
            <select id="admin-status" name="status">
                <option value="">Semua status</option>
                <option value="active" @selected(request('status') === 'active')>Aktif</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
            </select>
            <button class="internal-button internal-button-secondary" type="submit">Terapkan</button>
        </form>

        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Nama</th><th>Email</th><th>Jenis Admin</th><th>Akses menu</th><th>Status</th><th class="internal-actions-heading">Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($admins as $admin)
                        <tr>
                            <td data-label="Nama"><strong>{{ $admin->name }}</strong></td>
                            <td data-label="Email">{{ $admin->email }}</td>
                            <td data-label="Jenis Admin">
                                @if ($admin->is_super_admin)
                                    <div class="admin-kind-cell">
                                        <span class="admin-primary-label" title="{{ $admin->is_primary_admin ? 'Admin Utama pertama — akses tidak dapat dibatasi' : 'Admin Utama' }}">ADMIN UTAMA</span>
                                        @if ($admin->is_primary_admin)
                                            <small class="admin-primary-caption">Akun Pertama</small>
                                        @endif
                                    </div>
                                @else
                                    <span class="internal-role-pill">ADMIN BIASA</span>
                                @endif
                            </td>
                            <td data-label="Akses menu">
                                @if ($admin->is_super_admin)
                                    Bypass permission
                                @else
                                    {{ count($admin->effectivePermissionKeys()) }} permission
                                @endif
                            </td>
                            <td data-label="Status"><span @class(['internal-status-pill', 'is-active' => $admin->is_active, 'is-inactive' => ! $admin->is_active])>{{ $admin->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td data-label="Tindakan">
                                <div class="internal-action-group">
                                    @if (! $admin->is_primary_admin || auth()->user()->is_primary_admin)
                                        <a class="internal-table-link" href="{{ route('admin.admins.edit', $admin) }}" data-open-internal-form data-modal-url="{{ route('admin.admins.index', ['edit' => $admin->getKey()]) }}" data-modal-title="Edit Admin {{ $admin->name }}">Edit</a>
                                        <form method="POST" action="{{ route('admin.admins.password-reset', $admin) }}" data-confirm="Kirim tautan reset kata sandi ke {{ $admin->email }}?">
                                            @csrf
                                            <button class="internal-table-link" type="submit">Kirim reset</button>
                                        </form>
                                    @else
                                        <span class="internal-field-help">Hanya Admin Utama pertama yang dapat mengelola akun ini.</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="6">Belum ada akun Administrator.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="internal-pagination">{{ $admins->links() }}</div>
    </section>

    <dialog
        class="internal-modal admin-account-modal admin-create-modal"
        id="admin-create-dialog"
        aria-labelledby="admin-create-title"
        data-admin-create-dialog
        @if ($showCreateModal) data-open-admin-create-on-load @endif
    >
        <div class="internal-modal-shell">
            <div class="internal-modal-heading">
                <div>
                    <span class="internal-eyebrow">ADMINISTRASI AKUN</span>
                    <h2 id="admin-create-title">Tambah Admin</h2>
                </div>
                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-admin-create-dialog>&times;</button>
            </div>
            @include('admin.admins._form', [
                'admin' => $createAdmin,
                'permissionModules' => $permissionModules,
                'formId' => 'admin-create',
                'isModal' => true,
                'closeDialogAttribute' => 'data-close-admin-create-dialog',
            ])
        </div>
    </dialog>

    @if ($editingAdmin)
        <dialog
            class="internal-modal admin-account-modal"
            id="admin-edit-dialog"
            aria-labelledby="admin-edit-title"
            data-admin-edit-dialog
            @if ($showEditModal) data-open-admin-edit-on-load @endif
        >
            <div class="internal-modal-shell">
                <div class="internal-modal-heading">
                    <div>
                        <span class="internal-eyebrow">ADMINISTRASI AKUN</span>
                        <h2 id="admin-edit-title">Edit Admin</h2>
                    </div>
                    <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-admin-edit-dialog>&times;</button>
                </div>
                @include('admin.admins._form', [
                    'admin' => $editingAdmin,
                    'permissionModules' => $permissionModules,
                    'selectedModules' => $editSelectedModules,
                    'isPrimaryTarget' => $editingAdmin->is_primary_admin,
                    'isFirstAdmin' => false,
                    'canChangePrimaryStatus' => true,
                    'formId' => 'admin-edit-'.$editingAdmin->getKey(),
                    'isModal' => true,
                    'closeDialogAttribute' => 'data-close-admin-edit-dialog',
                ])
            </div>
        </dialog>
    @endif
@endsection

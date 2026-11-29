@extends('layouts.admin')

@section('title', 'Hak Akses Role')
@section('breadcrumb', 'ADMINISTRASI / HAK AKSES ROLE')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">ROLE-BASED ACCESS CONTROL</span>
            <h1>Hak akses role</h1>
            <p>Atur permission bawaan untuk setiap role. Perubahan berlaku pada permintaan berikutnya bagi akun yang mengikuti permission role.</p>
        </div>
        @if (auth()->user()->hasPermission('users.view'))
            <a class="internal-button internal-button-secondary" href="{{ route('admin.users.index') }}">Kelola pengguna</a>
        @endif
    </div>

    @foreach ($roles as $role)
        @php($grantedPermissionKeys = $role->permissions->pluck('key')->all())
        <section class="internal-panel internal-form-panel internal-section-gap">
            <div class="internal-panel-heading">
                <div>
                    <span class="internal-eyebrow">{{ $role->is_system ? 'ROLE SISTEM' : 'ROLE KUSTOM' }}</span>
                    <h2>{{ $role->name }}</h2>
                    @if ($role->description)
                        <p>{{ $role->description }}</p>
                    @endif
                </div>
                <span class="internal-status-pill">{{ count($grantedPermissionKeys) }} permission</span>
                @if ($canManagePermissions)
                    <button class="internal-button internal-button-secondary" type="button" data-open-dialog="role-permissions-dialog-{{ $role->id }}">Ubah hak akses</button>
                @endif
            </div>
            <dialog class="internal-modal role-permissions-modal" id="role-permissions-dialog-{{ $role->id }}" aria-labelledby="role-permissions-title-{{ $role->id }}" @if ($errors->any() && old('_modal_context') === 'role-permissions-'.$role->id) data-open-on-load @endif>
                <div class="internal-modal-shell">
                    <div class="internal-modal-heading">
                        <div><span class="internal-eyebrow">HAK AKSES ROLE</span><h2 id="role-permissions-title-{{ $role->id }}">Ubah hak akses {{ $role->name }}</h2></div>
                        <button class="internal-modal-close" type="button" aria-label="Tutup hak akses" data-close-dialog>&times;</button>
                    </div>
                    <form method="POST" action="{{ route('admin.roles.update', $role) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="_modal_context" value="role-permissions-{{ $role->id }}">
                <div class="internal-permission-groups">
                    @foreach ($permissionGroups as $group => $permissions)
                        <fieldset class="internal-permission-group">
                            <legend>{{ $group }}</legend>
                            @foreach ($permissions as $permission)
                                @php($isGranted = in_array($permission->key, $grantedPermissionKeys, true))
                                @php($canGrant = in_array($permission->key, $availablePermissionKeys, true))
                                <label class="internal-permission-option">
                                    <input
                                        type="checkbox"
                                        name="permissions[]"
                                        value="{{ $permission->key }}"
                                        @checked($isGranted)
                                        @disabled(! $canManagePermissions || $permission->is_administrator_only || (! $isGranted && ! $canGrant))
                                    >
                                    <span>{{ $permission->label }}@if ($permission->is_administrator_only)<small> · Administrator saja</small>@endif</span>
                                </label>
                                @if ($role->key === 'admin' && $permission->is_administrator_only && $isGranted)
                                    <input type="hidden" name="permissions[]" value="{{ $permission->key }}">
                                @endif
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>
                @error('permissions')<div class="internal-alert is-error">{{ $message }}</div>@enderror
                @error('permissions.*')<div class="internal-alert is-error">{{ $message }}</div>@enderror
                @if ($canManagePermissions)
                    <div class="internal-form-actions">
                        <button class="internal-button" type="submit">Simpan permission {{ $role->name }}</button>
                        <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                    </div>
                @endif
                    </form>
                </div>
            </dialog>
        </section>
    @endforeach
@endsection

@extends('layouts.admin')

@section('title', $user->exists ? 'Edit Pengguna' : 'Tambah Pengguna')
@section('breadcrumb', 'PENGGUNA / '.($user->exists ? 'EDIT' : 'TAMBAH'))

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">ADMINISTRASI AKUN</span><h1>{{ $user->exists ? 'Edit pengguna' : 'Tambah pengguna' }}</h1><p>Berikan peran sesuai tanggung jawab. Akun baru dibuat aktif tanpa hak Administrator.</p></div>
        <a class="internal-button internal-button-secondary" href="{{ route('admin.users.index') }}">Kembali</a>
    </div>

    <section class="internal-panel internal-form-panel">
        <form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}">
            @csrf
            @if ($user->exists)
                @method('PUT')
            @endif
            <div class="internal-form-grid">
                <div class="internal-field">
                    <label for="user-name">Nama lengkap</label>
                    <input id="user-name" name="name" type="text" value="{{ old('name', $user->name) }}" maxlength="255" autocomplete="name" required>
                    <small class="internal-field-help">Nama orang yang menggunakan akun ini.</small>
                    @error('name')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="user-email">Email</label>
                    <input id="user-email" name="email" type="email" value="{{ old('email', $user->email) }}" maxlength="255" autocomplete="email" required>
                    <small class="internal-field-help">Alamat email harus valid dan belum digunakan akun lain.</small>
                    @error('email')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="user-role">Peran</label>
                    <select id="user-role" name="role" required>
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}" @selected(old('role', $user->role?->value ?? \App\Enums\Role::Operational->value) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small class="internal-field-help">Pilih salah satu dari empat role sesuai tugas pengguna. Akun Administrator dikelola di menu terpisah.</small>
                    @error('role')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="user-password">{{ $user->exists ? 'Kata sandi baru (opsional)' : 'Kata sandi sementara' }}</label>
                    <input id="user-password" name="password" type="password" autocomplete="new-password" minlength="12" @required(! $user->exists)>
                    <small>{{ $user->exists ? 'Biarkan kosong untuk mempertahankan kata sandi. Pengguna dapat meminta tautan reset melalui halaman Login.' : 'Minimal 12 karakter. Pengguna sebaiknya menggantinya melalui tautan reset setelah Login.' }}</small>
                    @error('password')<small class="internal-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="internal-field">
                    <label for="user-password-confirmation">Konfirmasi kata sandi{{ $user->exists ? ' baru' : '' }}</label>
                    <input id="user-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" @required(! $user->exists)>
                    <small class="internal-field-help">Ketik ulang kata sandi sementara yang sama.</small>
                </div>
            </div>
            <section class="internal-permission-section" aria-labelledby="permission-heading">
                <div>
                    <span class="internal-eyebrow">HAK AKSES PER AKUN</span>
                    <h2 id="permission-heading">Atur akses modul akun</h2>
                    <p>Akun dapat mengikuti permission role atau menggunakan daftar permission khusus. Mode khusus berlaku untuk akun ini saja.</p>
                    <p class="internal-field-help">Permission membatasi menu dan tindakan yang dapat digunakan. Berikan hanya sesuai tanggung jawab; akses persetujuan khusus Supervisor.</p>
                </div>
                <p class="internal-field-help" data-admin-permission-notice hidden>Permission administrasi inti mengikuti role Administrator. Permission operasional tetap harus diberikan secara eksplisit.</p>
                @error('permission_mode')<small class="internal-field-error">{{ $message }}</small>@enderror
                @error('permissions')<div class="internal-alert is-error">{{ $message }}</div>@enderror
                @error('permissions.*')<div class="internal-alert is-error">{{ $message }}</div>@enderror
                <fieldset class="internal-permission-mode">
                    <legend>Mode hak akses</legend>
                    <label class="internal-permission-option">
                        <input type="radio" name="permission_mode" value="role" @checked(old('permission_mode', $permissionMode) === 'role')>
                        <span>Ikuti permission role</span>
                    </label>
                    <label class="internal-permission-option">
                        <input type="radio" name="permission_mode" value="custom" @checked(old('permission_mode', $permissionMode) === 'custom')>
                        <span>Atur khusus akun</span>
                    </label>
                </fieldset>
                <div class="internal-permission-groups">
                    @foreach ($permissionGroups as $group => $permissions)
                        <fieldset class="internal-permission-group">
                            <legend>{{ $group }}</legend>
                            @foreach ($permissions as $permission)
                                @php($isSelected = in_array($permission->key, old('permissions', $selectedPermissions), true))
                                @php($canAssign = in_array($permission->key, $availablePermissionKeys, true))
                                <label class="internal-permission-option" data-permission-option data-administrator-only="{{ $permission->is_administrator_only ? 'true' : 'false' }}">
                                    <input
                                        type="checkbox"
                                        name="permissions[]"
                                        value="{{ $permission->key }}"
                                        @checked($isSelected)
                                        @disabled(($permission->is_administrator_only && $user->role?->value !== \App\Enums\Role::Admin->value) || (! $canAssign && (! $user->exists || ! $isSelected)))
                                    >
                                    <span>{{ $permission->label }}@if ($permission->is_administrator_only)<small> · Administrator saja</small>@endif</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>
            </section>
            <div class="internal-form-actions"><button class="internal-button" type="submit">{{ $user->exists ? 'Simpan perubahan' : 'Buat pengguna' }}</button></div>
        </form>
    </section>
@endsection

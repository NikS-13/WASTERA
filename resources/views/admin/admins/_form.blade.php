@php($selectedModulesForForm = old('modules', $selectedModules ?? []))
@php($primaryTarget = $isPrimaryTarget ?? false)
@php($firstAdmin = $isFirstAdmin ?? false)
@php($canChangePrimary = $canChangePrimaryStatus ?? auth()->user()->is_primary_admin)
@php($formId = $formId ?? ($admin->exists ? 'admin-edit-'.$admin->getKey() : 'admin-create'))

<form
    method="POST"
    action="{{ $admin->exists ? route('admin.admins.update', $admin) : route('admin.admins.store') }}"
    data-admin-access-form
    @if (isset($closeDialogAttribute)) data-async-internal-action="1" @endif
    @if ($primaryTarget || $firstAdmin) data-primary-locked @endif
>
    @csrf
    @if ($admin->exists)
        @method('PUT')
        <input type="hidden" name="admin_form_context" value="edit">
        <input type="hidden" name="admin_form_admin_id" value="{{ $admin->getKey() }}">
    @else
        <input type="hidden" name="admin_form_context" value="create">
    @endif

    <div class="internal-form-grid">
        <div class="internal-field">
            <label for="{{ $formId }}-name">Nama lengkap</label>
            <input id="{{ $formId }}-name" name="name" type="text" value="{{ old('name', $admin->name) }}" maxlength="255" autocomplete="name" required>
            <small class="internal-field-help">Nama Administrator yang menggunakan akun.</small>
            @error('name')<small class="internal-field-error">{{ $message }}</small>@enderror
        </div>
        <div class="internal-field">
            <label for="{{ $formId }}-email">Email</label>
            <input id="{{ $formId }}-email" name="email" type="email" value="{{ old('email', $admin->email) }}" maxlength="255" autocomplete="email" required>
            <small class="internal-field-help">Alamat email harus valid dan belum terdaftar.</small>
            @error('email')<small class="internal-field-error">{{ $message }}</small>@enderror
        </div>
        @if ($admin->exists)
            <div class="internal-field">
                <label for="{{ $formId }}-active">Status akun</label>
                @if ($primaryTarget)
                    <input type="hidden" name="is_active" value="1">
                    <select id="{{ $formId }}-active" disabled>
                        <option selected>Aktif</option>
                    </select>
                    <small class="internal-field-help">Akun Admin Utama pertama tidak dapat dinonaktifkan.</small>
                @else
                    <select id="{{ $formId }}-active" name="is_active" required>
                        <option value="1" @selected((string) old('is_active', $admin->is_active ? '1' : '0') === '1')>Aktif</option>
                        <option value="0" @selected((string) old('is_active', $admin->is_active ? '1' : '0') === '0')>Nonaktif</option>
                    </select>
                @endif
                @error('is_active')<small class="internal-field-error">{{ $message }}</small>@enderror
            </div>
        @endif
        <div class="internal-field">
            <label for="{{ $formId }}-password">{{ $admin->exists ? 'Kata sandi baru (opsional)' : 'Kata sandi sementara' }}</label>
            <input id="{{ $formId }}-password" name="password" type="password" autocomplete="new-password" minlength="12" @required(! $admin->exists)>
            <small>{{ $admin->exists ? 'Kosongkan untuk mempertahankan kata sandi.' : 'Minimal 12 karakter.' }}</small>
            @error('password')<small class="internal-field-error">{{ $message }}</small>@enderror
        </div>
        <div class="internal-field">
            <label for="{{ $formId }}-password-confirmation">Konfirmasi kata sandi{{ $admin->exists ? ' baru' : '' }}</label>
            <input id="{{ $formId }}-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" @required(! $admin->exists)>
        </div>
    </div>

    @if ($primaryTarget || $firstAdmin)
        <section class="internal-permission-section admin-primary-lock" aria-labelledby="{{ $formId }}-primary-heading">
            <span class="admin-primary-label">ADMIN UTAMA</span>
            <h2 id="{{ $formId }}-primary-heading">{{ $firstAdmin ? 'Admin Utama pertama' : 'Admin Utama pertama tidak dapat dibatasi' }}</h2>
            <p>{{ $firstAdmin ? 'Akun Administrator pertama akan otomatis menjadi Admin Utama dan memperoleh seluruh akses.' : 'Hak akses dan status Admin Utama pertama selalu aktif dan tidak dapat dibatasi.' }}</p>
        </section>
        <input type="hidden" name="is_super_admin" value="1">
    @elseif ($canChangePrimary)
        <section class="internal-permission-section" aria-labelledby="{{ $formId }}-primary-heading">
            <div>
                <span class="internal-eyebrow">TINGKAT AKSES</span>
                <h2 id="{{ $formId }}-primary-heading">Admin Utama</h2>
                <p>Admin Utama memiliki seluruh hak akses. Untuk menjadi Admin Utama, semua modul harus terpilih.</p>
            </div>
            <label class="internal-permission-option admin-primary-toggle">
                <input type="hidden" name="is_super_admin" value="0">
                <input
                    type="checkbox"
                    name="is_super_admin"
                    value="1"
                    data-admin-primary-toggle
                    @checked((string) old('is_super_admin', $admin->is_super_admin ? '1' : '0') === '1')
                >
                <span>Jadikan akun ini Admin Utama</span>
            </label>
            @error('is_super_admin')<small class="internal-field-error">{{ $message }}</small>@enderror
        </section>
    @endif

    <section class="internal-permission-section" aria-labelledby="{{ $formId }}-permission-heading">
        <div>
            <span class="internal-eyebrow">HAK AKSES PER AKUN</span>
            <h2 id="{{ $formId }}-permission-heading">Akses menu Admin</h2>
            <p>Dashboard dan profil akun tersedia otomatis. Akses modul di bawah ini dapat dipilih satu per satu.</p>
            @if ($admin->is_super_admin && ! $primaryTarget)
                <span class="admin-primary-label">ADMIN UTAMA</span>
            @endif
        </div>
        @error('modules')<div class="internal-alert is-error">{{ $message }}</div>@enderror
        @error('modules.*')<div class="internal-alert is-error">{{ $message }}</div>@enderror
        @error('permissions')<div class="internal-alert is-error">{{ $message }}</div>@enderror
        <div class="internal-permission-groups admin-permission-groups">
            @foreach ($permissionModules as $groupName => $modules)
                <fieldset class="internal-permission-group">
                    <legend>{{ $groupName }}</legend>
                    @foreach ($modules as $moduleKey => $module)
                        @php($isSelected = in_array($moduleKey, $selectedModulesForForm, true))
                        @php($canAssign = in_array($moduleKey, $availableModules ?? [], true))
                        <label class="internal-permission-option">
                            <input
                                type="checkbox"
                                name="modules[]"
                                value="{{ $moduleKey }}"
                                data-admin-module-permission
                                @checked($primaryTarget || $firstAdmin || $isSelected)
                                @disabled($primaryTarget || $firstAdmin || (! $canAssign && ! $isSelected))
                            >
                            @if ($primaryTarget || $firstAdmin)
                                <input type="hidden" name="modules[]" value="{{ $moduleKey }}">
                            @endif
                            <span>{{ $module['label'] }}</span>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
        </div>
    </section>

    <div class="internal-form-actions">
        <button class="internal-button" type="submit">{{ $admin->exists ? 'Simpan perubahan' : 'Buat Admin' }}</button>
        @if ($admin->exists)
            @if ($isModal ?? false)
                <button class="internal-button internal-button-secondary" type="button" {{ $closeDialogAttribute ?? 'data-close-admin-create-dialog' }}>Batal</button>
            @else
                <a class="internal-button internal-button-secondary" href="{{ route('admin.admins.index') }}">Kembali</a>
            @endif
        @else
            <button class="internal-button internal-button-secondary" type="button" data-close-admin-create-dialog>Batal</button>
        @endif
    </div>
</form>

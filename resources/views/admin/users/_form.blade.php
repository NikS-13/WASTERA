@php($formWasSubmitted = old('user_form_context') === $context)
@php($selectedModulesForForm = $formWasSubmitted ? old('access_modules', $selectedModules ?? []) : ($selectedModules ?? []))
@php($currentRoleValue = $user->role?->value ?? \App\Enums\Role::Operational->value)
@php($selectedRoleValue = $formWasSubmitted ? old('role', $currentRoleValue) : $currentRoleValue)
@php($formName = $formWasSubmitted ? old('name', $user->name) : $user->name)
@php($formEmail = $formWasSubmitted ? old('email', $user->email) : $user->email)

<form
    method="POST"
    action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}"
    data-user-access-form
    @if (isset($closeDialogAttribute)) data-async-internal-action="1" @endif
>
    @csrf
    @if ($user->exists)
        @method('PUT')
        <input type="hidden" name="user_form_context" value="edit">
        <input type="hidden" name="user_form_user_id" value="{{ $user->getKey() }}">
    @else
        <input type="hidden" name="user_form_context" value="create">
    @endif

    <div class="internal-form-grid">
        <div class="internal-field">
            <label for="{{ $formId }}-name">Nama lengkap</label>
            <input id="{{ $formId }}-name" name="name" type="text" value="{{ $formName }}" maxlength="255" autocomplete="name" required>
            <small class="internal-field-help">Nama orang yang menggunakan akun ini.</small>
            @error('name')<small class="internal-field-error">{{ $message }}</small>@enderror
        </div>
        <div class="internal-field">
            <label for="{{ $formId }}-email">Email</label>
            <input id="{{ $formId }}-email" name="email" type="email" value="{{ $formEmail }}" maxlength="255" autocomplete="email" required>
            <small class="internal-field-help">Alamat email harus valid dan belum digunakan akun lain.</small>
            @error('email')<small class="internal-field-error">{{ $message }}</small>@enderror
        </div>
        <div class="internal-field">
            <label for="{{ $formId }}-role">Peran</label>
            <select id="{{ $formId }}-role" name="role" data-user-role-select required>
                @foreach ($roles as $value => $label)
                    <option value="{{ $value }}" @selected($selectedRoleValue === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <small class="internal-field-help">Akses menu menyesuaikan peran yang dipilih. Akun Administrator dikelola di menu terpisah.</small>
            @error('role')<small class="internal-field-error">{{ $message }}</small>@enderror
        </div>
        <div class="internal-field">
            <label for="{{ $formId }}-password">{{ $user->exists ? 'Kata sandi baru (opsional)' : 'Kata sandi sementara' }}</label>
            <input id="{{ $formId }}-password" name="password" type="password" autocomplete="new-password" minlength="12" @required(! $user->exists)>
            <small>{{ $user->exists ? 'Biarkan kosong untuk mempertahankan kata sandi.' : 'Minimal 12 karakter. Pengguna dapat menggantinya melalui tautan reset.' }}</small>
            @error('password')<small class="internal-field-error">{{ $message }}</small>@enderror
        </div>
        <div class="internal-field">
            <label for="{{ $formId }}-password-confirmation">Konfirmasi kata sandi{{ $user->exists ? ' baru' : '' }}</label>
            <input id="{{ $formId }}-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" @required(! $user->exists)>
            <small class="internal-field-help">Ketik ulang kata sandi yang sama.</small>
        </div>
    </div>

    <section class="internal-permission-section user-access-section" aria-labelledby="{{ $formId }}-access-heading">
        <div>
            <span class="internal-eyebrow">HAK AKSES PER MENU</span>
            <h2 id="{{ $formId }}-access-heading">Pilih menu yang dapat diakses</h2>
            <p>Dashboard dan profil akun tetap tersedia. Hak akses tindakan yang terkait akan mengikuti menu yang dipilih.</p>
        </div>
        @error('access_modules')<div class="internal-alert is-error">{{ $message }}</div>@enderror
        @error('access_modules.*')<div class="internal-alert is-error">{{ $message }}</div>@enderror
        @foreach ($permissionGroupsByRole as $roleValue => $groups)
            <div class="user-access-role" data-user-access-group data-role="{{ $roleValue }}">
                <h3>{{ mb_strtoupper(\App\Enums\Role::from($roleValue)->label()) }}</h3>
                <div class="internal-permission-groups user-access-groups">
                @foreach ($groups as $groupName => $modules)
                    <fieldset
                        class="internal-permission-group user-access-group"
                    >
                        <legend>{{ $groupName }}</legend>
                        @foreach ($modules as $moduleKey => $module)
                            @php($isSelected = is_array($selectedModulesForForm) && in_array($moduleKey, $selectedModulesForForm, true))
                            @php($isDefault = in_array($moduleKey, $roleAccessDefaults[$roleValue] ?? [], true))
                            <label class="internal-permission-option user-access-option">
                                <input
                                    type="checkbox"
                                    name="access_modules[]"
                                    value="{{ $moduleKey }}"
                                    data-user-access-module
                                    data-default-checked="{{ $isDefault ? 'true' : 'false' }}"
                                    @checked($isSelected)
                                    @disabled($selectedRoleValue !== $roleValue)
                                >
                                <span>{{ $module['label'] }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
                </div>
            </div>
        @endforeach
    </section>

    <div class="internal-form-actions">
        <button class="internal-button" type="submit">{{ $user->exists ? 'Simpan perubahan' : 'Buat pengguna' }}</button>
        <button class="internal-button internal-button-secondary" type="button" {{ $closeDialogAttribute }}>{{ $user->exists ? 'Batal' : 'Tutup' }}</button>
    </div>
</form>

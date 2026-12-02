<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#172f22">
    @if (request()->attributes->get('tab_auth_context'))
        <meta name="tab-auth-context" content="{{ request()->attributes->get('tab_auth_context') }}">
    @endif
    <title>@yield('title', 'Administrator') — Wastera</title>
    <link rel="icon" type="image/png" href="{{ asset('images/wastera-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/css/internal.css', 'resources/js/app.js', 'resources/js/internal.js'])
</head>
<body class="internal-body" @if (request()->query('modal_frame') === '1') data-internal-modal-frame @endif>
    <div class="internal-shell">
        <aside class="internal-sidebar" id="internal-sidebar">
            <a class="internal-brand" href="{{ route('admin.dashboard') }}">
                <img src="{{ asset('images/wastera-logo-light.png') }}" alt="Wastera">
                <span>PANEL ADMINISTRATOR</span>
            </a>
            <button class="internal-sidebar-close" type="button">Tutup menu</button>
            <nav class="internal-nav" aria-label="Navigasi administrator">
                @php($account = auth()->user())
                @if ($account->hasPermission('dashboard.view') || $account->hasPermission('digital-education.manage') || $account->hasPermission('public-pages.manage'))
                    <span class="internal-nav-heading">PANEL ADMIN</span>
                    @if ($account->hasPermission('dashboard.view'))
                        <a href="{{ route('admin.dashboard') }}" @class(['is-active' => request()->routeIs('admin.dashboard')])>Dashboard</a>
                    @endif
                @endif
                @if ($account->hasPermission('digital-education.manage'))
                    @php($educationContentType = request()->query('type'))
                    @php($educationContentTypes = ['digitalization', 'education', 'classification', 'video', 'guide', 'glossary', 'regulation'])
                    <a href="{{ route('admin.public-content.index', ['type' => 'digitalization']) }}" @class(['is-active' => (request()->routeIs('admin.public-content.*') && in_array($educationContentType, $educationContentTypes, true)) || request()->routeIs('admin.digital-education.quiz.*', 'admin.digital-education.simulator.*')])>Kelola Digitalisasi &amp; Edukasi</a>
                @endif
                @if ($account->hasPermission('public-pages.manage'))
                    <a href="{{ route('admin.public-pages.index', 'home') }}" @class(['is-active' => request()->routeIs('admin.public-pages.*')])>Kelola Halaman Publik</a>
                @endif
                @if ($account->hasPermission('settings.manage'))
                    <span class="internal-nav-heading">PENGATURAN</span>
                    <a href="{{ route('admin.transport-company-settings.edit') }}" @class(['is-active' => request()->routeIs('admin.transport-company-settings.*')])>Perusahaan Asal Utama</a>
                    <a href="{{ route('admin.vendor-invoice-reminders.edit') }}" @class(['is-active' => request()->routeIs('admin.vendor-invoice-reminders.*')])>Pengingat Invoice</a>
                @endif

                @if ($account->hasPermission('master-data.vendors.manage') || $account->hasPermission('master-data.waste-types.manage') || $account->hasPermission('master-data.vehicles.manage') || $account->hasPermission('master-data.locations.manage') || $account->hasPermission('master-data.vendor-rates.manage'))
                    <span class="internal-nav-heading">MASTER DATA</span>
                    @if ($account->hasPermission('master-data.vendors.manage'))
                        <a href="{{ route('admin.master-data.index', 'vendors') }}" @class(['is-active' => request()->route('resource') === 'vendors'])>Vendor</a>
                    @endif
                    @if ($account->hasPermission('master-data.waste-types.manage'))
                        <a href="{{ route('admin.master-data.index', 'waste-types') }}" @class(['is-active' => request()->route('resource') === 'waste-types'])>Barang/Material</a>
                    @endif
                    @if ($account->hasPermission('master-data.vehicles.manage'))
                        <a href="{{ route('admin.master-data.index', 'vehicles') }}" @class(['is-active' => request()->route('resource') === 'vehicles'])>Kendaraan</a>
                        <a href="{{ route('admin.master-data.index', 'drivers') }}" @class(['is-active' => request()->route('resource') === 'drivers'])>Sopir</a>
                    @endif
                    @if ($account->hasPermission('master-data.locations.manage'))
                        <a href="{{ route('admin.master-data.index', 'companies') }}" @class(['is-active' => request()->route('resource') === 'companies'])>Perusahaan</a>
                        <a href="{{ route('admin.master-data.index', 'locations') }}" @class(['is-active' => request()->route('resource') === 'locations'])>Lokasi</a>
                        <a href="{{ route('admin.master-data.index', 'warehouses') }}" @class(['is-active' => request()->route('resource') === 'warehouses'])>Gudang</a>
                    @endif
                    @if ($account->hasPermission('master-data.vendor-rates.manage'))
                        <a href="{{ route('admin.master-data.index', 'vendor-rates') }}" @class(['is-active' => request()->route('resource') === 'vendor-rates'])>Tarif vendor</a>
                    @endif
                @endif
                @if ($account->hasPermission('master-data.proposals.review'))
                    <a href="{{ route('admin.master-data-proposals.index') }}" @class(['is-active' => request()->routeIs('admin.master-data-proposals.*')])>
                        Pengajuan Data
                        <span class="internal-nav-count">{{ \App\Models\MasterDataProposal::query()->where('status', 'pending')->count() }}</span>
                    </a>
                @endif

                @if ($account->hasPermission('admins.manage') || $account->hasPermission('users.view') || $account->hasPermission('activity.view'))
                    <span class="internal-nav-heading">MANAJEMEN PENGGUNA &amp; HAK AKSES</span>
                    @if ($account->hasPermission('admins.manage'))
                        <a href="{{ route('admin.admins.index') }}" @class(['is-active' => request()->routeIs('admin.admins.*', 'admin.access-requests.*')])>
                            Kelola Admin
                            @if ($account->is_primary_admin && \App\Models\AdminAccessChangeRequest::query()->where('status', 'pending')->exists())
                                <span class="internal-nav-count">{{ \App\Models\AdminAccessChangeRequest::query()->where('status', 'pending')->count() }}</span>
                            @endif
                        </a>
                    @endif
                    @if ($account->hasPermission('users.view'))
                        <a href="{{ route('admin.users.index') }}" @class(['is-active' => request()->routeIs('admin.users.*')])>Kelola Pengguna</a>
                    @endif
                    @if ($account->hasPermission('activity.view'))
                        <a href="{{ route('admin.activities.index') }}" @class(['is-active' => request()->routeIs('admin.activities.*')])>Riwayat Aktivitas</a>
                    @endif
                @endif
                @if ($account->hasPermission('profile.view'))
                    <span class="internal-nav-heading">AKUN</span>
                    <a href="{{ route('admin.profile.show') }}" @class(['is-active' => request()->routeIs('admin.profile.show')])>Profil Saya</a>
                @endif
            </nav>
            <div class="internal-profile">
                <span class="internal-avatar">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                <span class="internal-profile-copy"><strong>{{ $account->name }}</strong><small>{{ $account->role->label() }}</small></span>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="internal-logout" type="submit" aria-label="Logout">Keluar</button>
                </form>
            </div>
        </aside>
        <div class="internal-main">
            <header class="internal-topbar">
                <button class="internal-menu-toggle" type="button" aria-expanded="false" aria-controls="internal-sidebar" aria-label="Buka menu">☰</button>
                <div><span class="internal-breadcrumb">WASTERA / ADMIN /</span> @yield('breadcrumb', 'DASHBOARD')</div>
                @if ($account->is_super_admin)
                    <span class="admin-primary-label" title="{{ $account->is_primary_admin ? 'Admin Utama pertama — akses tidak dapat dibatasi' : 'Admin Utama' }}">ADMIN UTAMA</span>
                @else
                    <span class="internal-role-badge">{{ $account->role->label() }}</span>
                @endif
                @include('components.user-guide-panel')
            </header>
            <main class="internal-content">
                @if (session('status'))
                    <div class="internal-alert is-success" role="status">{{ session('status') }}</div>
                @endif
                @if ($errors->any())
                    <div class="internal-alert is-error" role="alert">{{ $errors->first() }}</div>
                @endif
                @yield('content')
            </main>
        </div>
    </div>
    @include('components.internal-modal-layer')
    @if (session('status'))
        <script>
            if (window.parent !== window) {
                window.parent.postMessage({
                    type: 'internal-form-modal-saved',
                    status: @json(session('status')),
                }, window.location.origin);
            }
        </script>
    @endif
</body>
</html>

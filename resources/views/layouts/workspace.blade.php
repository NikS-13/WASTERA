<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#172f22">
    @if (request()->attributes->get('tab_auth_context'))
        <meta name="tab-auth-context" content="{{ request()->attributes->get('tab_auth_context') }}">
    @endif
    <title>@yield('title', 'Ruang Kerja') — Wastera</title>
    <link rel="icon" type="image/png" href="{{ asset('images/wastera-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/css/internal.css', 'resources/js/app.js', 'resources/js/internal.js'])
</head>
<body class="internal-body">
    <div class="internal-shell">
        <aside class="internal-sidebar" id="internal-sidebar">
            <a class="internal-brand" href="{{ route('dashboard') }}">
                <img src="{{ asset('images/wastera-logo-light.png') }}" alt="Wastera">
                <span>RUANG KERJA</span>
            </a>
            <button class="internal-sidebar-close" type="button">Tutup menu</button>
            <nav class="internal-nav" aria-label="Navigasi internal">
                @php($account = auth()->user())
                @php($canAccessWeighing = $account->hasPermission('weighing.access') || $account->hasPermission('weighing.record') || $account->hasPermission('weighing.correction'))
                @php($canViewInvoices = $account->hasPermission('invoices.reports'))
                @php($canScanTransport = $account->hasPermission('transactions.view') || $account->hasPermission('weighing.access') || $account->hasPermission('weighing.record') || $account->hasPermission('transport.submit'))
                @if ($account->hasPermission('dashboard.view') || $account->hasPermission('transactions.view') || $canAccessWeighing || $account->hasPermission('approvals.access') || $account->hasPermission('reports.view') || $canViewInvoices || $account->hasPermission('activity.view') || $canScanTransport)
                    <span class="internal-nav-heading">MENU UTAMA</span>
                @endif
                @if ($account->hasPermission('dashboard.view'))
                    <a href="{{ route('dashboard') }}" @class(['is-active' => request()->routeIs('dashboard')])>Dashboard</a>
                @endif

                @if ($account->hasPermission('transactions.view'))
                    <a href="{{ route('transactions.index') }}" @class(['is-active' => request()->routeIs('transactions.*')])>Pengangkutan Limbah</a>
                @endif
                @if ($canAccessWeighing)
                    <a href="{{ route('weighing.index') }}" @class(['is-active' => request()->routeIs('weighing.*')])>Penimbangan</a>
                @endif
                @if ($canScanTransport)
                    <a href="{{ route('qr-scan.index', [], false) }}" @class(['is-active' => request()->routeIs('qr-scan.*')])>Scan QR IML</a>
                @endif
                @if ($account->hasPermission('approvals.access'))
                    <a href="{{ route('supervisor.approvals.index') }}" @class(['is-active' => request()->routeIs('supervisor.approvals.*')])>Verifikasi dan Persetujuan</a>
                @endif
                @if ($account->hasPermission('reports.view'))
                    <a href="{{ route('reports.index') }}" @class(['is-active' => request()->routeIs('reports.index', 'reports.export')])>Rekapitulasi Tonase</a>
                @endif
                @if ($canViewInvoices)
                    <a href="{{ route('reports.invoices.index') }}" @class(['is-active' => request()->routeIs('reports.invoices.*')])>Laporan</a>
                @endif
                @if ($account->hasPermission('invoices.manage') || $canViewInvoices)
                    @php($unreadInvoiceReminders = $account->unreadNotifications()->where('type', \App\Notifications\VendorInvoiceDueReminder::class)->count())
                    <a href="{{ route('invoices.reminders.index') }}" @class(['is-active' => request()->routeIs('invoices.reminders.*')])>
                        Pengingat Jatuh Tempo
                        <span class="internal-nav-count">({{ $unreadInvoiceReminders }})</span>
                    </a>
                @endif
                @if ($account->hasPermission('activity.view'))
                    <a href="{{ route('activities.index') }}" @class(['is-active' => request()->routeIs('activities.index')])>Riwayat Aktivitas</a>
                @endif

                @if ($account->hasPermission('master-data.proposals.view') || $account->hasPermission('master-data.proposals.submit'))
                    <span class="internal-nav-heading">PENGAJUAN DATA REFERENSI</span>
                    @if ($account->hasPermission('master-data.proposals.view'))
                        <a href="{{ route('operasional.master-data-proposals.index') }}" @class(['is-active' => request()->routeIs('operasional.master-data-proposals.index', 'operasional.master-data-proposals.show')])>Riwayat pengajuan</a>
                    @endif
                    @if ($account->hasPermission('master-data.proposals.submit'))
                        <a href="{{ route('operasional.master-data-proposals.create') }}" data-open-internal-form data-modal-title="Buat pengajuan data" @class(['is-active' => request()->routeIs('operasional.master-data-proposals.create')])>Buat pengajuan</a>
                    @endif
                @endif

                @if ($account->hasPermission('profile.view'))
                    <span class="internal-nav-heading">MENU AKUN</span>
                    <a href="{{ route('profile.show') }}" @class(['is-active' => request()->routeIs('profile.show')])>Profil Saya</a>
                @endif
            </nav>
            <div class="internal-profile">
                <span class="internal-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="internal-profile-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->role->label() }}</small></span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="internal-logout" type="submit" aria-label="Logout">Keluar</button>
                </form>
            </div>
        </aside>
        <div class="internal-main">
            <header class="internal-topbar">
                <button class="internal-menu-toggle" type="button" aria-expanded="false" aria-controls="internal-sidebar" aria-label="Buka menu">☰</button>
                <div><span class="internal-breadcrumb">WASTERA /</span> @yield('breadcrumb', 'RUANG KERJA')</div>
                <span class="internal-role-badge">{{ auth()->user()->role->label() }}</span>
                @include('components.user-guide-panel')
            </header>
            <main class="internal-content">
                @if (session('status'))
                    <div class="internal-alert is-success" role="status">{{ session('status') }}</div>
                @endif
                @if ($errors->any())
                    <div class="internal-alert is-error" role="alert" data-persistent-notification>{{ $errors->first() }}</div>
                @endif
                @yield('content')
            </main>
        </div>
    </div>
    @include('components.internal-modal-layer')
</body>
</html>

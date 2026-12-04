import 'package:material_ui/material_ui.dart';
import 'package:mobile/models/authenticated_user.dart';
import 'package:mobile/models/dashboard_snapshot.dart';
import 'package:mobile/theme/wastera_theme.dart';
import 'package:mobile/utils/weight_formatter.dart';
import 'package:mobile/widgets/common/wastera_widgets.dart';
import 'package:mobile/widgets/navigation/wastera_navigation_drawer.dart';

class SessionScreen extends StatelessWidget {
  const SessionScreen({
    super.key,
    required this.user,
    required this.dashboard,
    required this.isBusy,
    required this.errorMessage,
    required this.onLogout,
    required this.onRefresh,
    required this.onOpenTransactions,
  });

  final AuthenticatedUser user;
  final DashboardSnapshot? dashboard;
  final bool isBusy;
  final String? errorMessage;
  final VoidCallback onLogout;
  final VoidCallback? onRefresh;
  final ValueChanged<BuildContext> onOpenTransactions;

  @override
  Widget build(BuildContext context) {
    final canViewDashboard = user.permissions.contains('dashboard.view');

    return Scaffold(
      appBar: WasteraAppBar(
        title: 'Dashboard',
        subtitle: _roleLabel(user.role),
        actions: [
          IconButton(
            onPressed: onRefresh,
            tooltip: 'Muat ulang dashboard',
            icon: const Icon(Icons.refresh),
          ),
          IconButton(
            onPressed: isBusy ? null : onLogout,
            tooltip: 'Keluar',
            icon: const Icon(Icons.logout),
          ),
        ],
      ),
      drawer: WasteraNavigationDrawer(
        user: user,
        selectedItem: WasteraNavigationItem.dashboard,
        isBusy: isBusy,
        onSelected: (item) {
          if (item == WasteraNavigationItem.transactions) {
            onOpenTransactions(context);
          }
        },
        onProfile: () => showWasteraProfileSheet(context, user),
        onLogout: onLogout,
      ),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: onRefresh == null ? () async {} : () async => onRefresh!(),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
            children: [
              WasteraPanel(
                padding: const EdgeInsets.all(18),
                gradient: const LinearGradient(
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                  colors: [Color(0xFFFFFFFF), Color(0xFFEAF3E7)],
                ),
                child: Row(
                  children: [
                    CircleAvatar(
                      radius: 25,
                      backgroundColor: const Color(0xFFE5F3E5),
                      child: Text(
                        user.name.trim().isEmpty
                            ? 'W'
                            : user.name.trim().substring(0, 1).toUpperCase(),
                        style: const TextStyle(
                          color: WasteraColors.success,
                          fontWeight: FontWeight.w800,
                          fontSize: 18,
                        ),
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Selamat datang, ${user.name}',
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          const SizedBox(height: 3),
                          Text(
                            user.email,
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 20),
              if (!canViewDashboard)
                const WasteraEmptyState(
                  title: 'Ringkasan belum tersedia',
                  message:
                      'Gunakan menu yang tersedia sesuai hak akses akun ini.',
                  icon: Icons.lock_outline,
                )
              else if (errorMessage != null)
                WasteraErrorState(
                  title: 'Dashboard tidak dapat dimuat',
                  message: errorMessage!,
                  onRetry: onRefresh,
                )
              else if (isBusy && dashboard == null)
                const WasteraLoadingState(
                  message: 'Memuat ringkasan WASTERA...',
                )
              else if (dashboard == null)
                WasteraErrorState(
                  title: 'Ringkasan belum dapat dimuat',
                  message: 'Periksa koneksi, lalu coba muat ulang.',
                  onRetry: onRefresh,
                )
              else
                _DashboardContent(dashboard: dashboard!),
              if (isBusy && dashboard != null) ...[
                const SizedBox(height: 14),
                const LinearProgressIndicator(),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _DashboardContent extends StatelessWidget {
  const _DashboardContent({required this.dashboard});

  final DashboardSnapshot dashboard;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const WasteraSectionHeader(
          eyebrow: 'RINGKASAN',
          title: 'Aktivitas sistem',
        ),
        const SizedBox(height: 12),
        if (dashboard.metrics.isEmpty)
          const WasteraEmptyState(
            title: 'Belum ada ringkasan',
            message: 'Belum ada data ringkasan yang diberikan untuk akun ini.',
          )
        else
          _MetricGrid(metrics: dashboard.metrics),
        if (dashboard.tonnageByCategory != null) ...[
          const SizedBox(height: 22),
          const WasteraSectionHeader(
            eyebrow: 'LAPORAN',
            title: 'Rekapitulasi tonase',
          ),
          const SizedBox(height: 12),
          ...dashboard.tonnageByCategory!.entries.map(
            (entry) => Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: WasteraPanel(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Tonase disetujui · ${entry.key} (Kg)',
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    const SizedBox(height: 12),
                    _TonnageValue(
                      label: 'Aktual',
                      value: entry.value['actual'],
                    ),
                    const SizedBox(height: 7),
                    _TonnageValue(
                      label: 'Dokumen',
                      value: entry.value['document'],
                    ),
                    const Divider(height: 18),
                    _TonnageValue(
                      label: 'Selisih',
                      value: entry.value['difference'],
                      emphasize: true,
                    ),
                    const SizedBox(height: 8),
                    Text(
                      'Nilai berat menggunakan kilogram (Kg).',
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
        if (dashboard.transactions.isNotEmpty) ...[
          const SizedBox(height: 12),
          const WasteraSectionHeader(
            eyebrow: 'JADWAL TERDEKAT',
            title: 'Pengangkutan aktif',
          ),
          const SizedBox(height: 12),
          ...dashboard.transactions.map(
            (transaction) => Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: WasteraPanel(
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 13,
                ),
                child: Row(
                  children: [
                    const Icon(
                      Icons.local_shipping_outlined,
                      color: WasteraColors.secondary,
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            transaction.transactionNumber,
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          const SizedBox(height: 4),
                          Text(
                            [
                              if (transaction.vendor != null)
                                transaction.vendor!,
                              if (transaction.wasteType != null)
                                transaction.wasteType!,
                            ].join(' · '),
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    WasteraStatusBadge(status: transaction.status),
                  ],
                ),
              ),
            ),
          ),
        ],
      ],
    );
  }
}

class _MetricGrid extends StatelessWidget {
  const _MetricGrid({required this.metrics});

  final List<DashboardMetric> metrics;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final columns = constraints.maxWidth >= 700
            ? 3
            : constraints.maxWidth >= 360
            ? 2
            : 1;
        final gap = 10.0;
        final width = (constraints.maxWidth - gap * (columns - 1)) / columns;

        return Wrap(
          spacing: gap,
          runSpacing: gap,
          children: metrics
              .map(
                (metric) => SizedBox(
                  width: width,
                  child: WasteraMetricCard(
                    label: metric.label,
                    value: metric.value.toString(),
                    note: metric.note,
                  ),
                ),
              )
              .toList(),
        );
      },
    );
  }
}

class _TonnageValue extends StatelessWidget {
  const _TonnageValue({
    required this.label,
    required this.value,
    this.emphasize = false,
  });

  final String label;
  final num? value;
  final bool emphasize;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: Text(label, style: Theme.of(context).textTheme.bodyMedium),
        ),
        Text(
          formatWeight(value),
          style: Theme.of(context).textTheme.bodyMedium?.copyWith(
            fontWeight: emphasize ? FontWeight.w800 : FontWeight.w600,
            color: emphasize ? WasteraColors.primaryDeep : null,
          ),
        ),
      ],
    );
  }
}

String _roleLabel(String role) {
  return switch (role) {
    'admin' => 'Administrator',
    'operasional' => 'Petugas Operasional',
    'timbang' => 'Petugas Timbang',
    'supervisor' => 'Supervisor',
    _ => role,
  };
}

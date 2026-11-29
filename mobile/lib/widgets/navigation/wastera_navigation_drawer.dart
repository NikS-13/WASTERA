import 'package:material_ui/material_ui.dart';
import 'package:mobile/models/authenticated_user.dart';
import 'package:mobile/theme/wastera_theme.dart';
import 'package:mobile/widgets/common/wastera_widgets.dart';

enum WasteraNavigationItem { dashboard, transactions }

class WasteraNavigationDrawer extends StatelessWidget {
  const WasteraNavigationDrawer({
    super.key,
    required this.user,
    required this.selectedItem,
    required this.onSelected,
    required this.onProfile,
    required this.onLogout,
    this.isBusy = false,
  });

  final AuthenticatedUser user;
  final WasteraNavigationItem selectedItem;
  final ValueChanged<WasteraNavigationItem> onSelected;
  final VoidCallback onProfile;
  final VoidCallback onLogout;
  final bool isBusy;

  @override
  Widget build(BuildContext context) {
    final isAdminArea = user.role == 'admin';
    final hasDashboard = user.permissions.contains('dashboard.view');
    final hasTransactions =
        !isAdminArea && user.permissions.contains('transactions.view');
    final hasProfile = user.permissions.contains('profile.view');

    return Drawer(
      backgroundColor: const Color(0xFFF7FAF5),
      child: SafeArea(
        child: Column(
          children: [
            Container(
              width: double.infinity,
              padding: const EdgeInsets.fromLTRB(22, 24, 22, 20),
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                  colors: [
                    WasteraColors.primaryDeep,
                    WasteraColors.primaryDark,
                  ],
                ),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Image.asset(
                    'assets/images/wastera-logo-light.png',
                    height: 48,
                    alignment: Alignment.centerLeft,
                    fit: BoxFit.contain,
                  ),
                  const SizedBox(height: 20),
                  Text(
                    user.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.titleMedium
                        ?.copyWith(color: Colors.white),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    '${user.email} · ${_roleLabel(user.role)}',
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      color: Color(0xFFD3E2D3),
                      fontSize: 12,
                    ),
                  ),
                  const SizedBox(height: 14),
                  _AreaBadge(label: isAdminArea ? 'ADMIN' : 'WORKSPACE'),
                ],
              ),
            ),
            Expanded(
              child: ListView(
                padding: const EdgeInsets.fromLTRB(12, 16, 12, 12),
                children: [
                  if (hasDashboard || hasTransactions) ...[
                    _GroupLabel(
                      label: isAdminArea ? 'PANEL ADMIN' : 'MENU UTAMA',
                    ),
                    if (hasDashboard)
                      _NavigationTile(
                        icon: Icons.dashboard_outlined,
                        title: 'Dashboard',
                        selected:
                            selectedItem == WasteraNavigationItem.dashboard,
                        onTap: () =>
                            _select(context, WasteraNavigationItem.dashboard),
                      ),
                    if (hasTransactions)
                      _NavigationTile(
                        icon: Icons.local_shipping_outlined,
                        title: 'Pengangkutan',
                        selected:
                            selectedItem == WasteraNavigationItem.transactions,
                        onTap: () => _select(
                          context,
                          WasteraNavigationItem.transactions,
                        ),
                      ),
                  ],
                  if (hasProfile) ...[
                    const SizedBox(height: 18),
                    const _GroupLabel(label: 'MENU AKUN'),
                    _NavigationTile(
                      icon: Icons.person_outline,
                      title: 'Profil',
                      onTap: () {
                        Navigator.pop(context);
                        onProfile();
                      },
                    ),
                  ],
                  if (!hasDashboard && !hasTransactions && !hasProfile)
                    const WasteraEmptyState(
                      title: 'Belum ada menu tersedia',
                      message:
                          'Menu akan muncul sesuai hak akses yang diberikan.',
                      icon: Icons.lock_outline,
                    ),
                ],
              ),
            ),
            const Divider(height: 1),
            _NavigationTile(
              icon: Icons.logout,
              title: 'Keluar',
              enabled: !isBusy,
              onTap: () {
                Navigator.pop(context);
                onLogout();
              },
            ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
  }

  void _select(BuildContext context, WasteraNavigationItem item) {
    Navigator.pop(context);
    onSelected(item);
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
}

class _GroupLabel extends StatelessWidget {
  const _GroupLabel({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
      child: Text(
        label,
        style: Theme.of(context).textTheme.labelSmall?.copyWith(
          color: WasteraColors.textSoft,
          fontSize: 10,
          fontWeight: FontWeight.w800,
          letterSpacing: 0.8,
        ),
      ),
    );
  }
}

class _NavigationTile extends StatelessWidget {
  const _NavigationTile({
    required this.icon,
    required this.title,
    required this.onTap,
    this.selected = false,
    this.enabled = true,
  });

  final IconData icon;
  final String title;
  final VoidCallback onTap;
  final bool selected;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 3),
      child: ListTile(
        dense: true,
        minLeadingWidth: 24,
        minVerticalPadding: 8,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
        selected: selected,
        selectedTileColor: const Color(0xFFE7F2E5),
        selectedColor: const Color(0xFF28643A),
        leading: Icon(icon, size: 21),
        title: Text(
          title,
          style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
        ),
        onTap: enabled ? onTap : null,
      ),
    );
  }
}

class _AreaBadge extends StatelessWidget {
  const _AreaBadge({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: const Color(0xFF416D50),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: const Color(0x55DAEDD7)),
      ),
      child: Text(
        label,
        style: const TextStyle(
          color: Color(0xFFE3F2DF),
          fontSize: 10,
          fontWeight: FontWeight.w800,
          letterSpacing: 0.8,
        ),
      ),
    );
  }
}

void showWasteraProfileSheet(BuildContext context, AuthenticatedUser user) {
  showWasteraBottomSheet<void>(
    context: context,
    builder: (context) => SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const WasteraSectionHeader(eyebrow: 'AKUN', title: 'Profil pengguna'),
          const SizedBox(height: 16),
          WasteraPanel(
            child: Column(
              children: [
                _ProfileRow(label: 'Nama', value: user.name),
                _ProfileRow(label: 'Email', value: user.email),
                _ProfileRow(label: 'Role', value: _roleName(user.role)),
              ],
            ),
          ),
          if (user.permissions.isNotEmpty) ...[
            const SizedBox(height: 18),
            const WasteraSectionHeader(title: 'Hak akses aktif'),
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: user.permissions
                  .map((permission) => Chip(label: Text(permission)))
                  .toList(),
            ),
          ],
        ],
      ),
    ),
  );
}

class _ProfileRow extends StatelessWidget {
  const _ProfileRow({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 68,
            child: Text(label, style: Theme.of(context).textTheme.bodySmall),
          ),
          Expanded(
            child: Text(
              value,
              style: Theme.of(context).textTheme.bodyMedium
                  ?.copyWith(fontWeight: FontWeight.w600),
            ),
          ),
        ],
      ),
    );
  }
}

String _roleName(String role) {
  return switch (role) {
    'admin' => 'Administrator',
    'operasional' => 'Petugas Operasional',
    'timbang' => 'Petugas Timbang',
    'supervisor' => 'Supervisor',
    _ => role,
  };
}

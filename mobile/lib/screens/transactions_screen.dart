import 'package:material_ui/material_ui.dart';
import 'package:mobile/models/authenticated_user.dart';
import 'package:mobile/models/dashboard_snapshot.dart';
import 'package:mobile/models/transport_transactions_page.dart';
import 'package:mobile/screens/transaction_detail_screen.dart';
import 'package:mobile/screens/transaction_form_screen.dart';
import 'package:mobile/services/auth_failure.dart';
import 'package:mobile/services/auth_repository.dart';
import 'package:mobile/widgets/common/wastera_widgets.dart';
import 'package:mobile/widgets/navigation/wastera_navigation_drawer.dart';

class TransactionsScreen extends StatefulWidget {
  const TransactionsScreen({
    super.key,
    required this.repository,
    required this.user,
    required this.onLogout,
  });

  final AuthRepository repository;
  final AuthenticatedUser user;
  final VoidCallback onLogout;

  @override
  State<TransactionsScreen> createState() => _TransactionsScreenState();
}

class _TransactionsScreenState extends State<TransactionsScreen> {
  final TextEditingController _searchController = TextEditingController();
  TransportTransactionsPage? _result;
  String? _errorMessage;
  String? _selectedStatus;
  bool _isLoading = true;

  static const Map<String, String> _statuses = {
    'scheduled': 'Terjadwal',
    'in_transit': 'Dalam perjalanan',
    'awaiting_weighing': 'Menunggu Tara',
    'awaiting_loading': 'Menunggu pemuatan',
    'awaiting_gross_weighing': 'Menunggu Bruto',
    'awaiting_administration': 'Menunggu administrasi',
    'awaiting_approval': 'Menunggu persetujuan',
    'revision_required': 'Memerlukan revisi',
    'approved': 'Disetujui',
    'completed': 'Selesai',
    'rejected': 'Ditolak',
    'cancelled': 'Dibatalkan',
  };

  @override
  void initState() {
    super.initState();
    _loadPage(1);
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadPage(int page) async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final result = await widget.repository.fetchTransactions(
        page: page,
        query: _searchController.text,
        status: _selectedStatus,
      );
      if (mounted) {
        setState(() {
          _result = result;
        });
      }
    } on AuthFailure catch (failure) {
      if (mounted) {
        setState(() {
          _errorMessage = failure.message;
        });
      }
    } finally {
      if (mounted) {
        setState(() {
          _isLoading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: WasteraAppBar(
        title: 'Pengangkutan',
        subtitle: 'TRANSAKSI / DAFTAR',
        actions: [
          IconButton(
            onPressed: _isLoading ? null : () => _loadPage(1),
            tooltip: 'Muat ulang',
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      drawer: WasteraNavigationDrawer(
        user: widget.user,
        selectedItem: WasteraNavigationItem.transactions,
        onSelected: (item) {
          if (item == WasteraNavigationItem.dashboard) {
            Navigator.of(context).pop();
          }
        },
        onProfile: () => showWasteraProfileSheet(context, widget.user),
        onLogout: () {
          Navigator.of(context).popUntil((route) => route.isFirst);
          widget.onLogout();
        },
      ),
      floatingActionButton: widget.user.permissions.contains('transport.create')
          ? FloatingActionButton.extended(
              onPressed: () async {
                final created = await Navigator.of(context).push<bool>(
                  MaterialPageRoute(
                    builder: (_) =>
                        TransactionFormScreen(repository: widget.repository),
                  ),
                );
                if (created == true) {
                  await _loadPage(1);
                }
              },
              icon: const Icon(Icons.add),
              label: const Text('Jadwal'),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: Column(
              children: [
                WasteraSearchField(
                  controller: _searchController,
                  label: 'Cari nomor atau vendor',
                  onSubmitted: (_) => _loadPage(1),
                  onSearch: () => _loadPage(1),
                ),
                const SizedBox(height: 8),
                WasteraDropdownField<String?>(
                  label: 'Status',
                  value: _selectedStatus,
                  items: [
                    const DropdownMenuItem<String?>(
                      value: null,
                      child: Text('Semua status'),
                    ),
                    ..._statuses.entries.map(
                      (status) => DropdownMenuItem<String?>(
                        value: status.key,
                        child: Text(status.value),
                      ),
                    ),
                  ],
                  enabled: !_isLoading,
                  onChanged: _isLoading
                      ? null
                      : (status) {
                          setState(() {
                            _selectedStatus = status;
                          });
                          _loadPage(1);
                        },
                ),
              ],
            ),
          ),
          if (_isLoading) const LinearProgressIndicator(),
          if (_errorMessage != null)
            Padding(
              padding: const EdgeInsets.all(16),
              child: WasteraErrorState(
                title: 'Daftar pengangkutan tidak dapat dimuat',
                message: _errorMessage!,
                onRetry: _isLoading ? null : () => _loadPage(1),
              ),
            ),
          Expanded(
            child: _result == null
                ? _errorMessage == null
                      ? const WasteraLoadingState()
                      : const SizedBox.shrink()
                : _result!.transactions.isEmpty
                ? const Padding(
                    padding: EdgeInsets.all(16),
                    child: WasteraEmptyState(
                      title: 'Tidak ada transaksi ditemukan',
                      message: 'Coba ubah kata pencarian atau filter status.',
                    ),
                  )
                : RefreshIndicator(
                    onRefresh: () => _loadPage(_result!.currentPage),
                    child: ListView.builder(
                      padding: const EdgeInsets.fromLTRB(12, 4, 12, 12),
                      itemCount: _result!.transactions.length,
                      itemBuilder: (context, index) {
                        final transaction = _result!.transactions[index];
                        return _TransactionCard(
                          transaction: transaction,
                          onTap: () async {
                            await Navigator.of(context).push<void>(
                              MaterialPageRoute(
                                builder: (_) => TransactionDetailScreen(
                                  repository: widget.repository,
                                  transactionId: transaction.id,
                                  role: widget.user.role,
                                  permissions: widget.user.permissions,
                                ),
                              ),
                            );
                            await _loadPage(_result!.currentPage);
                          },
                        );
                      },
                    ),
                  ),
          ),
          if (_result != null)
            SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 16,
                  vertical: 8,
                ),
                child: Row(
                  children: [
                    Text('${_result!.total} transaksi'),
                    const Spacer(),
                    IconButton(
                      onPressed: _isLoading || _result!.currentPage <= 1
                          ? null
                          : () => _loadPage(_result!.currentPage - 1),
                      tooltip: 'Halaman sebelumnya',
                      icon: const Icon(Icons.chevron_left),
                    ),
                    Text('${_result!.currentPage}/${_result!.lastPage}'),
                    IconButton(
                      onPressed:
                          _isLoading ||
                              _result!.currentPage >= _result!.lastPage
                          ? null
                          : () => _loadPage(_result!.currentPage + 1),
                      tooltip: 'Halaman berikutnya',
                      icon: const Icon(Icons.chevron_right),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _TransactionCard extends StatelessWidget {
  const _TransactionCard({required this.transaction, required this.onTap});

  final DashboardTransaction transaction;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final details = <String>[
      if (transaction.vendor != null) transaction.vendor!,
      if (transaction.wasteType != null) transaction.wasteType!,
    ];

    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: WasteraPanel(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(8),
          child: Row(
            children: [
              const Icon(
                Icons.local_shipping_outlined,
                color: Color(0xFF15766C),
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
                    if (details.isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text(
                        details.join(' · '),
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ],
                    const SizedBox(height: 8),
                    WasteraStatusBadge(status: transaction.status),
                  ],
                ),
              ),
              if (transaction.netWeight != null) ...[
                const SizedBox(width: 8),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text('Netto', style: Theme.of(context).textTheme.bodySmall),
                    Text(
                      transaction.netWeight!,
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                  ],
                ),
              ],
              const SizedBox(width: 5),
              const Icon(Icons.chevron_right),
            ],
          ),
        ),
      ),
    );
  }
}

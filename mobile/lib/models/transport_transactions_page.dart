import 'package:mobile/models/dashboard_snapshot.dart';

class TransportTransactionsPage {
  const TransportTransactionsPage({
    required this.transactions,
    required this.currentPage,
    required this.lastPage,
    required this.total,
  });

  final List<DashboardTransaction> transactions;
  final int currentPage;
  final int lastPage;
  final int total;

  factory TransportTransactionsPage.fromJson(Map<String, dynamic> response) {
    final data = response['data'];
    final meta = response['meta'];
    if (data is! Map<String, dynamic> || meta is! Map<String, dynamic>) {
      throw const FormatException('Format daftar transaksi tidak valid.');
    }

    final transactions = data['transactions'];
    if (transactions is! List) {
      throw const FormatException('Daftar transaksi tidak valid.');
    }

    int readInteger(String key) {
      final value = meta[key];
      if (value is! int) {
        throw FormatException('Metadata halaman $key tidak valid.');
      }
      return value;
    }

    return TransportTransactionsPage(
      transactions: List<DashboardTransaction>.unmodifiable(
        transactions.map((transaction) {
          if (transaction is! Map<String, dynamic>) {
            throw const FormatException('Data transaksi tidak valid.');
          }
          return DashboardTransaction.fromJson(transaction);
        }),
      ),
      currentPage: readInteger('current_page'),
      lastPage: readInteger('last_page'),
      total: readInteger('total'),
    );
  }
}

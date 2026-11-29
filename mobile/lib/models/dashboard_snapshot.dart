class DashboardMetric {
  const DashboardMetric({
    required this.key,
    required this.label,
    required this.value,
    required this.note,
  });

  final String key;
  final String label;
  final int value;
  final String note;

  factory DashboardMetric.fromJson(Map<String, dynamic> json) {
    final value = json['value'];
    if (value is! int) {
      throw const FormatException('Nilai ringkasan dashboard tidak valid.');
    }

    return DashboardMetric(
      key: _requiredString(json, 'key'),
      label: _requiredString(json, 'label'),
      value: value,
      note: _requiredString(json, 'note'),
    );
  }
}

class DashboardTransaction {
  const DashboardTransaction({
    required this.id,
    required this.transactionNumber,
    required this.status,
    required this.scheduledAt,
    required this.vendor,
    required this.wasteType,
    required this.netWeight,
  });

  final String id;
  final String transactionNumber;
  final String status;
  final DateTime? scheduledAt;
  final String? vendor;
  final String? wasteType;
  final String? netWeight;

  factory DashboardTransaction.fromJson(Map<String, dynamic> json) {
    final scheduledAtValue = json['scheduled_at'];
    final scheduledAt = scheduledAtValue == null
        ? null
        : scheduledAtValue is String
        ? DateTime.tryParse(scheduledAtValue)
        : null;
    if (scheduledAtValue != null && scheduledAt == null) {
      throw const FormatException('Jadwal transaksi dashboard tidak valid.');
    }

    return DashboardTransaction(
      id: _requiredStringOrNumber(json, 'id'),
      transactionNumber: _requiredString(json, 'transaction_number'),
      status: _requiredString(json, 'status'),
      scheduledAt: scheduledAt,
      vendor: _optionalString(json, 'vendor'),
      wasteType: _optionalString(json, 'waste_type'),
      netWeight: _optionalString(json, 'net_weight'),
    );
  }
}

class DashboardSnapshot {
  const DashboardSnapshot({
    required this.metrics,
    required this.transactions,
    this.tonnageByCategory,
  });

  final List<DashboardMetric> metrics;
  final List<DashboardTransaction> transactions;
  final Map<String, Map<String, num>>? tonnageByCategory;

  factory DashboardSnapshot.fromJson(Map<String, dynamic> json) {
    final metricsValue = json['metrics'];
    final transactionsValue = json['transactions'];
    if (metricsValue is! List || transactionsValue is! List) {
      throw const FormatException('Data dashboard tidak sesuai format.');
    }

    final tonnageValue = json['tonnage_by_category'];
    Map<String, Map<String, num>>? tonnage;
    if (tonnageValue != null) {
      if (tonnageValue is! Map<String, dynamic>) {
        throw const FormatException('Rekapitulasi tonase tidak valid.');
      }

      tonnage = {};
      for (final entry in tonnageValue.entries) {
        if (entry.value is! Map<String, dynamic>) {
          throw const FormatException('Rekapitulasi tonase tidak valid.');
        }

        final values = <String, num>{};
        for (final value in (entry.value as Map<String, dynamic>).entries) {
          if (value.value is! num) {
            throw const FormatException(
              'Nilai rekapitulasi tonase tidak valid.',
            );
          }
          values[value.key] = value.value as num;
        }
        tonnage[entry.key] = Map.unmodifiable(values);
      }
    }

    return DashboardSnapshot(
      metrics: List<DashboardMetric>.unmodifiable(
        metricsValue.map((metric) {
          if (metric is! Map<String, dynamic>) {
            throw const FormatException('Ringkasan dashboard tidak valid.');
          }
          return DashboardMetric.fromJson(metric);
        }),
      ),
      transactions: List<DashboardTransaction>.unmodifiable(
        transactionsValue.map((transaction) {
          if (transaction is! Map<String, dynamic>) {
            throw const FormatException(
              'Data transaksi dashboard tidak valid.',
            );
          }
          return DashboardTransaction.fromJson(transaction);
        }),
      ),
      tonnageByCategory: tonnage == null ? null : Map.unmodifiable(tonnage),
    );
  }
}

String _requiredStringOrNumber(Map<String, dynamic> json, String key) {
  final value = json[key];
  if ((value is! String && value is! int) || value.toString().isEmpty) {
    throw FormatException('Data $key tidak sesuai format.');
  }
  return value.toString();
}

String _requiredString(Map<String, dynamic> json, String key) {
  final value = json[key];
  if (value is! String || value.trim().isEmpty) {
    throw FormatException('Data $key tidak sesuai format.');
  }

  return value;
}

String? _optionalString(Map<String, dynamic> json, String key) {
  final value = json[key];
  if (value == null) {
    return null;
  }
  if (value is! String && value is! num) {
    throw FormatException('Data $key tidak sesuai format.');
  }

  return value.toString();
}

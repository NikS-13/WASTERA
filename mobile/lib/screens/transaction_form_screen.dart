import 'package:material_ui/material_ui.dart';
import 'package:mobile/services/auth_failure.dart';
import 'package:mobile/services/auth_repository.dart';
import 'package:mobile/widgets/common/wastera_widgets.dart';

class TransactionFormScreen extends StatefulWidget {
  const TransactionFormScreen({
    super.key,
    required this.repository,
    this.transactionId,
  });

  final AuthRepository repository;
  final String? transactionId;

  @override
  State<TransactionFormScreen> createState() => _TransactionFormScreenState();
}

class _TransactionFormScreenState extends State<TransactionFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _imlController = TextEditingController();
  final _scheduleController = TextEditingController();
  final _tonnageController = TextEditingController();
  final _notesController = TextEditingController();
  final _scheduleReasonController = TextEditingController();
  Map<String, dynamic>? _options;
  Map<String, dynamic>? _transaction;
  String? _vendorId;
  String? _vehicleId;
  String? _driverId;
  String? _wasteTypeId;
  String? _originId;
  String? _destinationId;
  String? _destinationCompanyId;
  String? _warehouseId;
  String? _errorMessage;
  String? _locationError;
  bool _isLoading = true;
  bool _isSaving = false;
  bool _isLoadingDestinationLocations = false;

  bool get _isEditing => widget.transactionId != null;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _imlController.dispose();
    _scheduleController.dispose();
    _tonnageController.dispose();
    _notesController.dispose();
    _scheduleReasonController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final optionsFuture = widget.repository.fetchTransactionOptions(
        transactionId: widget.transactionId,
      );
      final transactionFuture = widget.transactionId == null
          ? Future<Map<String, dynamic>?>.value(null)
          : widget.repository.fetchTransaction(widget.transactionId!);
      final results = await Future.wait([optionsFuture, transactionFuture]);
      if (!mounted) {
        return;
      }

      final transaction = results[1];
      setState(() {
        _options = results[0];
        _transaction = transaction?['transaction'] as Map<String, dynamic>?;
      });
      _populateFields();
      if (_destinationCompanyId != null &&
          _items('destination_locations').isEmpty) {
        await _loadDestinationLocations(
          _destinationCompanyId!,
          showLoading: false,
        );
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

  void _populateFields() {
    final transaction = _transaction;
    if (transaction == null) {
      final tomorrow = DateTime.now().add(const Duration(days: 1));
      _scheduleController.text = _formatDateTime(tomorrow);
      return;
    }

    _imlController.text = transaction['iml_number']?.toString() ?? '';
    _scheduleController.text = _formatDateTime(
      DateTime.tryParse(transaction['scheduled_at']?.toString() ?? '') ??
          DateTime.now().add(const Duration(days: 1)),
    );
    _tonnageController.text = transaction['document_tonnage']?.toString() ?? '';
    _notesController.text = transaction['notes']?.toString() ?? '';
    _vendorId = transaction['vendor_id']?.toString();
    _vehicleId = transaction['vehicle_id']?.toString();
    _driverId = transaction['driver_id']?.toString();
    _wasteTypeId = transaction['waste_type_id']?.toString();
    _originId = transaction['origin_location_id']?.toString();
    _destinationId = transaction['destination_location_id']?.toString();
    _destinationCompanyId = transaction['destination_company_id']?.toString();
    _warehouseId = transaction['warehouse_id']?.toString();
  }

  Future<void> _loadDestinationLocations(
    String companyId, {
    bool showLoading = true,
  }) async {
    if (showLoading && mounted) {
      setState(() {
        _isLoadingDestinationLocations = true;
        _locationError = null;
      });
    }

    try {
      final options = await widget.repository.fetchTransactionOptions(
        transactionId: widget.transactionId,
        destinationCompanyId: companyId,
      );
      if (mounted) {
        setState(() {
          _options = {...?_options, ...options};
          _locationError = null;
        });
      }
    } on AuthFailure catch (failure) {
      if (mounted) {
        setState(() {
          _locationError = failure.message;
        });
      }
    } finally {
      if (showLoading && mounted) {
        setState(() {
          _isLoadingDestinationLocations = false;
        });
      }
    }
  }

  Future<void> _changeDestinationCompany(String? companyId) async {
    setState(() {
      _destinationCompanyId = companyId;
      _destinationId = null;
      _locationError = null;
      if (_options != null) {
        _options = {..._options!, 'destination_locations': <dynamic>[]};
      }
    });

    if (companyId != null && companyId.isNotEmpty) {
      await _loadDestinationLocations(companyId);
    }
  }

  String _formatDateTime(DateTime value) {
    final jakarta = value.toUtc().add(const Duration(hours: 7));
    String twoDigits(int number) => number.toString().padLeft(2, '0');
    return '${jakarta.year}-${twoDigits(jakarta.month)}-${twoDigits(jakarta.day)}'
        'T${twoDigits(jakarta.hour)}:${twoDigits(jakarta.minute)}';
  }

  List<Map<String, dynamic>> _items(String key) {
    final value = _options?[key];
    if (value is! List) {
      return const [];
    }

    return value.whereType<Map<String, dynamic>>().toList();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) {
      return;
    }

    setState(() {
      _isSaving = true;
      _errorMessage = null;
    });

    final data = <String, Object?>{
      'iml_number': _imlController.text.trim(),
      'scheduled_at': _scheduleController.text.trim(),
      'vendor_id': _vendorId,
      'vehicle_id': _vehicleId,
      'driver_id': _driverId,
      'waste_type_id': _wasteTypeId,
      'origin_location_id': _originId,
      'destination_location_id': _destinationId,
      'destination_company_id': _destinationCompanyId,
      'warehouse_id': _warehouseId?.isEmpty == true ? null : _warehouseId,
      'document_tonnage': _tonnageController.text.trim().isEmpty
          ? null
          : _tonnageController.text.trim(),
      'notes': _notesController.text.trim(),
    };

    if (_isEditing) {
      data['schedule_change_reason'] = _scheduleReasonController.text.trim();
    }

    try {
      if (_isEditing) {
        await widget.repository.updateTransaction(widget.transactionId!, data);
      } else {
        await widget.repository.createTransaction(data);
      }
      if (mounted) {
        Navigator.of(context).pop(true);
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
          _isSaving = false;
        });
      }
    }
  }

  String? _requiredSelection(String? value, String label) {
    if (value == null || value.isEmpty) {
      return 'Pilih $label.';
    }
    return null;
  }

  Widget _dropdown({
    required String label,
    required String? value,
    required List<Map<String, dynamic>> items,
    required String itemLabel,
    required ValueChanged<String?> onChanged,
    bool required = true,
    bool enabled = true,
  }) {
    final values = items.map((item) => item['id'].toString()).toSet();
    if (!required) {
      values.add('');
    }
    final selectedValue = values.contains(value ?? (required ? null : ''))
        ? value ?? ''
        : null;
    final dropdownItems = <DropdownMenuItem<String>>[
      if (!required)
        const DropdownMenuItem<String>(
          value: '',
          child: Text('Tanpa gudang — pemuatan langsung dari lokasi'),
        ),
      ...items.map(
        (item) => DropdownMenuItem<String>(
          value: item['id'].toString(),
          child: Text(item[itemLabel]?.toString() ?? ''),
        ),
      ),
    ];
    return WasteraDropdownField<String>(
      label: label,
      value: selectedValue,
      items: dropdownItems,
      validator: required
          ? (selection) => _requiredSelection(selection, label)
          : null,
      onChanged: enabled ? onChanged : null,
      enabled: enabled,
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: WasteraAppBar(
        title: _isEditing ? 'Ubah pengangkutan' : 'Jadwal pengangkutan',
        subtitle: 'PENGANGKUTAN / FORMULIR',
      ),
      body: _isLoading
          ? const WasteraLoadingState(message: 'Memuat data formulir...')
          : _options == null
          ? _LoadFailure(
              message: _errorMessage ?? 'Data form tidak dapat dimuat.',
              onRetry: _load,
            )
          : Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (_options?['configuration_message'] is String &&
                      (_options?['configuration_message'] as String)
                          .isNotEmpty) ...[
                    WasteraErrorState(
                      title: 'Perusahaan asal belum dikonfigurasi',
                      message: _options!['configuration_message'] as String,
                    ),
                    const SizedBox(height: 12),
                  ],
                  TextFormField(
                    controller: _imlController,
                    decoration: const InputDecoration(
                      labelText: 'Nomor IML',
                      helperText: 'Masukkan nomor dari daftar izin masuk DCO.',
                    ),
                    validator: (value) => value == null || value.trim().isEmpty
                        ? 'Nomor IML wajib diisi.'
                        : null,
                  ),
                  const SizedBox(height: 12),
                  WasteraDateTimeField(
                    controller: _scheduleController,
                    label: 'Jadwal',
                    helperText: 'Pilih tanggal dan waktu pengangkutan.',
                    validator: (value) {
                      final scheduled = value == null
                          ? null
                          : DateTime.tryParse(value.trim());
                      if (scheduled == null) {
                        return 'Masukkan jadwal yang valid.';
                      }
                      final jakartaNow = DateTime.now().toUtc().add(
                        const Duration(hours: 7),
                      );
                      final jakartaToday = DateTime(
                        jakartaNow.year,
                        jakartaNow.month,
                        jakartaNow.day,
                      );
                      if (DateTime(
                        scheduled.year,
                        scheduled.month,
                        scheduled.day,
                      ).isBefore(jakartaToday)) {
                        return 'Tanggal jadwal tidak boleh sebelum hari ini (WIB).';
                      }
                      return null;
                    },
                  ),
                  if (_isEditing) ...[
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _scheduleReasonController,
                      decoration: const InputDecoration(
                        labelText: 'Alasan perubahan jadwal',
                      ),
                      validator: (value) {
                        final oldSchedule = DateTime.tryParse(
                          _transaction?['scheduled_at']?.toString() ?? '',
                        );
                        final newSchedule = DateTime.tryParse(
                          _scheduleController.text,
                        );
                        if (oldSchedule != null &&
                            newSchedule != null &&
                            !oldSchedule.isAtSameMomentAs(newSchedule) &&
                            (value == null || value.trim().length < 5)) {
                          return 'Jelaskan perubahan jadwal, minimal 5 karakter.';
                        }
                        return null;
                      },
                    ),
                  ],
                  const SizedBox(height: 12),
                  _dropdown(
                    label: 'Vendor',
                    value: _vendorId,
                    items: _items('vendors'),
                    itemLabel: 'name',
                    onChanged: (value) => setState(() {
                      _vendorId = value;
                      if (!_items('vehicles').any(
                        (vehicle) =>
                            vehicle['id'].toString() == _vehicleId &&
                            vehicle['vendor_id'].toString() == value,
                      )) {
                        _vehicleId = null;
                      }
                      if (!_items('drivers').any(
                        (driver) =>
                            driver['id'].toString() == _driverId &&
                            driver['vendor_id'].toString() == value,
                      )) {
                        _driverId = null;
                      }
                    }),
                  ),
                  const SizedBox(height: 12),
                  _dropdown(
                    label: 'Kendaraan',
                    value: _vehicleId,
                    items: _items('vehicles')
                        .where(
                          (vehicle) =>
                              vehicle['vendor_id'].toString() == _vendorId,
                        )
                        .toList(),
                    itemLabel: 'label',
                    onChanged: (value) => setState(() => _vehicleId = value),
                    enabled: _vendorId != null,
                  ),
                  const SizedBox(height: 12),
                  _dropdown(
                    label: 'Sopir',
                    value: _driverId,
                    items: _items('drivers')
                        .where(
                          (driver) =>
                              driver['vendor_id'].toString() == _vendorId,
                        )
                        .toList(),
                    itemLabel: 'label',
                    onChanged: (value) => setState(() => _driverId = value),
                    enabled: _vendorId != null,
                  ),
                  const SizedBox(height: 12),
                  _dropdown(
                    label: 'Nama Barang',
                    value: _wasteTypeId,
                    items: _items('waste_types'),
                    itemLabel: 'label',
                    onChanged: (value) => setState(() => _wasteTypeId = value),
                  ),
                  const SizedBox(height: 12),
                  _dropdown(
                    label: 'Perusahaan tujuan',
                    value: _destinationCompanyId,
                    items: _items('destination_companies'),
                    itemLabel: 'label',
                    onChanged: _changeDestinationCompany,
                  ),
                  const SizedBox(height: 12),
                  _dropdown(
                    label: 'Lokasi asal',
                    value: _originId,
                    items: _items('origin_locations'),
                    itemLabel: 'label',
                    onChanged: (value) => setState(() => _originId = value),
                  ),
                  const SizedBox(height: 12),
                  _dropdown(
                    label: 'Lokasi tujuan',
                    value: _destinationId,
                    items: _items('destination_locations')
                        .where(
                          (location) =>
                              location['id'].toString() != _originId &&
                              location['company_id'].toString() ==
                                  _destinationCompanyId,
                        )
                        .toList(),
                    itemLabel: 'label',
                    onChanged: (value) =>
                        setState(() => _destinationId = value),
                    enabled:
                        _destinationCompanyId != null &&
                        !_isLoadingDestinationLocations,
                  ),
                  if (_isLoadingDestinationLocations) ...[
                    const SizedBox(height: 8),
                    const LinearProgressIndicator(),
                  ],
                  if (_locationError != null) ...[
                    const SizedBox(height: 8),
                    WasteraErrorState(
                      title: 'Lokasi tujuan tidak dapat dimuat',
                      message: _locationError!,
                    ),
                  ],
                  const SizedBox(height: 12),
                  _dropdown(
                    label: 'Gudang (opsional)',
                    value: _warehouseId,
                    items: _items('warehouses'),
                    itemLabel: 'label',
                    onChanged: (value) => setState(() => _warehouseId = value),
                    required: false,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _tonnageController,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    decoration: const InputDecoration(
                      labelText: 'Tonase dokumen (opsional)',
                      helperText: 'Satuan berat mengikuti data sistem.',
                    ),
                    validator: (value) {
                      if (value == null || value.trim().isEmpty) {
                        return null;
                      }
                      final tonnage = num.tryParse(value.trim());
                      if (tonnage == null || tonnage < 0) {
                        return 'Masukkan tonase nol atau lebih.';
                      }
                      if (value.trim().contains('.') &&
                          value.trim().split('.').last.length > 3) {
                        return 'Maksimal tiga angka desimal.';
                      }
                      return null;
                    },
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _notesController,
                    minLines: 2,
                    maxLines: 4,
                    decoration: const InputDecoration(
                      labelText: 'Catatan (opsional)',
                    ),
                  ),
                  if (_errorMessage != null) ...[
                    const SizedBox(height: 16),
                    WasteraErrorState(
                      title: 'Tidak dapat menyimpan pengangkutan',
                      message: _errorMessage!,
                    ),
                  ],
                  const SizedBox(height: 20),
                  WasteraPrimaryButton(
                    onPressed: _isSaving ? null : _submit,
                    isLoading: _isSaving,
                    icon: const Icon(Icons.save_outlined),
                    label: _isEditing ? 'Simpan perubahan' : 'Buat jadwal',
                  ),
                ],
              ),
            ),
    );
  }
}

class _LoadFailure extends StatelessWidget {
  const _LoadFailure({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: WasteraErrorState(
          title: 'Form tidak dapat dimuat',
          message: message,
          onRetry: onRetry,
        ),
      ),
    );
  }
}

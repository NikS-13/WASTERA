import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:mobile/screens/document_preview_screen.dart';
import 'package:mobile/screens/transaction_form_screen.dart';
import 'package:mobile/services/auth_failure.dart';
import 'package:mobile/services/auth_repository.dart';
import 'package:mobile/theme/wastera_theme.dart';
import 'package:mobile/widgets/common/wastera_widgets.dart';

class TransactionDetailScreen extends StatefulWidget {
  const TransactionDetailScreen({
    super.key,
    required this.repository,
    required this.transactionId,
    required this.permissions,
  });

  final AuthRepository repository;
  final String transactionId;
  final List<String> permissions;

  @override
  State<TransactionDetailScreen> createState() =>
      _TransactionDetailScreenState();
}

class _TransactionDetailScreenState extends State<TransactionDetailScreen> {
  Map<String, dynamic>? _transaction;
  List<dynamic> _timeline = const [];
  String? _errorMessage;
  String? _noticeMessage;
  bool _isLoading = true;
  bool _isSubmitting = false;

  bool _can(String permission) => widget.permissions.contains(permission);

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final response = await widget.repository.fetchTransaction(
        widget.transactionId,
      );
      final transaction = response['transaction'];
      final timeline = response['timeline'];
      if (transaction is! Map<String, dynamic> || timeline is! List) {
        throw const FormatException('Format detail pengangkutan tidak valid.');
      }

      if (mounted) {
        setState(() {
          _transaction = transaction;
          _timeline = timeline;
        });
      }
    } on AuthFailure catch (failure) {
      if (mounted) {
        setState(() {
          _errorMessage = failure.message;
        });
      }
    } on FormatException catch (failure) {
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

  Future<void> _runAction(String action, {Map<String, Object?>? data}) async {
    setState(() {
      _isSubmitting = true;
      _errorMessage = null;
      _noticeMessage = null;
    });

    try {
      final response = await widget.repository.transitionTransaction(
        widget.transactionId,
        action,
        data: data,
      );
      if (mounted) {
        setState(() {
          _noticeMessage = response['message']?.toString();
        });
      }
      await _load();
    } on AuthFailure catch (failure) {
      if (mounted) {
        setState(() {
          _errorMessage = failure.message;
        });
      }
    } finally {
      if (mounted) {
        setState(() {
          _isSubmitting = false;
        });
      }
    }
  }

  Future<void> _confirmAction(
    String title,
    String message,
    String action,
  ) async {
    final confirmed = await WasteraConfirmationDialog.show(
      context: context,
      title: title,
      message: message,
      confirmLabel: 'Lanjutkan',
    );

    if (confirmed == true) {
      await _runAction(action);
    }
  }

  Future<String?> _askDocumentType() async {
    final controller = TextEditingController();
    final value = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Jenis dokumen'),
        content: TextField(
          controller: controller,
          maxLength: 100,
          decoration: const InputDecoration(
            labelText: 'Jenis dokumen',
            hintText: 'Contoh: Surat Jalan',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () {
              if (controller.text.trim().isNotEmpty) {
                Navigator.pop(context, controller.text.trim());
              }
            },
            child: const Text('Pilih berkas'),
          ),
        ],
      ),
    );
    controller.dispose();

    return value;
  }

  Future<void> _selectAndUpload({Map<String, dynamic>? replaceDocument}) async {
    final documentType =
        replaceDocument?['document_type']?.toString() ??
        await _askDocumentType();
    if (documentType == null || documentType.trim().isEmpty) {
      return;
    }

    setState(() {
      _isSubmitting = true;
      _errorMessage = null;
      _noticeMessage = null;
    });

    try {
      final file = await FilePicker.pickFile(
        type: FileType.custom,
        allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
      );
      if (file == null) {
        return;
      }

      final fileLength = await file.length();
      if (fileLength == null || fileLength == 0) {
        throw const FormatException('Ukuran berkas tidak dapat dibaca.');
      }
      if (fileLength > 10 * 1024 * 1024) {
        throw const FormatException('Ukuran maksimum dokumen adalah 10 MB.');
      }

      final bytes = await file.readAsBytes();
      if (bytes.length > 10 * 1024 * 1024) {
        throw const FormatException('Ukuran maksimum dokumen adalah 10 MB.');
      }
      final response = await widget.repository.uploadDocument(
        transactionId: widget.transactionId,
        fileName: file.name,
        bytes: bytes,
        documentType: documentType.trim(),
        replaceDocumentId: replaceDocument?['id']?.toString(),
      );
      if (mounted) {
        setState(() {
          _noticeMessage = response['message']?.toString();
        });
      }
      await _load();
    } on AuthFailure catch (failure) {
      if (mounted) {
        setState(() {
          _errorMessage = failure.message;
        });
      }
    } on FormatException catch (failure) {
      if (mounted) {
        setState(() {
          _errorMessage = failure.message;
        });
      }
    } on PlatformException {
      if (mounted) {
        setState(() {
          _errorMessage = 'Berkas tidak dapat dipilih atau dibaca.';
        });
      }
    } on FileSystemException {
      if (mounted) {
        setState(() {
          _errorMessage = 'Berkas tidak dapat dibaca dari penyimpanan.';
        });
      }
    } finally {
      if (mounted) {
        setState(() {
          _isSubmitting = false;
        });
      }
    }
  }

  Future<void> _runDocumentMutation(
    Future<Map<String, dynamic>> Function() send,
  ) async {
    setState(() {
      _isSubmitting = true;
      _errorMessage = null;
      _noticeMessage = null;
    });

    try {
      final response = await send();
      if (mounted) {
        setState(() {
          _noticeMessage = response['message']?.toString();
        });
      }
      await _load();
    } on AuthFailure catch (failure) {
      if (mounted) {
        setState(() {
          _errorMessage = failure.message;
        });
      }
    } finally {
      if (mounted) {
        setState(() {
          _isSubmitting = false;
        });
      }
    }
  }

  Future<void> _archiveDocument(Map<String, dynamic> document) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Arsipkan dokumen?'),
        content: const Text(
          'Berkas tidak dihapus dan tetap tersedia di riwayat dokumen.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Arsipkan'),
          ),
        ],
      ),
    );
    if (confirmed != true) {
      return;
    }

    await _runDocumentMutation(
      () => widget.repository.archiveDocument(
        transactionId: widget.transactionId,
        documentId: document['id'].toString(),
      ),
    );
  }

  Future<void> _verifyDocument(
    Map<String, dynamic> document,
    String decision,
  ) async {
    String? note;
    if (decision == 'needs_revision') {
      final controller = TextEditingController();
      note = await showDialog<String>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Perlu perbaikan'),
          content: TextField(
            controller: controller,
            minLines: 2,
            maxLines: 4,
            maxLength: 2000,
            decoration: const InputDecoration(labelText: 'Catatan pemeriksaan'),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () {
                if (controller.text.trim().isNotEmpty) {
                  Navigator.pop(context, controller.text.trim());
                }
              },
              child: const Text('Kirim catatan'),
            ),
          ],
        ),
      );
      controller.dispose();
      if (note == null) {
        return;
      }
    } else {
      final confirmed = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Verifikasi dokumen'),
          content: const Text(
            'Tandai versi dokumen ini sebagai terverifikasi?',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('Verifikasi'),
            ),
          ],
        ),
      );
      if (confirmed != true) {
        return;
      }
    }

    await _runDocumentMutation(
      () => widget.repository.verifyDocument(
        transactionId: widget.transactionId,
        documentId: document['id'].toString(),
        decision: decision,
        note: note,
      ),
    );
  }

  Future<void> _previewDocument(Map<String, dynamic> document) async {
    setState(() {
      _isSubmitting = true;
      _errorMessage = null;
    });

    try {
      final response = await widget.repository.fetchDocumentFile(
        transactionId: widget.transactionId,
        documentId: document['id'].toString(),
        preview: true,
      );
      if (!mounted) {
        return;
      }

      final mimeType =
          response.headers['content-type']?.split(';').first.trim() ??
          'application/octet-stream';
      await Navigator.of(context).push<void>(
        MaterialPageRoute(
          builder: (_) => DocumentPreviewScreen(
            fileName: document['original_filename']?.toString() ?? 'Dokumen',
            mimeType: mimeType,
            bytes: response.bodyBytes,
          ),
        ),
      );
    } on AuthFailure catch (failure) {
      if (mounted) {
        setState(() {
          _errorMessage = failure.message;
        });
      }
    } finally {
      if (mounted) {
        setState(() {
          _isSubmitting = false;
        });
      }
    }
  }

  Future<void> _downloadDocument(Map<String, dynamic> document) async {
    setState(() {
      _isSubmitting = true;
      _errorMessage = null;
      _noticeMessage = null;
    });

    try {
      final response = await widget.repository.fetchDocumentFile(
        transactionId: widget.transactionId,
        documentId: document['id'].toString(),
        preview: false,
      );
      final savedFile = await FilePicker.saveFile(
        fileName: document['original_filename']?.toString() ?? 'dokumen',
        bytes: response.bodyBytes,
      );
      if (mounted && savedFile != null) {
        setState(() {
          _noticeMessage = 'Dokumen berhasil disimpan ke lokasi yang dipilih.';
        });
      }
    } on AuthFailure catch (failure) {
      if (mounted) {
        setState(() {
          _errorMessage = failure.message;
        });
      }
    } on PlatformException {
      if (mounted) {
        setState(() {
          _errorMessage = 'Lokasi penyimpanan dokumen tidak dapat dibuka.';
        });
      }
    } on UnsupportedError {
      if (mounted) {
        setState(() {
          _errorMessage = 'Penyimpanan berkas tidak didukung perangkat ini.';
        });
      }
    } finally {
      if (mounted) {
        setState(() {
          _isSubmitting = false;
        });
      }
    }
  }

  Future<void> _recordArrival() async {
    final arrivalAt = DateTime.now().subtract(const Duration(minutes: 1));
    String twoDigits(int value) => value.toString().padLeft(2, '0');
    final controller = TextEditingController(
      text:
          '${arrivalAt.year}-${twoDigits(arrivalAt.month)}-${twoDigits(arrivalAt.day)}'
          'T${twoDigits(arrivalAt.hour)}:${twoDigits(arrivalAt.minute)}',
    );
    final value = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Catat kedatangan'),
        content: TextField(
          controller: controller,
          decoration: const InputDecoration(
            labelText: 'Waktu tiba',
            helperText: 'Format YYYY-MM-DDTHH:mm. Tidak boleh di masa depan.',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, controller.text.trim()),
            child: const Text('Simpan kedatangan'),
          ),
        ],
      ),
    );
    controller.dispose();

    if (value != null && value.isNotEmpty) {
      await _runAction('send-to-weighing', data: {'arrived_at': value});
    }
  }

  Future<void> _cancelTransaction() async {
    final controller = TextEditingController();
    final reason = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Batalkan pengangkutan'),
        content: TextField(
          controller: controller,
          minLines: 2,
          maxLines: 4,
          decoration: const InputDecoration(
            labelText: 'Alasan pembatalan',
            helperText: 'Minimal 5 karakter.',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Kembali'),
          ),
          FilledButton(
            onPressed: () {
              if (controller.text.trim().length >= 5) {
                Navigator.pop(context, controller.text.trim());
              }
            },
            child: const Text('Batalkan'),
          ),
        ],
      ),
    );
    controller.dispose();

    if (reason != null) {
      await _runAction('cancel', data: {'reason': reason});
    }
  }

  @override
  Widget build(BuildContext context) {
    final transaction = _transaction;
    final status = transaction?['status']?.toString() ?? '';
    final documentData = transaction?['documents'];
    final documents = documentData is List
        ? documentData.whereType<Map<String, dynamic>>().toList()
        : const <Map<String, dynamic>>[];
    final canEdit =
        _can('transport.update') &&
        (status == 'scheduled' || status == 'revision_required');
    final canCancel =
        _can('transport.update') &&
        (status == 'scheduled' ||
            status == 'in_transit' ||
            status == 'revision_required');
    final canMarkInTransit = _can('transport.update') && status == 'scheduled';
    final canRecordArrival = _can('transport.update') && status == 'in_transit';
    final canCompleteLoading =
        _can('transport.update') && status == 'awaiting_loading';
    final netWeight = transaction?['net_weight'];
    final canSubmitMonitoring =
        _can('transport.submit') &&
        netWeight != null &&
        status != 'cancelled' &&
        status != 'rejected';

    return Scaffold(
      appBar: WasteraAppBar(
        title: 'Detail pengangkutan',
        subtitle: 'PENGANGKUTAN / DETAIL',
        actions: [
          IconButton(
            onPressed: _isLoading ? null : _load,
            tooltip: 'Muat ulang',
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: _isLoading && transaction == null
          ? const WasteraLoadingState(message: 'Memuat detail pengangkutan...')
          : transaction == null
          ? _LoadFailure(
              message: _errorMessage ?? 'Detail pengangkutan tidak tersedia.',
              onRetry: _load,
            )
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Text(
                  transaction['transaction_number']?.toString() ?? '',
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(height: 8),
                Align(
                  alignment: Alignment.centerLeft,
                  child: WasteraStatusBadge(status: status),
                ),
                if (_noticeMessage != null)
                  _MessageCard(message: _noticeMessage!, isError: false),
                if (_errorMessage != null)
                  _MessageCard(message: _errorMessage!, isError: true),
                _SectionCard(
                  title: 'Rincian jadwal',
                  children: [
                    _DetailRow(
                      label: 'Nomor IML',
                      value: transaction['iml_number'],
                    ),
                    _DetailRow(
                      label: 'Jadwal',
                      value: transaction['scheduled_at'],
                    ),
                    _DetailRow(label: 'Vendor', value: transaction['vendor']),
                    _DetailRow(
                      label: 'Kendaraan',
                      value: transaction['vehicle'],
                    ),
                    _DetailRow(
                      label: 'Nama Barang',
                      value: transaction['waste_type'],
                    ),
                    _DetailRow(
                      label: 'Perusahaan asal',
                      value: transaction['origin_company'],
                    ),
                    _DetailRow(
                      label: 'Alamat/tempat asal',
                      value:
                          [transaction['origin'], transaction['origin_address']]
                              .where(
                                (value) =>
                                    value != null &&
                                    value.toString().isNotEmpty,
                              )
                              .join(' · '),
                    ),
                    _DetailRow(
                      label: 'Gudang',
                      value: transaction['warehouse'] ?? 'Tanpa gudang',
                    ),
                    _DetailRow(
                      label: 'Perusahaan tujuan',
                      value: transaction['destination_company'],
                    ),
                    _DetailRow(
                      label: 'Alamat tujuan',
                      value:
                          [
                                transaction['destination'],
                                transaction['destination_address'],
                              ]
                              .where(
                                (value) =>
                                    value != null &&
                                    value.toString().isNotEmpty,
                              )
                              .join(' · '),
                    ),
                    _DetailRow(
                      label: 'Tonase dokumen',
                      value: transaction['document_tonnage'],
                    ),
                    _DetailRow(label: 'Netto', value: netWeight),
                    _DetailRow(label: 'Catatan', value: transaction['notes']),
                  ],
                ),
                _SectionCard(
                  title: 'Alur pengangkutan',
                  children: _timeline
                      .whereType<Map<String, dynamic>>()
                      .map(
                        (event) => ListTile(
                          contentPadding: EdgeInsets.zero,
                          leading: CircleAvatar(
                            child: Text(event['number']?.toString() ?? ''),
                          ),
                          title: Text(event['title']?.toString() ?? ''),
                          subtitle: Text(
                            [
                              event['description']?.toString() ?? '',
                              ...((event['details'] is List)
                                  ? (event['details'] as List)
                                        .whereType<String>()
                                  : const <String>[]),
                            ].where((line) => line.isNotEmpty).join('\n'),
                          ),
                          isThreeLine: true,
                        ),
                      )
                      .toList(),
                ),
                _SectionCard(
                  title: 'Dokumen pengangkutan',
                  children: [
                    if (documents.isEmpty)
                      const Padding(
                        padding: EdgeInsets.symmetric(vertical: 8),
                        child: Text('Belum ada dokumen pada transaksi ini.'),
                      ),
                    ...documents.map((document) {
                      final isArchived = document['archived_at'] != null;
                      final isLatest = document['is_latest'] == true;
                      final canManage = _can('documents.manage');
                      final canVerify =
                          _can('documents.verify') &&
                          isLatest &&
                          document['verification_status'] == 'pending' &&
                          !isArchived;
                      final actions = <PopupMenuEntry<String>>[
                        if (_can('documents.download')) ...[
                          const PopupMenuItem(
                            value: 'preview',
                            child: Text('Pratinjau'),
                          ),
                          const PopupMenuItem(
                            value: 'download',
                            child: Text('Unduh'),
                          ),
                        ],
                        if (canManage && isLatest && !isArchived)
                          const PopupMenuItem(
                            value: 'replace',
                            child: Text('Ganti versi'),
                          ),
                        if (canManage && !isArchived)
                          const PopupMenuItem(
                            value: 'archive',
                            child: Text('Arsipkan'),
                          ),
                        if (canVerify) ...[
                          const PopupMenuItem(
                            value: 'verify',
                            child: Text('Verifikasi'),
                          ),
                          const PopupMenuItem(
                            value: 'needs_revision',
                            child: Text('Minta perbaikan'),
                          ),
                        ],
                      ];

                      return ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: const Icon(Icons.description_outlined),
                        title: Text(
                          document['document_type']?.toString() ?? '',
                        ),
                        subtitle: Text(
                          '${document['original_filename'] ?? ''} • '
                          'v${document['version'] ?? '-'} • '
                          '${document['verification_status'] ?? ''}'
                          '${isArchived ? ' • Diarsipkan' : ''}'
                          '${document['verification_note'] == null ? '' : '\n${document['verification_note']}'}',
                        ),
                        isThreeLine: document['verification_note'] != null,
                        trailing: actions.isEmpty
                            ? null
                            : PopupMenuButton<String>(
                                enabled: !_isSubmitting,
                                tooltip: 'Aksi dokumen',
                                onSelected: (action) async {
                                  if (action == 'preview') {
                                    await _previewDocument(document);
                                  } else if (action == 'download') {
                                    await _downloadDocument(document);
                                  } else if (action == 'replace') {
                                    await _selectAndUpload(
                                      replaceDocument: document,
                                    );
                                  } else if (action == 'archive') {
                                    await _archiveDocument(document);
                                  } else if (action == 'verify' ||
                                      action == 'needs_revision') {
                                    await _verifyDocument(document, action);
                                  }
                                },
                                itemBuilder: (_) => actions,
                              ),
                      );
                    }),
                    if (_can('documents.manage'))
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: OutlinedButton.icon(
                          onPressed: _isSubmitting ? null : _selectAndUpload,
                          icon: const Icon(Icons.upload_file_outlined),
                          label: const Text('Unggah dokumen'),
                        ),
                      ),
                  ],
                ),
                if (canEdit)
                  OutlinedButton.icon(
                    onPressed: _isSubmitting
                        ? null
                        : () async {
                            final saved = await Navigator.of(context)
                                .push<bool>(
                                  MaterialPageRoute(
                                    builder: (_) => TransactionFormScreen(
                                      repository: widget.repository,
                                      transactionId: widget.transactionId,
                                    ),
                                  ),
                                );
                            if (saved == true) {
                              await _load();
                            }
                          },
                    icon: const Icon(Icons.edit_outlined),
                    label: const Text('Ubah jadwal'),
                  ),
                if (canMarkInTransit)
                  _ActionButton(
                    label: 'Tandai dalam perjalanan',
                    icon: Icons.local_shipping_outlined,
                    isBusy: _isSubmitting,
                    onPressed: () => _runAction('in-transit'),
                  ),
                if (canRecordArrival)
                  _ActionButton(
                    label: 'Catat kedatangan',
                    icon: Icons.place_outlined,
                    isBusy: _isSubmitting,
                    onPressed: _recordArrival,
                  ),
                if (canCompleteLoading)
                  _ActionButton(
                    label: 'Pemuatan selesai',
                    icon: Icons.inventory_2_outlined,
                    isBusy: _isSubmitting,
                    onPressed: () => _confirmAction(
                      'Konfirmasi pemuatan',
                      'Tandai pemuatan selesai dan lanjutkan ke antrean Bruto?',
                      'loading-complete',
                    ),
                  ),
                if (canSubmitMonitoring)
                  _ActionButton(
                    label: 'Kirim sinyal pemantauan',
                    icon: Icons.visibility_outlined,
                    isBusy: _isSubmitting,
                    onPressed: () => _confirmAction(
                      'Kirim untuk pemantauan',
                      'Sinyal dicatat untuk Supervisor. Status transaksi tidak berubah dan persetujuan tidak diperlukan.',
                      'monitoring',
                    ),
                  ),
                if (canCancel)
                  OutlinedButton.icon(
                    onPressed: _isSubmitting ? null : _cancelTransaction,
                    icon: const Icon(Icons.cancel_outlined),
                    label: const Text('Batalkan pengangkutan'),
                  ),
                if (_isSubmitting) const LinearProgressIndicator(),
              ],
            ),
    );
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({
    required this.label,
    required this.icon,
    required this.isBusy,
    required this.onPressed,
  });

  final String label;
  final IconData icon;
  final bool isBusy;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: WasteraPrimaryButton(
        onPressed: isBusy ? null : onPressed,
        isLoading: isBusy,
        icon: Icon(icon),
        label: label,
      ),
    );
  }
}

class _SectionCard extends StatelessWidget {
  const _SectionCard({required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: WasteraPanel(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            WasteraSectionHeader(title: title),
            const Divider(height: 18),
            ...children,
          ],
        ),
      ),
    );
  }
}

class _DetailRow extends StatelessWidget {
  const _DetailRow({required this.label, required this.value});

  final String label;
  final Object? value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 116,
            child: Text(label, style: Theme.of(context).textTheme.bodySmall),
          ),
          Expanded(child: Text(value?.toString() ?? '—')),
        ],
      ),
    );
  }
}

class _MessageCard extends StatelessWidget {
  const _MessageCard({required this.message, required this.isError});

  final String message;
  final bool isError;

  @override
  Widget build(BuildContext context) {
    if (isError) {
      return WasteraErrorState(title: 'Permintaan gagal', message: message);
    }

    return WasteraPanel(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.check_circle_outline, color: WasteraColors.success),
          const SizedBox(width: 10),
          Expanded(child: Text(message)),
        ],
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
          title: 'Detail tidak dapat dimuat',
          message: message,
          onRetry: onRetry,
        ),
      ),
    );
  }
}

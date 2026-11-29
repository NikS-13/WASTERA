import 'dart:typed_data';

import 'package:material_ui/material_ui.dart';
import 'package:pdfx/pdfx.dart';
import 'package:mobile/widgets/common/wastera_widgets.dart';

class DocumentPreviewScreen extends StatefulWidget {
  const DocumentPreviewScreen({
    super.key,
    required this.fileName,
    required this.mimeType,
    required this.bytes,
  });

  final String fileName;
  final String mimeType;
  final Uint8List bytes;

  @override
  State<DocumentPreviewScreen> createState() => _DocumentPreviewScreenState();
}

class _DocumentPreviewScreenState extends State<DocumentPreviewScreen> {
  PdfControllerPinch? _pdfController;

  @override
  void initState() {
    super.initState();
    if (widget.mimeType == 'application/pdf') {
      _pdfController = PdfControllerPinch(
        document: PdfDocument.openData(widget.bytes),
      );
    }
  }

  @override
  void dispose() {
    _pdfController?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final controller = _pdfController;

    return Scaffold(
      appBar: WasteraAppBar(
        title: widget.fileName,
        subtitle: 'DOKUMEN / PRATINJAU',
      ),
      body: controller != null
          ? PdfViewPinch(controller: controller)
          : widget.mimeType.startsWith('image/')
          ? InteractiveViewer(
              child: Center(
                child: Image.memory(widget.bytes, fit: BoxFit.contain),
              ),
            )
          : const Center(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Text('Jenis berkas ini tidak dapat ditampilkan.'),
              ),
            ),
    );
  }
}

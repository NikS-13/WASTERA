import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:mobile/main.dart';
import 'package:mobile/services/auth_api_service.dart';
import 'package:mobile/services/auth_repository.dart';

const Map<String, Object?> _userData = {
  'id': 42,
  'name': 'Pengguna Uji',
  'email': 'uji@example.test',
  'role': 'operasional',
  'permissions': [
    'dashboard.view',
    'transactions.view',
    'transport.create',
    'transport.update',
    'transport.submit',
    'documents.manage',
    'documents.download',
  ],
};

class _MemoryTokenStorage implements TokenStorage {
  String? token;

  @override
  Future<String?> read() async => token;

  @override
  Future<void> write(String value) async {
    token = value;
  }

  @override
  Future<void> clear() async {
    token = null;
  }
}

void main() {
  test(
    'document API uploads, verifies, previews, and downloads files',
    () async {
      final tokenStorage = _MemoryTokenStorage()..token = 'document-token';
      final requestedPaths = <String>[];
      final client = MockClient((request) async {
        requestedPaths.add(request.url.path);
        expect(request.headers['authorization'], 'Bearer document-token');

        if (request.url.path == '/api/v1/transactions/45/documents') {
          expect(
            request.headers['content-type'],
            contains('multipart/form-data'),
          );
          expect(request.body, contains('name="document_type"'));
          expect(request.body, contains('Surat Jalan'));
          expect(
            request.body,
            contains('name="document"; filename="surat-jalan.pdf"'),
          );
          return http.Response(
            jsonEncode({
              'data': {
                'document': {'id': 9, 'verification_status': 'pending'},
              },
              'message': 'Dokumen berhasil diunggah.',
            }),
            201,
            headers: {'content-type': 'application/json'},
          );
        }

        if (request.url.path == '/api/v1/transactions/45/documents/9/replace') {
          expect(
            request.headers['content-type'],
            contains('multipart/form-data'),
          );
          expect(request.body, contains('surat-jalan-revisi.pdf'));
          return http.Response(
            jsonEncode({
              'data': {
                'document': {'id': 10, 'verification_status': 'pending'},
              },
              'message': 'Dokumen diganti sebagai versi baru.',
            }),
            201,
            headers: {'content-type': 'application/json'},
          );
        }

        if (request.url.path == '/api/v1/transactions/45/documents/9/verify') {
          expect(request.method, 'PATCH');
          expect(jsonDecode(request.body), {
            'decision': 'needs_revision',
            'note': 'Perbaiki nomor surat',
          });
          return http.Response(
            jsonEncode({
              'message': 'Hasil pemeriksaan dokumen berhasil dicatat.',
            }),
            200,
            headers: {'content-type': 'application/json'},
          );
        }

        if (request.url.path == '/api/v1/transactions/45/documents/9/preview') {
          return http.Response.bytes(
            Uint8List.fromList([37, 80, 68, 70]),
            200,
            headers: {'content-type': 'application/pdf'},
          );
        }

        if (request.url.path ==
            '/api/v1/transactions/45/documents/9/download') {
          return http.Response.bytes(
            Uint8List.fromList([37, 80, 68, 70]),
            200,
            headers: {'content-type': 'application/pdf'},
          );
        }

        if (request.url.path == '/api/v1/transactions/45/documents/9' &&
            request.method == 'DELETE') {
          return http.Response(
            jsonEncode({'message': 'Dokumen diarsipkan.'}),
            200,
            headers: {'content-type': 'application/json'},
          );
        }

        return http.Response('', 404);
      });
      final repository = AuthRepository(
        api: AuthApiService(
          baseUri: Uri.parse('https://wastera.test/api/v1/'),
          client: client,
        ),
        tokenStorage: tokenStorage,
      );

      final uploadResponse = await repository.uploadDocument(
        transactionId: '45',
        fileName: 'surat-jalan.pdf',
        bytes: Uint8List.fromList([37, 80, 68, 70]),
        documentType: 'Surat Jalan',
      );
      expect(uploadResponse['data']['document']['id'], 9);
      final replacementResponse = await repository.uploadDocument(
        transactionId: '45',
        fileName: 'surat-jalan-revisi.pdf',
        bytes: Uint8List.fromList([37, 80, 68, 70]),
        documentType: 'Surat Jalan',
        replaceDocumentId: '9',
      );
      expect(replacementResponse['data']['document']['id'], 10);

      await repository.verifyDocument(
        transactionId: '45',
        documentId: '9',
        decision: 'needs_revision',
        note: 'Perbaiki nomor surat',
      );
      final preview = await repository.fetchDocumentFile(
        transactionId: '45',
        documentId: '9',
        preview: true,
      );
      expect(preview.headers['content-type'], 'application/pdf');
      expect(preview.bodyBytes, [37, 80, 68, 70]);

      final download = await repository.fetchDocumentFile(
        transactionId: '45',
        documentId: '9',
        preview: false,
      );
      expect(download.bodyBytes, [37, 80, 68, 70]);
      await repository.archiveDocument(transactionId: '45', documentId: '9');

      expect(requestedPaths, [
        '/api/v1/transactions/45/documents',
        '/api/v1/transactions/45/documents/9/replace',
        '/api/v1/transactions/45/documents/9/verify',
        '/api/v1/transactions/45/documents/9/preview',
        '/api/v1/transactions/45/documents/9/download',
        '/api/v1/transactions/45/documents/9',
      ]);
      expect(tokenStorage.token, 'document-token');
    },
  );

  testWidgets('login, fetches /me with Bearer token, and logs out', (
    tester,
  ) async {
    final tokenStorage = _MemoryTokenStorage();
    String? meAuthorization;
    String? logoutAuthorization;
    String? transactionsAuthorization;
    var transactionStatus = 'scheduled';
    final client = MockClient((request) async {
      if (request.url.path == '/api/v1/auth/login') {
        expect(request.method, 'POST');
        expect(request.headers['content-type'], contains('application/json'));
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        expect(body['area'], 'workspace');
        expect(body['device_name'], 'WASTERA Android');
        return http.Response(
          jsonEncode({
            'data': {
              'access_token': 'test-access-token',
              'token_type': 'Bearer',
              'expires_at': '2030-01-01T00:00:00Z',
              'user': _userData,
            },
          }),
          200,
          headers: {'content-type': 'application/json'},
        );
      }

      if (request.url.path == '/api/v1/auth/me') {
        meAuthorization = request.headers['authorization'];
        return http.Response(
          jsonEncode({'data': _userData}),
          200,
          headers: {'content-type': 'application/json'},
        );
      }

      if (request.url.path == '/api/v1/dashboard') {
        expect(request.headers['authorization'], 'Bearer test-access-token');
        return http.Response(
          jsonEncode({
            'data': {
              'metrics': [
                {
                  'key': 'active_transport',
                  'label': 'Pengangkutan aktif',
                  'value': 3,
                  'note': 'Belum mencapai status final',
                },
              ],
              'transactions': [],
            },
          }),
          200,
          headers: {'content-type': 'application/json'},
        );
      }

      if (request.url.path == '/api/v1/transactions') {
        transactionsAuthorization = request.headers['authorization'];
        return http.Response(
          jsonEncode({
            'data': {
              'transactions': [
                {
                  'id': 45,
                  'transaction_number': 'TRX-MOBILE-45',
                  'status': transactionStatus,
                  'scheduled_at': '2030-01-01T00:00:00Z',
                  'vendor': 'Vendor Uji',
                  'waste_type': 'Limbah Uji',
                  'net_weight': null,
                },
              ],
            },
            'meta': {
              'current_page': 1,
              'last_page': 1,
              'per_page': 20,
              'total': 1,
            },
          }),
          200,
          headers: {'content-type': 'application/json'},
        );
      }

      if (request.url.path == '/api/v1/transactions/45' &&
          request.method == 'GET') {
        return http.Response(
          jsonEncode({
            'data': {
              'transaction': {
                'id': 45,
                'transaction_number': 'TRX-MOBILE-45',
                'iml_number': 'IML-UJI',
                'status': transactionStatus,
                'scheduled_at': '2030-01-01T00:00:00Z',
                'vendor': 'Vendor Uji',
                'vehicle': 'B 1234 TEST',
                'waste_type': 'Limbah Uji',
                'waste_category': 'Non-B3',
                'origin': 'Lokasi Asal',
                'destination': 'Lokasi Tujuan',
                'document_tonnage': '2.500',
                'net_weight': null,
                'notes': null,
                'documents': [],
                'weighings': [],
                'approvals': [],
              },
              'timeline': [],
            },
          }),
          200,
          headers: {'content-type': 'application/json'},
        );
      }

      if (request.url.path == '/api/v1/transactions/45/in-transit' &&
          request.method == 'PATCH') {
        transactionStatus = 'in_transit';
        return http.Response(
          jsonEncode({
            'data': {
              'transaction': {'status': transactionStatus},
            },
            'message': 'Pengangkutan ditandai sedang dalam perjalanan.',
          }),
          200,
          headers: {'content-type': 'application/json'},
        );
      }

      if (request.url.path == '/api/v1/auth/logout') {
        logoutAuthorization = request.headers['authorization'];
        return http.Response(
          jsonEncode({'message': 'Berhasil logout.'}),
          200,
          headers: {'content-type': 'application/json'},
        );
      }

      return http.Response('', 404);
    });
    final repository = AuthRepository(
      api: AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: client,
      ),
      tokenStorage: tokenStorage,
    );

    await tester.pumpWidget(WasteraApp(repository: repository));
    await tester.pumpAndSettle();

    await tester.enterText(
      find.byType(TextFormField).at(0),
      'uji@example.test',
    );
    await tester.enterText(find.byType(TextFormField).at(1), 'password-uji');
    await tester.tap(find.text('Masuk ke Workspace'));
    await tester.pumpAndSettle();

    expect(find.text('Selamat datang, Pengguna Uji'), findsOneWidget);
    expect(find.text('Pengangkutan aktif'), findsOneWidget);
    expect(find.text('3'), findsOneWidget);
    expect(tokenStorage.token, 'test-access-token');
    expect(meAuthorization, 'Bearer test-access-token');

    await tester.tap(find.byIcon(Icons.menu));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pengangkutan'));
    await tester.pumpAndSettle();
    expect(find.text('TRX-MOBILE-45'), findsOneWidget);
    expect(transactionsAuthorization, 'Bearer test-access-token');
    await tester.tap(find.text('TRX-MOBILE-45'));
    await tester.pumpAndSettle();
    expect(find.text('Detail pengangkutan'), findsOneWidget);
    expect(find.text('IML-UJI'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('Belum ada dokumen pada transaksi ini.'),
      400,
      scrollable: find.byType(Scrollable).last,
    );
    expect(find.text('Belum ada dokumen pada transaksi ini.'), findsOneWidget);
    expect(find.text('Unggah dokumen'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('Tandai dalam perjalanan'),
      400,
      scrollable: find.byType(Scrollable).last,
    );
    await tester.tap(find.text('Tandai dalam perjalanan'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Catat kedatangan'),
      400,
      scrollable: find.byType(Scrollable).last,
    );
    expect(find.text('Catat kedatangan'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tester.pageBack();
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('Keluar'));
    await tester.pumpAndSettle();

    expect(find.text('Masuk ke Workspace'), findsOneWidget);
    expect(logoutAuthorization, 'Bearer test-access-token');
    expect(tokenStorage.token, isNull);
  });

  testWidgets('shows a friendly message when login is rejected', (
    tester,
  ) async {
    final repository = AuthRepository(
      api: AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: MockClient(
          (_) async => http.Response(
            jsonEncode({'message': 'Email atau kata sandi tidak valid.'}),
            401,
            headers: {'content-type': 'application/json'},
          ),
        ),
      ),
      tokenStorage: _MemoryTokenStorage(),
    );

    await tester.pumpWidget(WasteraApp(repository: repository));
    await tester.pumpAndSettle();

    await tester.enterText(
      find.byType(TextFormField).at(0),
      'uji@example.test',
    );
    await tester.enterText(find.byType(TextFormField).at(1), 'salah');
    await tester.tap(find.text('Masuk ke Workspace'));
    await tester.pumpAndSettle();

    expect(find.text('Email atau kata sandi tidak valid.'), findsOneWidget);
  });

  testWidgets('does not request dashboard without its permission', (
    tester,
  ) async {
    final tokenStorage = _MemoryTokenStorage()..token = 'session-token';
    final userData = Map<String, Object?>.from(_userData)
      ..['permissions'] = ['transactions.view'];
    var dashboardRequested = false;
    final repository = AuthRepository(
      api: AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: MockClient((request) async {
          if (request.url.path == '/api/v1/auth/me') {
            expect(request.headers['authorization'], 'Bearer session-token');
            return http.Response(
              jsonEncode({'data': userData}),
              200,
              headers: {'content-type': 'application/json'},
            );
          }
          if (request.url.path == '/api/v1/dashboard') {
            dashboardRequested = true;
          }
          return http.Response('', 404);
        }),
      ),
      tokenStorage: tokenStorage,
    );

    await tester.pumpWidget(WasteraApp(repository: repository));
    await tester.pumpAndSettle();

    expect(find.text('Ringkasan belum tersedia'), findsOneWidget);
    expect(dashboardRequested, isFalse);
  });
}

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/services/auth_api_service.dart';
import 'package:mobile/services/auth_failure.dart';

const Map<String, Object?> _userData = {
  'id': 7,
  'name': 'Admin Uji',
  'email': 'admin@example.test',
  'role': 'admin',
  'permissions': ['users.view'],
};

void main() {
  group('AuthApiService', () {
    test('sends login payload and parses the Sanctum token response', () async {
      final client = MockClient((request) async {
        expect(request.method, 'POST');
        expect(request.url.path, '/api/v1/auth/login');
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        expect(body, {
          'email': 'admin@example.test',
          'password': 'secret',
          'area': 'admin',
          'device_name': 'WASTERA Android',
        });

        return http.Response(
          jsonEncode({
            'data': {
              'access_token': 'sanctum-token',
              'token_type': 'Bearer',
              'expires_at': '2030-01-01T00:00:00Z',
              'user': _userData,
            },
          }),
          200,
          headers: {'content-type': 'application/json'},
        );
      });
      final api = AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: client,
      );

      final response = await api.login(
        email: 'admin@example.test',
        password: 'secret',
        area: 'admin',
        deviceName: 'WASTERA Android',
      );

      expect(response.accessToken, 'sanctum-token');
      expect(response.user.role, 'admin');
      expect(response.user.permissions, ['users.view']);
      api.close();
    });

    test('sends the Bearer token to /me and logout', () async {
      final requests = <http.Request>[];
      final api = AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: MockClient((request) async {
          requests.add(request);
          if (request.url.path.endsWith('/me')) {
            return http.Response(
              jsonEncode({'data': _userData}),
              200,
              headers: {'content-type': 'application/json'},
            );
          }

          return http.Response(
            jsonEncode({'message': 'Berhasil logout.'}),
            200,
            headers: {'content-type': 'application/json'},
          );
        }),
      );

      final user = await api.fetchCurrentUser('token-uji');
      await api.logout('token-uji');

      expect(user.email, 'admin@example.test');
      expect(requests.map((request) => request.url.path), [
        '/api/v1/auth/me',
        '/api/v1/auth/logout',
      ]);
      expect(
        requests.map((request) => request.headers['authorization']),
        everyElement('Bearer token-uji'),
      );
      api.close();
    });

    test(
      'fetches a paginated transaction list with search and status filters',
      () async {
        http.Request? capturedRequest;
        final api = AuthApiService(
          baseUri: Uri.parse('https://wastera.test/api/v1/'),
          client: MockClient((request) async {
            capturedRequest = request;
            return http.Response(
              jsonEncode({
                'data': {
                  'transactions': [
                    {
                      'id': 12,
                      'transaction_number': 'TRX-DEMO',
                      'iml_number': 'IML-TEST',
                      'status': 'scheduled',
                      'scheduled_at': '2030-01-01T00:00:00Z',
                      'vendor': 'Vendor Uji',
                      'vehicle': 'B 1234 TEST',
                      'waste_type': 'Limbah Uji',
                      'waste_category': 'Non-B3',
                      'origin': 'Lokasi Asal',
                      'destination': 'Lokasi Tujuan',
                      'document_tonnage': '2.500',
                      'net_weight': null,
                    },
                  ],
                },
                'meta': {
                  'current_page': 2,
                  'last_page': 4,
                  'per_page': 20,
                  'total': 72,
                },
              }),
              200,
              headers: {'content-type': 'application/json'},
            );
          }),
        );

        final result = await api.fetchTransactions(
          'token-uji',
          page: 2,
          query: 'TRX-DEMO',
          status: 'scheduled',
        );

        expect(capturedRequest?.url.path, '/api/v1/transactions');
        expect(capturedRequest?.url.queryParameters, {
          'page': '2',
          'q': 'TRX-DEMO',
          'status': 'scheduled',
        });
        expect(capturedRequest?.headers['authorization'], 'Bearer token-uji');
        expect(result.currentPage, 2);
        expect(result.total, 72);
        expect(result.transactions.single.transactionNumber, 'TRX-DEMO');
        api.close();
      },
    );

    test('fetches origin and destination locations together from transaction options', () async {
      http.Request? capturedRequest;
      final api = AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: MockClient((request) async {
          capturedRequest = request;
          return http.Response(
            jsonEncode({
              'data': {
                'destination_locations': [
                  {
                    'id': 8,
                    'name': 'Pabrik Penerima',
                    'company_id': 3,
                    'location_type': 'tujuan',
                    'label': 'Pabrik Penerima · PT Penerima',
                  },
                ],
              },
            }),
            200,
            headers: {'content-type': 'application/json'},
          );
        }),
      );

      final options = await api.fetchTransactionOptions('token-uji');

      expect(capturedRequest?.url.path, '/api/v1/transactions/options');
      expect(capturedRequest?.url.queryParameters, isEmpty);
      expect(options['destination_locations'].single['company_id'], 3);
      api.close();
    });

    test(
      'sends weighing actions without client times and fetches stage PDFs',
      () async {
        final requests = <http.Request>[];
        final api = AuthApiService(
          baseUri: Uri.parse('https://wastera.test/api/v1/'),
          client: MockClient((request) async {
            requests.add(request);
            if (request.headers['accept'] == 'application/pdf') {
              return http.Response.bytes(
                [37, 80, 68, 70],
                200,
                headers: {'content-type': 'application/pdf'},
              );
            }

            return http.Response(
              jsonEncode({'message': 'Berhasil.'}),
              200,
              headers: {'content-type': 'application/json'},
            );
          }),
        );

        await api.recordWeighing(
          token: 'token-uji',
          transactionId: '12',
          stage: 'tare',
          weight: '100.000',
        );
        await api.verifyWeighing(
          token: 'token-uji',
          transactionId: '12',
          recordId: '34',
          stage: 'tare',
        );
        await api.correctWeighing(
          token: 'token-uji',
          transactionId: '12',
          recordId: '34',
          stage: 'gross',
          weight: '500.000',
          reason: 'Koreksi hasil timbang.',
        );
        await api.decideWeighing(
          token: 'token-uji',
          transactionId: '12',
          decision: 'rejected',
          note: 'Bukti timbang perlu diperiksa.',
        );
        final pdf = await api.fetchWeighingDocument(
          token: 'token-uji',
          transactionId: '12',
          recordId: '34',
          stage: 'tare',
          version: 2,
          download: true,
        );

        expect(
          requests.map((request) => '${request.method} ${request.url.path}'),
          [
            'POST /api/v1/transactions/12/weighings/tare',
            'PATCH /api/v1/transactions/12/weighings/34/verify-tare',
            'PATCH /api/v1/transactions/12/weighings/34/correct',
            'PATCH /api/v1/transactions/12/weighing-approval',
            'GET /api/v1/transactions/12/weighings/34/document',
          ],
        );
        expect(jsonDecode(requests.first.body), {'tare_weight': '100.000'});
        expect(
          requests.every(
            (request) => request.headers['authorization'] == 'Bearer token-uji',
          ),
          isTrue,
        );
        expect(requests.last.url.queryParameters, {
          'stage': 'tare',
          'version': '2',
          'download': '1',
        });
        expect(pdf.bodyBytes, [37, 80, 68, 70]);
        api.close();
      },
    );

    test('translates authentication and server errors', () async {
      final invalidLoginApi = AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: MockClient(
          (_) async => http.Response(
            jsonEncode({'message': 'Email atau kata sandi tidak valid.'}),
            401,
            headers: {'content-type': 'application/json'},
          ),
        ),
      );

      await expectLater(
        invalidLoginApi.login(
          email: 'no@example.test',
          password: 'wrong',
          area: 'workspace',
          deviceName: 'WASTERA Android',
        ),
        throwsA(
          isA<AuthFailure>()
              .having((failure) => failure.statusCode, 'statusCode', 401)
              .having(
                (failure) => failure.message,
                'message',
                'Email atau kata sandi tidak valid.',
              ),
        ),
      );
      invalidLoginApi.close();

      final serverErrorApi = AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: MockClient((_) async => http.Response('error', 503)),
      );

      await expectLater(
        serverErrorApi.fetchCurrentUser('token-uji'),
        throwsA(
          isA<AuthFailure>().having(
            (failure) => failure.message,
            'message',
            'Server sedang bermasalah. Coba beberapa saat lagi.',
          ),
        ),
      );
      serverErrorApi.close();
    });

    test('rejects a successful response with an invalid JSON shape', () async {
      final api = AuthApiService(
        baseUri: Uri.parse('https://wastera.test/api/v1/'),
        client: MockClient(
          (_) async => http.Response(
            jsonEncode({'unexpected': true}),
            200,
            headers: {'content-type': 'application/json'},
          ),
        ),
      );

      await expectLater(
        api.fetchCurrentUser('token-uji'),
        throwsA(
          isA<AuthFailure>().having(
            (failure) => failure.message,
            'message',
            'Format data pengguna dari server tidak valid.',
          ),
        ),
      );
      api.close();
    });
  });
}

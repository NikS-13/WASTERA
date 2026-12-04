import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:http/http.dart' as http;
import 'package:mobile/models/authenticated_user.dart';
import 'package:mobile/models/dashboard_snapshot.dart';
import 'package:mobile/models/transport_transactions_page.dart';
import 'package:mobile/services/auth_failure.dart';

class AuthApiService {
  AuthApiService({required this.baseUri, http.Client? client})
    : _client = client ?? http.Client();

  static const Duration _requestTimeout = Duration(seconds: 15);

  final Uri baseUri;
  final http.Client _client;

  Future<LoginResponse> login({
    required String email,
    required String password,
    required String area,
    required String deviceName,
  }) async {
    final response = await _request(
      method: 'POST',
      path: 'auth/login',
      body: {
        'email': email,
        'password': password,
        'area': area,
        'device_name': deviceName,
      },
    );

    try {
      return LoginResponse.fromJson(_dataFrom(response));
    } on FormatException {
      throw const AuthFailure('Format data login dari server tidak valid.');
    }
  }

  Future<AuthenticatedUser> fetchCurrentUser(String token) async {
    final response = await _request(
      method: 'GET',
      path: 'auth/me',
      token: token,
    );

    try {
      return AuthenticatedUser.fromJson(_dataFrom(response));
    } on FormatException {
      throw const AuthFailure('Format data pengguna dari server tidak valid.');
    }
  }

  Future<DashboardSnapshot> fetchDashboard(String token) async {
    final response = await _request(
      method: 'GET',
      path: 'dashboard',
      token: token,
    );

    try {
      return DashboardSnapshot.fromJson(_dataFrom(response));
    } on FormatException {
      throw const AuthFailure('Format data dashboard dari server tidak valid.');
    }
  }

  Future<TransportTransactionsPage> fetchTransactions(
    String token, {
    int page = 1,
    String? query,
    String? status,
  }) async {
    final queryParameters = <String, String>{'page': page.toString()};
    if (query != null && query.trim().isNotEmpty) {
      queryParameters['q'] = query.trim();
    }
    if (status != null && status.isNotEmpty) {
      queryParameters['status'] = status;
    }

    final response = await _request(
      method: 'GET',
      path: 'transactions?${Uri(queryParameters: queryParameters).query}',
      token: token,
    );

    try {
      return TransportTransactionsPage.fromJson(response);
    } on FormatException {
      throw const AuthFailure(
        'Format daftar pengangkutan dari server tidak valid.',
      );
    }
  }

  Future<Map<String, dynamic>> fetchTransactionOptions(
    String token, {
    String? transactionId,
  }) async {
    final parameters = <String, String>{
      if (transactionId != null) 'transaction_id': transactionId,
    };
    final query = parameters.isEmpty
        ? ''
        : '?${Uri(queryParameters: parameters).query}';
    final response = await _request(
      method: 'GET',
      path: 'transactions/options$query',
      token: token,
    );
    return _dataFrom(response);
  }

  Future<Map<String, dynamic>> fetchTransaction(
    String token,
    String transactionId,
  ) async {
    final response = await _request(
      method: 'GET',
      path: 'transactions/$transactionId',
      token: token,
    );
    return _dataFrom(response);
  }

  Future<Map<String, dynamic>> createTransaction(
    String token,
    Map<String, Object?> data,
  ) async {
    return _request(
      method: 'POST',
      path: 'transactions',
      token: token,
      body: data,
    );
  }

  Future<Map<String, dynamic>> updateTransaction(
    String token,
    String transactionId,
    Map<String, Object?> data,
  ) async {
    return _request(
      method: 'PUT',
      path: 'transactions/$transactionId',
      token: token,
      body: data,
    );
  }

  Future<Map<String, dynamic>> transitionTransaction(
    String token,
    String transactionId,
    String action, {
    Map<String, Object?>? data,
  }) async {
    return _request(
      method: 'PATCH',
      path: 'transactions/$transactionId/$action',
      token: token,
      body: data,
    );
  }

  Future<Map<String, dynamic>> recordWeighing({
    required String token,
    required String transactionId,
    required String stage,
    required String weight,
  }) {
    return _request(
      method: 'POST',
      path: 'transactions/$transactionId/weighings/$stage',
      token: token,
      body: {(stage == 'tare' ? 'tare_weight' : 'gross_weight'): weight},
    );
  }

  Future<Map<String, dynamic>> verifyWeighing({
    required String token,
    required String transactionId,
    required String recordId,
    required String stage,
  }) {
    return _request(
      method: 'PATCH',
      path: 'transactions/$transactionId/weighings/$recordId/verify-$stage',
      token: token,
    );
  }

  Future<Map<String, dynamic>> correctWeighing({
    required String token,
    required String transactionId,
    required String recordId,
    required String stage,
    required String weight,
    required String reason,
  }) {
    return _request(
      method: 'PATCH',
      path: 'transactions/$transactionId/weighings/$recordId/correct',
      token: token,
      body: {'stage': stage, 'weight': weight, 'reason': reason},
    );
  }

  Future<Map<String, dynamic>> decideWeighing({
    required String token,
    required String transactionId,
    required String decision,
    String? note,
  }) {
    return _request(
      method: 'PATCH',
      path: 'transactions/$transactionId/weighing-approval',
      token: token,
      body: {'decision': decision, if (note != null) 'note': note},
    );
  }

  Future<http.Response> fetchWeighingDocument({
    required String token,
    required String transactionId,
    required String recordId,
    required String stage,
    int? version,
    required bool download,
  }) async {
    final parameters = <String, String>{
      'stage': stage,
      if (version != null) 'version': version.toString(),
      'download': download ? '1' : '0',
    };
    final request =
        http.Request(
            'GET',
            baseUri.resolve(
              'transactions/$transactionId/weighings/$recordId/document?'
              '${Uri(queryParameters: parameters).query}',
            ),
          )
          ..headers['Accept'] = 'application/pdf'
          ..headers['Authorization'] = 'Bearer $token';
    final response = await _send(request);
    if (response.statusCode < 200 || response.statusCode >= 300) {
      _throwForResponse(response);
    }

    return response;
  }

  Future<Map<String, dynamic>> uploadDocument({
    required String token,
    required String transactionId,
    required String fileName,
    required Uint8List bytes,
    String? documentType,
    String? replaceDocumentId,
  }) async {
    final path = replaceDocumentId == null
        ? 'transactions/$transactionId/documents'
        : 'transactions/$transactionId/documents/$replaceDocumentId/replace';
    final request = http.MultipartRequest('POST', baseUri.resolve(path))
      ..headers['Accept'] = 'application/json'
      ..headers['Authorization'] = 'Bearer $token'
      ..files.add(
        http.MultipartFile.fromBytes('document', bytes, filename: fileName),
      );

    if (documentType != null) {
      request.fields['document_type'] = documentType;
    }

    return _jsonResponse(await _send(request));
  }

  Future<Map<String, dynamic>> archiveDocument({
    required String token,
    required String transactionId,
    required String documentId,
  }) {
    return _request(
      method: 'DELETE',
      path: 'transactions/$transactionId/documents/$documentId',
      token: token,
    );
  }

  Future<Map<String, dynamic>> verifyDocument({
    required String token,
    required String transactionId,
    required String documentId,
    required String decision,
    String? note,
  }) {
    return _request(
      method: 'PATCH',
      path: 'transactions/$transactionId/documents/$documentId/verify',
      token: token,
      body: {'decision': decision, 'note': note},
    );
  }

  Future<http.Response> fetchDocumentFile({
    required String token,
    required String transactionId,
    required String documentId,
    required bool preview,
  }) async {
    final action = preview ? 'preview' : 'download';
    final request =
        http.Request(
            'GET',
            baseUri.resolve(
              'transactions/$transactionId/documents/$documentId/$action',
            ),
          )
          ..headers['Accept'] = '*/*'
          ..headers['Authorization'] = 'Bearer $token';
    final response = await _send(request);

    if (response.statusCode < 200 || response.statusCode >= 300) {
      _throwForResponse(response);
    }

    return response;
  }

  Future<void> logout(String token) async {
    await _request(method: 'POST', path: 'auth/logout', token: token);
  }

  Future<Map<String, dynamic>> _request({
    required String method,
    required String path,
    String? token,
    Map<String, Object?>? body,
  }) async {
    final request = http.Request(method, baseUri.resolve(path))
      ..headers['Accept'] = 'application/json';

    if (body != null) {
      request.headers['Content-Type'] = 'application/json; charset=utf-8';
      request.body = jsonEncode(body);
    }

    if (token != null) {
      request.headers['Authorization'] = 'Bearer $token';
    }

    return _jsonResponse(await _send(request));
  }

  Future<http.Response> _send(http.BaseRequest request) async {
    try {
      final streamedResponse = await _client
          .send(request)
          .timeout(_requestTimeout);
      return await http.Response.fromStream(streamedResponse)
          .timeout(_requestTimeout);
    } on SocketException {
      throw const AuthFailure(
        'Tidak dapat terhubung ke server. Periksa jaringan dan alamat API.',
      );
    } on http.ClientException {
      throw const AuthFailure(
        'Tidak dapat terhubung ke server. Periksa jaringan dan alamat API.',
      );
    } on TimeoutException {
      throw const AuthFailure(
        'Server terlalu lama merespons. Coba kembali beberapa saat lagi.',
      );
    }
  }

  Map<String, dynamic> _jsonResponse(http.Response response) {
    final Object? payload;
    try {
      final responseBody = utf8.decode(response.bodyBytes);
      payload = responseBody.isEmpty ? null : jsonDecode(responseBody);
    } on FormatException {
      throw AuthFailure(
        _messageForStatus(response.statusCode, null),
        statusCode: response.statusCode,
      );
    }

    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw AuthFailure(
        _messageForStatus(response.statusCode, _serverMessage(payload)),
        statusCode: response.statusCode,
      );
    }

    if (payload is! Map<String, dynamic>) {
      throw AuthFailure(
        'Format respons server tidak sesuai.',
        statusCode: response.statusCode,
      );
    }

    return payload;
  }

  Never _throwForResponse(http.Response response) {
    Object? payload;
    try {
      payload = jsonDecode(utf8.decode(response.bodyBytes));
    } on FormatException {
      payload = null;
    }

    throw AuthFailure(
      _messageForStatus(response.statusCode, _serverMessage(payload)),
      statusCode: response.statusCode,
    );
  }

  Map<String, dynamic> _dataFrom(Map<String, dynamic> response) {
    final data = response['data'];
    if (data is! Map<String, dynamic>) {
      throw const FormatException('Data respons tidak tersedia.');
    }

    return data;
  }

  String? _serverMessage(Object? payload) {
    if (payload is! Map<String, dynamic>) {
      return null;
    }

    final message = payload['message'];
    if (message is String && message.trim().isNotEmpty) {
      return message;
    }

    final errors = payload['errors'];
    if (errors is Map<String, dynamic>) {
      for (final value in errors.values) {
        if (value is List && value.isNotEmpty && value.first is String) {
          return value.first as String;
        }
      }
    }

    return null;
  }

  String _messageForStatus(int statusCode, String? serverMessage) {
    final normalizedMessage = serverMessage?.toLowerCase() ?? '';

    if (statusCode == 401) {
      if (normalizedMessage.contains('email') ||
          normalizedMessage.contains('kata sandi')) {
        return 'Email atau kata sandi tidak valid.';
      }

      return 'Sesi tidak valid atau telah berakhir. Silakan masuk kembali.';
    }

    if (statusCode == 403) {
      if (normalizedMessage.contains('tidak aktif')) {
        return 'Akun tidak aktif. Hubungi administrator WASTERA.';
      }
      if (normalizedMessage.contains('berwenang')) {
        return 'Akun tidak memiliki akses ke jenis login ini.';
      }

      return 'Akses ditolak untuk akun ini.';
    }

    if (statusCode == 422) {
      return serverMessage ?? 'Periksa kembali data login yang dimasukkan.';
    }

    if (statusCode == 429) {
      return 'Terlalu banyak percobaan login. Tunggu sebentar lalu coba lagi.';
    }

    if (statusCode >= 500) {
      return 'Server sedang bermasalah. Coba beberapa saat lagi.';
    }

    return serverMessage ?? 'Permintaan gagal (HTTP $statusCode).';
  }

  void close() {
    _client.close();
  }
}

import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;
import 'package:mobile/models/authenticated_user.dart';
import 'package:mobile/models/dashboard_snapshot.dart';
import 'package:mobile/models/transport_transactions_page.dart';
import 'package:mobile/services/auth_api_service.dart';
import 'package:mobile/services/auth_failure.dart';

abstract interface class TokenStorage {
  Future<String?> read();

  Future<void> write(String token);

  Future<void> clear();
}

class SecureTokenStorage implements TokenStorage {
  SecureTokenStorage({FlutterSecureStorage? storage})
    : _storage = storage ?? const FlutterSecureStorage();

  static const String _tokenKey = 'wastera_access_token';

  final FlutterSecureStorage _storage;

  @override
  Future<String?> read() async {
    try {
      return await _storage.read(key: _tokenKey);
    } on PlatformException {
      throw const AuthFailure('Penyimpanan sesi aman tidak dapat diakses.');
    }
  }

  @override
  Future<void> write(String token) async {
    try {
      await _storage.write(key: _tokenKey, value: token);
    } on PlatformException {
      throw const AuthFailure('Token sesi tidak dapat disimpan dengan aman.');
    }
  }

  @override
  Future<void> clear() async {
    try {
      await _storage.delete(key: _tokenKey);
    } on PlatformException {
      throw const AuthFailure('Token sesi lokal tidak dapat dihapus.');
    }
  }
}

class AuthRepository {
  const AuthRepository({required this.api, required this.tokenStorage});

  final AuthApiService api;
  final TokenStorage tokenStorage;

  Future<bool> hasStoredToken() async {
    final token = await tokenStorage.read();
    return token != null && token.isNotEmpty;
  }

  Future<AuthenticatedUser?> restoreSession() async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      return null;
    }

    try {
      return await api.fetchCurrentUser(token);
    } on AuthFailure catch (failure) {
      if (failure.statusCode == 401 || failure.statusCode == 403) {
        await tokenStorage.clear();
      }

      rethrow;
    }
  }

  Future<DashboardSnapshot> fetchDashboard() async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    try {
      return await api.fetchDashboard(token);
    } on AuthFailure catch (failure) {
      if (failure.statusCode == 401) {
        await tokenStorage.clear();
      }

      rethrow;
    }
  }

  Future<TransportTransactionsPage> fetchTransactions({
    int page = 1,
    String? query,
    String? status,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    try {
      return await api.fetchTransactions(
        token,
        page: page,
        query: query,
        status: status,
      );
    } on AuthFailure catch (failure) {
      if (failure.statusCode == 401) {
        await tokenStorage.clear();
      }
      rethrow;
    }
  }

  Future<Map<String, dynamic>> fetchTransactionOptions({
    String? transactionId,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.fetchTransactionOptions(
        token,
        transactionId: transactionId,
      ),
    );
  }

  Future<Map<String, dynamic>> fetchTransaction(String transactionId) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.fetchTransaction(token, transactionId),
    );
  }

  Future<Map<String, dynamic>> createTransaction(
    Map<String, Object?> data,
  ) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.createTransaction(token, data),
    );
  }

  Future<Map<String, dynamic>> updateTransaction(
    String transactionId,
    Map<String, Object?> data,
  ) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.updateTransaction(token, transactionId, data),
    );
  }

  Future<Map<String, dynamic>> transitionTransaction(
    String transactionId,
    String action, {
    Map<String, Object?>? data,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.transitionTransaction(token, transactionId, action, data: data),
    );
  }

  Future<Map<String, dynamic>> recordWeighing({
    required String transactionId,
    required String stage,
    required String weight,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.recordWeighing(
        token: token,
        transactionId: transactionId,
        stage: stage,
        weight: weight,
      ),
    );
  }

  Future<Map<String, dynamic>> verifyWeighing({
    required String transactionId,
    required String recordId,
    required String stage,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.verifyWeighing(
        token: token,
        transactionId: transactionId,
        recordId: recordId,
        stage: stage,
      ),
    );
  }

  Future<Map<String, dynamic>> correctWeighing({
    required String transactionId,
    required String recordId,
    required String stage,
    required String weight,
    required String reason,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.correctWeighing(
        token: token,
        transactionId: transactionId,
        recordId: recordId,
        stage: stage,
        weight: weight,
        reason: reason,
      ),
    );
  }

  Future<Map<String, dynamic>> decideWeighing({
    required String transactionId,
    required String decision,
    String? note,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.decideWeighing(
        token: token,
        transactionId: transactionId,
        decision: decision,
        note: note,
      ),
    );
  }

  Future<http.Response> fetchWeighingDocument({
    required String transactionId,
    required String recordId,
    required String stage,
    int? version,
    required bool download,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.fetchWeighingDocument(
        token: token,
        transactionId: transactionId,
        recordId: recordId,
        stage: stage,
        version: version,
        download: download,
      ),
    );
  }

  Future<Map<String, dynamic>> uploadDocument({
    required String transactionId,
    required String fileName,
    required Uint8List bytes,
    String? documentType,
    String? replaceDocumentId,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.uploadDocument(
        token: token,
        transactionId: transactionId,
        fileName: fileName,
        bytes: bytes,
        documentType: documentType,
        replaceDocumentId: replaceDocumentId,
      ),
    );
  }

  Future<Map<String, dynamic>> archiveDocument({
    required String transactionId,
    required String documentId,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.archiveDocument(
        token: token,
        transactionId: transactionId,
        documentId: documentId,
      ),
    );
  }

  Future<Map<String, dynamic>> verifyDocument({
    required String transactionId,
    required String documentId,
    required String decision,
    String? note,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.verifyDocument(
        token: token,
        transactionId: transactionId,
        documentId: documentId,
        decision: decision,
        note: note,
      ),
    );
  }

  Future<http.Response> fetchDocumentFile({
    required String transactionId,
    required String documentId,
    required bool preview,
  }) async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      throw const AuthFailure('Sesi tidak tersedia. Silakan masuk kembali.');
    }

    return _authenticatedRequest(
      token,
      () => api.fetchDocumentFile(
        token: token,
        transactionId: transactionId,
        documentId: documentId,
        preview: preview,
      ),
    );
  }

  Future<AuthenticatedUser> login({
    required String email,
    required String password,
    required String area,
  }) async {
    final response = await api.login(
      email: email.trim(),
      password: password,
      area: area,
      deviceName: 'WASTERA Android',
    );
    await tokenStorage.write(response.accessToken);

    try {
      return await api.fetchCurrentUser(response.accessToken);
    } on AuthFailure catch (failure) {
      if (failure.statusCode == 401 || failure.statusCode == 403) {
        await tokenStorage.clear();
      }

      rethrow;
    }
  }

  Future<T> _authenticatedRequest<T>(
    String token,
    Future<T> Function() send,
  ) async {
    try {
      return await send();
    } on AuthFailure catch (failure) {
      if (failure.statusCode == 401) {
        await tokenStorage.clear();
      }

      rethrow;
    }
  }

  Future<void> logout() async {
    final token = await tokenStorage.read();
    if (token == null || token.isEmpty) {
      return;
    }

    try {
      await api.logout(token);
    } on AuthFailure catch (failure) {
      if (failure.statusCode != 401) {
        rethrow;
      }
    }

    await tokenStorage.clear();
  }
}

import 'package:flutter/foundation.dart';

class ApiConfig {
  const ApiConfig._({required this.baseUri});

  static const String _defaultBaseUrl = 'http://192.168.97.237:8000/api/v1/';

  final Uri baseUri;

  factory ApiConfig.fromEnvironment() {
    const baseUrl = String.fromEnvironment(
      'API_BASE_URL',
      defaultValue: _defaultBaseUrl,
    );``

    return ApiConfig.fromBaseUrl(baseUrl);
  }

  factory ApiConfig.fromBaseUrl(
    String value, {
    bool requireHttps = kReleaseMode,
  }) {
    final uri = Uri.tryParse(value);
    if (uri == null ||
        !uri.isAbsolute ||
        uri.host.isEmpty ||
        uri.userInfo.isNotEmpty ||
        uri.hasQuery ||
        uri.hasFragment ||
        (uri.scheme != 'http' && uri.scheme != 'https')) {
      throw const FormatException(
        'API_BASE_URL harus berupa URL HTTP(S) yang valid.',
      );
    }

    if (requireHttps && uri.scheme != 'https') {
      throw const FormatException(
        'API_BASE_URL harus menggunakan HTTPS pada build production.',
      );
    }

    final normalizedUri = uri.path.endsWith('/')
        ? uri
        : uri.replace(path: '${uri.path}/');

    return ApiConfig._(baseUri: normalizedUri);
  }
}

import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';
import 'package:mobile/config/api_config.dart';
import 'package:mobile/services/auth_api_service.dart';
import 'package:mobile/services/auth_failure.dart';

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('Android reaches Laravel login endpoint', (tester) async {
    final api = AuthApiService(baseUri: ApiConfig.fromEnvironment().baseUri);

    try {
      await api.login(
        email:
            'stage5-${DateTime.now().microsecondsSinceEpoch}@example.invalid',
        password: 'invalid-smoke-test-password',
        area: 'workspace',
        deviceName: 'WASTERA Android smoke test',
      );
      fail('Laravel should reject the reserved invalid test account.');
    } on AuthFailure catch (failure) {
      expect(failure.statusCode, 401);
      expect(failure.message, 'Email atau kata sandi tidak valid.');
    } finally {
      api.close();
    }
  });
}

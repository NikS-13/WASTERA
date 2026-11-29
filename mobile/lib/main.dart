import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:mobile/config/api_config.dart';
import 'package:mobile/models/authenticated_user.dart';
import 'package:mobile/models/dashboard_snapshot.dart';
import 'package:mobile/screens/login_screen.dart';
import 'package:mobile/screens/session_screen.dart';
import 'package:mobile/screens/transactions_screen.dart';
import 'package:mobile/services/auth_api_service.dart';
import 'package:mobile/services/auth_failure.dart';
import 'package:mobile/services/auth_repository.dart';
import 'package:mobile/theme/wastera_theme.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();

  final api = AuthApiService(baseUri: ApiConfig.fromEnvironment().baseUri);
  final repository = AuthRepository(
    api: api,
    tokenStorage: SecureTokenStorage(),
  );

  runApp(WasteraApp(repository: repository));
}

class WasteraApp extends StatefulWidget {
  const WasteraApp({super.key, required this.repository});

  final AuthRepository repository;

  @override
  State<WasteraApp> createState() => _WasteraAppState();
}

class _WasteraAppState extends State<WasteraApp> {
  AuthenticatedUser? _user;
  DashboardSnapshot? _dashboard;
  String? _errorMessage;
  bool _isBusy = true;
  bool _isCheckingSession = true;
  bool _canRetrySession = false;

  @override
  void initState() {
    super.initState();
    unawaited(_restoreSession());
  }

  Future<void> _restoreSession({bool showLoading = false}) async {
    if (showLoading) {
      setState(() {
        _isBusy = true;
        _errorMessage = null;
        _canRetrySession = false;
      });
    }

    try {
      final user = await widget.repository.restoreSession();
      if (!mounted) {
        return;
      }

      setState(() {
        _user = user;
        _dashboard = null;
        _errorMessage = null;
        _canRetrySession = false;
      });
      if (user != null) {
        await _loadDashboard();
      }
    } on AuthFailure catch (failure) {
      if (!mounted) {
        return;
      }

      setState(() {
        _user = null;
        _dashboard = null;
        _errorMessage = failure.message;
        _canRetrySession = failure.statusCode == null;
      });
    } finally {
      if (mounted) {
        setState(() {
          _isBusy = false;
          _isCheckingSession = false;
        });
      }
    }
  }

  Future<void> _login({
    required String email,
    required String password,
    required String area,
  }) async {
    setState(() {
      _isBusy = true;
      _errorMessage = null;
      _canRetrySession = false;
    });

    try {
      final user = await widget.repository.login(
        email: email,
        password: password,
        area: area,
      );
      if (!mounted) {
        return;
      }

      setState(() {
        _user = user;
        _dashboard = null;
      });
      await _loadDashboard();
    } on AuthFailure catch (failure) {
      if (!mounted) {
        return;
      }

      var canRetrySession = false;
      if (failure.statusCode == null) {
        try {
          canRetrySession = await widget.repository.hasStoredToken();
        } on AuthFailure catch (storageFailure) {
          setState(() {
            _errorMessage = storageFailure.message;
          });
          return;
        }
      }

      setState(() {
        _errorMessage = failure.message;
        _canRetrySession = canRetrySession;
      });
    } finally {
      if (mounted) {
        setState(() {
          _isBusy = false;
        });
      }
    }
  }

  Future<void> _logout() async {
    setState(() {
      _isBusy = true;
      _errorMessage = null;
    });

    try {
      await widget.repository.logout();
      if (!mounted) {
        return;
      }

      setState(() {
        _user = null;
        _dashboard = null;
      });
    } on AuthFailure catch (failure) {
      if (!mounted) {
        return;
      }

      setState(() {
        _errorMessage = failure.message;
      });
    } finally {
      if (mounted) {
        setState(() {
          _isBusy = false;
        });
      }
    }
  }

  Future<void> _loadDashboard() async {
    final user = _user;
    if (user == null || !user.permissions.contains('dashboard.view')) {
      if (mounted) {
        setState(() {
          _dashboard = null;
        });
      }
      return;
    }

    try {
      final dashboard = await widget.repository.fetchDashboard();
      if (mounted) {
        setState(() {
          _dashboard = dashboard;
          _errorMessage = null;
        });
      }
    } on AuthFailure catch (failure) {
      if (!mounted) {
        return;
      }

      if (failure.statusCode == 401) {
        setState(() {
          _user = null;
          _dashboard = null;
          _errorMessage = failure.message;
        });
        return;
      }

      setState(() {
        _errorMessage = failure.message;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'WASTERA',
      theme: WasteraTheme.light,
      home: _isCheckingSession
          ? const _SessionLoadingScreen()
          : _user == null
          ? LoginScreen(
              isBusy: _isBusy,
              errorMessage: _errorMessage,
              onLogin: _login,
              onRetrySession: _canRetrySession
                  ? () => _restoreSession(showLoading: true)
                  : null,
            )
          : SessionScreen(
              user: _user!,
              dashboard: _dashboard,
              isBusy: _isBusy,
              errorMessage: _errorMessage,
              onLogout: _logout,
              onRefresh:
                  _isBusy || !_user!.permissions.contains('dashboard.view')
                  ? null
                  : _loadDashboard,
              onOpenTransactions: (context) {
                Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => TransactionsScreen(
                      repository: widget.repository,
                      user: _user!,
                      onLogout: _logout,
                    ),
                  ),
                );
              },
            ),
    );
  }
}

class _SessionLoadingScreen extends StatelessWidget {
  const _SessionLoadingScreen();

  @override
  Widget build(BuildContext context) {
    return const Scaffold(
      body: Center(
        child: Padding(
          padding: EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              CircularProgressIndicator(),
              SizedBox(height: 16),
              Text('Memeriksa sesi WASTERA...'),
            ],
          ),
        ),
      ),
    );
  }
}

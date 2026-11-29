import 'package:material_ui/material_ui.dart';
import 'package:mobile/theme/wastera_theme.dart';
import 'package:mobile/widgets/common/wastera_widgets.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({
    super.key,
    required this.isBusy,
    required this.errorMessage,
    required this.onLogin,
    this.onRetrySession,
  });

  final bool isBusy;
  final String? errorMessage;
  final Future<void> Function({
    required String email,
    required String password,
    required String area,
  })
  onLogin;
  final VoidCallback? onRetrySession;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();

  String _area = 'workspace';
  bool _obscurePassword = true;

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) {
      return;
    }

    await widget.onLogin(
      email: _emailController.text.trim(),
      password: _passwordController.text,
      area: _area,
    );
  }

  @override
  Widget build(BuildContext context) {
    final colorScheme = Theme.of(context).colorScheme;

    return Scaffold(
      body: DecoratedBox(
        decoration: const BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [Color(0xFFE7F1E5), WasteraColors.background],
          ),
        ),
        child: SafeArea(
          child: LayoutBuilder(
            builder: (context, constraints) {
              return SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(20, 28, 20, 28),
                child: ConstrainedBox(
                  constraints: BoxConstraints(
                    minHeight: constraints.maxHeight - 48,
                  ),
                  child: Center(
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 440),
                      child: Form(
                        key: _formKey,
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Center(
                              child: Image.asset(
                                'assets/images/wastera-logo.png',
                                width: 250,
                                height: 54,
                                fit: BoxFit.contain,
                              ),
                            ),
                            const SizedBox(height: 22),
                            Text(
                              'Masuk ke sistem internal',
                              textAlign: TextAlign.center,
                              style: Theme.of(context).textTheme.headlineSmall
                                  ?.copyWith(
                                    fontSize: 22,
                                    color: WasteraColors.primaryDeep,
                                  ),
                            ),
                            const SizedBox(height: 7),
                            Text(
                              'Gunakan akun WASTERA yang telah terdaftar.',
                              textAlign: TextAlign.center,
                              style: Theme.of(context).textTheme.bodyMedium
                                  ?.copyWith(
                                    color: colorScheme.onSurfaceVariant,
                                  ),
                            ),
                            const SizedBox(height: 24),
                            WasteraPanel(
                              padding: const EdgeInsets.all(20),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  SegmentedButton<String>(
                                    segments: const [
                                      ButtonSegment(
                                        value: 'workspace',
                                        label: Text('Workspace'),
                                        icon: Icon(Icons.work_outline),
                                      ),
                                      ButtonSegment(
                                        value: 'admin',
                                        label: Text('Admin'),
                                        icon: Icon(
                                          Icons.admin_panel_settings_outlined,
                                        ),
                                      ),
                                    ],
                                    selected: {_area},
                                    onSelectionChanged: widget.isBusy
                                        ? null
                                        : (selection) {
                                            setState(() {
                                              _area = selection.first;
                                            });
                                          },
                                  ),
                                  const SizedBox(height: 20),
                                  TextFormField(
                                    controller: _emailController,
                                    enabled: !widget.isBusy,
                                    keyboardType: TextInputType.emailAddress,
                                    textInputAction: TextInputAction.next,
                                    autofillHints: const [
                                      AutofillHints.username,
                                    ],
                                    decoration: const InputDecoration(
                                      labelText: 'Email',
                                      prefixIcon: Icon(Icons.alternate_email),
                                    ),
                                    validator: (value) {
                                      final email = value?.trim() ?? '';
                                      if (email.isEmpty) {
                                        return 'Email wajib diisi.';
                                      }
                                      if (!email.contains('@')) {
                                        return 'Masukkan alamat email yang valid.';
                                      }
                                      return null;
                                    },
                                  ),
                                  const SizedBox(height: 14),
                                  TextFormField(
                                    controller: _passwordController,
                                    enabled: !widget.isBusy,
                                    obscureText: _obscurePassword,
                                    textInputAction: TextInputAction.done,
                                    autofillHints: const [
                                      AutofillHints.password,
                                    ],
                                    onFieldSubmitted: widget.isBusy
                                        ? null
                                        : (_) => _submit(),
                                    decoration: InputDecoration(
                                      labelText: 'Kata sandi',
                                      prefixIcon: const Icon(
                                        Icons.lock_outline,
                                      ),
                                      suffixIcon: IconButton(
                                        tooltip: _obscurePassword
                                            ? 'Tampilkan kata sandi'
                                            : 'Sembunyikan kata sandi',
                                        onPressed: widget.isBusy
                                            ? null
                                            : () {
                                                setState(() {
                                                  _obscurePassword =
                                                      !_obscurePassword;
                                                });
                                              },
                                        icon: Icon(
                                          _obscurePassword
                                              ? Icons.visibility_outlined
                                              : Icons.visibility_off_outlined,
                                        ),
                                      ),
                                    ),
                                    validator: (value) {
                                      if (value == null || value.isEmpty) {
                                        return 'Kata sandi wajib diisi.';
                                      }
                                      return null;
                                    },
                                  ),
                                  if (widget.errorMessage != null) ...[
                                    const SizedBox(height: 16),
                                    WasteraErrorState(
                                      title: 'Tidak dapat masuk',
                                      message: widget.errorMessage!,
                                    ),
                                    if (widget.onRetrySession != null) ...[
                                      const SizedBox(height: 8),
                                      WasteraSecondaryButton(
                                        onPressed: widget.isBusy
                                            ? null
                                            : widget.onRetrySession,
                                        icon: const Icon(Icons.refresh),
                                        label: 'Coba pulihkan sesi',
                                      ),
                                    ],
                                  ],
                                  const SizedBox(height: 20),
                                  WasteraPrimaryButton(
                                    onPressed: widget.isBusy ? null : _submit,
                                    isLoading: widget.isBusy,
                                    icon: const Icon(Icons.login_outlined),
                                    label: _area == 'admin'
                                        ? 'Masuk sebagai Admin'
                                        : 'Masuk ke Workspace',
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(height: 18),
                            Text(
                              'Akses mengikuti hak yang diberikan pada akun Anda.',
                              textAlign: TextAlign.center,
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              );
            },
          ),
        ),
      ),
    );
  }
}

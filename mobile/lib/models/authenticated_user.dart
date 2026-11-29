class AuthenticatedUser {
  const AuthenticatedUser({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    required this.permissions,
  });

  final String id;
  final String name;
  final String email;
  final String role;
  final List<String> permissions;

  factory AuthenticatedUser.fromJson(Map<String, dynamic> json) {
    final id = json['id'];
    final permissions = json['permissions'];

    if ((id is! int && id is! String) ||
        permissions is! List ||
        permissions.any((permission) => permission is! String)) {
      throw const FormatException('Data pengguna tidak sesuai format.');
    }

    return AuthenticatedUser(
      id: id.toString(),
      name: _requiredString(json, 'name'),
      email: _requiredString(json, 'email'),
      role: _requiredString(json, 'role'),
      permissions: List<String>.unmodifiable(permissions.cast<String>()),
    );
  }
}

class LoginResponse {
  const LoginResponse({
    required this.accessToken,
    required this.expiresAt,
    required this.user,
  });

  final String accessToken;
  final DateTime expiresAt;
  final AuthenticatedUser user;

  factory LoginResponse.fromJson(Map<String, dynamic> json) {
    final tokenType = _requiredString(json, 'token_type');
    final expiresAt = DateTime.tryParse(_requiredString(json, 'expires_at'));

    if (tokenType.toLowerCase() != 'bearer' || expiresAt == null) {
      throw const FormatException('Data token tidak sesuai format.');
    }

    final user = json['user'];
    if (user is! Map<String, dynamic>) {
      throw const FormatException('Data pengguna tidak sesuai format.');
    }

    return LoginResponse(
      accessToken: _requiredString(json, 'access_token'),
      expiresAt: expiresAt,
      user: AuthenticatedUser.fromJson(user),
    );
  }
}

String _requiredString(Map<String, dynamic> json, String key) {
  final value = json[key];
  if (value is! String || value.trim().isEmpty) {
    throw FormatException('Data $key tidak sesuai format.');
  }

  return value;
}

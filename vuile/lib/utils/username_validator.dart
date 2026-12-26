class UsernameValidator {
  static const minLength = 2;
  static const maxLength = 50;

  static const _reserved = {
    'admin', 'mod', 'support', 'vuile', 'system', 'root', 'help', 'api', 'null', 'undefined',
  };


  static String? validate(String raw) {
    final username = raw.trim();

    if (username.isEmpty) {
      return 'Username không được để trống.';
    }

    if (RegExp(r'\s').hasMatch(username)) {
      return 'Username không được chứa khoảng trắng.';
    }

    if (username.length < minLength || username.length > maxLength) {
      return 'Username phải từ $minLength–$maxLength ký tự.';
    }

    if (!RegExp(r'^[\p{L}\p{N}._-]+$', unicode: true).hasMatch(username)) {
      return 'Username chỉ được dùng chữ, số, dấu chấm, gạch dưới hoặc gạch ngang.';
    }

    if (_reserved.contains(username.toLowerCase())) {
      return 'Username này đã được hệ thống giữ lại.';
    }

    return null;
  }
}

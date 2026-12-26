class FormValidators {
  static const minPasswordLength = 8;

  static final RegExp _emailRegex = RegExp(
    r'^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$',
  );


  static String? validateEmail(String raw) {
    final email = raw.trim();

    if (email.isEmpty) {
      return 'Vui lòng nhập email.';
    }

    if (!_emailRegex.hasMatch(email)) {
      return 'Email không hợp lệ.';
    }

    return null;
  }


  static String? validatePassword(String password, {int minLength = minPasswordLength}) {
    if (password.isEmpty) {
      return 'Vui lòng nhập mật khẩu.';
    }

    if (password.length < minLength) {
      return 'Mật khẩu phải có ít nhất $minLength ký tự.';
    }

    return null;
  }


  static String? validatePasswordConfirmation(String password, String confirmation) {
    if (confirmation.isEmpty) {
      return 'Vui lòng xác nhận mật khẩu.';
    }

    if (password != confirmation) {
      return 'Mật khẩu xác nhận không khớp.';
    }

    return null;
  }
}

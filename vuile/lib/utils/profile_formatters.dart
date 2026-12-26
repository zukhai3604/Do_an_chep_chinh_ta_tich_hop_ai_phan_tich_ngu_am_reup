class ProfileFormatters {
  /// Chuyển birth_date từ API (Y-m-d / ISO) sang dd/MM/yyyy cho UI.
  static String? formatBirthDateForDisplay(String? raw) {
    if (raw == null || raw.trim().isEmpty) return null;

    final value = raw.trim();
    if (RegExp(r'^\d{2}/\d{2}/\d{4}$').hasMatch(value)) {
      return value;
    }

    final isoMatch = RegExp(r'^(\d{4})-(\d{2})-(\d{2})').firstMatch(value);
    if (isoMatch != null) {
      final year = isoMatch.group(1)!;
      final month = isoMatch.group(2)!;
      final day = isoMatch.group(3)!;
      return '$day/$month/$year';
    }

    try {
      final parsed = DateTime.parse(value);
      final day = parsed.day.toString().padLeft(2, '0');
      final month = parsed.month.toString().padLeft(2, '0');
      return '$day/$month/${parsed.year}';
    } catch (_) {
      return value;
    }
  }

  static String normalizeGenderForDisplay(String? raw) {
    if (raw == null || raw.trim().isEmpty) return '';
    switch (raw.trim().toLowerCase()) {
      case 'male':
      case 'nam':
        return 'nam';
      case 'female':
      case 'nữ':
      case 'nu':
        return 'nữ';
      default:
        return raw.trim().toLowerCase();
    }
  }

  static String genderLabel(String? raw) {
    switch (normalizeGenderForDisplay(raw)) {
      case 'nam':
        return 'Nam';
      case 'nữ':
        return 'Nữ';
      default:
        return '';
    }
  }

  /// Thêm query bust cache để NetworkImage không giữ ảnh cũ (Cloudinary cùng URL).
  static String withAvatarCacheBuster(String url, int version) {
    if (version <= 0) return url;
    final uri = Uri.parse(url);
    final params = Map<String, String>.from(uri.queryParameters);
    params['v'] = version.toString();
    return uri.replace(queryParameters: params).toString();
  }
}

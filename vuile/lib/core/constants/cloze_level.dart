class ClozeLevel {
  static const String easy = 'easy';
  static const String hard = 'hard';

  static String normalize(String? level) {
    final value = (level ?? easy).toLowerCase().trim();
    if (value == 'hint') return easy;
    if (value == hard) return hard;
    return easy;
  }

  static bool isEasy(String? level) => normalize(level) == easy;

  static String label(String? level) => isEasy(level) ? 'Dễ' : 'Khó';

  static Map<String, List<int>> normalizeBlankMap(Map<String, dynamic>? map) {
    if (map == null) {
      return {easy: [], hard: []};
    }

    return {
      easy: _parseIntList(map[easy] ?? map['hint']),
      hard: _parseIntList(map[hard]),
    };
  }

  static List<int> blankIndexesForLevel(Map<String, dynamic>? map, String level) {
    final normalized = normalizeBlankMap(map);
    return List<int>.from(normalized[normalize(level)] ?? const <int>[]);
  }

  static List<int> _parseIntList(dynamic raw) {
    if (raw is! List) return [];
    return raw
        .map((value) {
          if (value is int) return value;
          return int.tryParse(value.toString()) ?? -1;
        })
        .where((value) => value >= 0)
        .toList();
  }
}

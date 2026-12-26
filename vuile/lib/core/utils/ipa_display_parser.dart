
class IpaDisplayLabels {
  IpaDisplayLabels._();

  static const anhAnh = 'Anh-Anh';
  static const anhMy = 'Anh-Mỹ';
  static const anhMyAlt = 'Anh-Mỹ (khác)';
  static const anhAnhAlt = 'Anh-Anh (khác)';

  static String normalizeUserFacingLabels(String text) {
    var normalized = text.trim();
    if (normalized.isEmpty) {
      return '';
    }

    final replacements = <RegExp, String>{
      RegExp(r'British English\s*:', caseSensitive: false): '${IpaDisplayLabels.anhAnh}:',
      RegExp(r'American English\s*:', caseSensitive: false): '${IpaDisplayLabels.anhMy}:',
      RegExp(r'UK English\s*:', caseSensitive: false): '${IpaDisplayLabels.anhAnh}:',
      RegExp(r'US English\s*:', caseSensitive: false): '${IpaDisplayLabels.anhMy}:',
      RegExp(r'^GB\s*:', caseSensitive: false, multiLine: true): '${IpaDisplayLabels.anhAnh}:',
      RegExp(r'^US\s*:', caseSensitive: false, multiLine: true): '${IpaDisplayLabels.anhMy}:',
      RegExp(r'\(GB\)', caseSensitive: false): '(${IpaDisplayLabels.anhAnh})',
      RegExp(r'\(US\)', caseSensitive: false): '(${IpaDisplayLabels.anhMy})',
      RegExp(r'Phiên âm mong đợi \(GB\)', caseSensitive: false): 'Phiên âm mong đợi (${IpaDisplayLabels.anhAnh})',
      RegExp(r'Phiên âm mong đợi \(US\)', caseSensitive: false): 'Phiên âm mong đợi (${IpaDisplayLabels.anhMy})',
    };

    for (final entry in replacements.entries) {
      normalized = normalized.replaceAll(entry.key, entry.value);
    }

    return normalized.trim();
  }
}

class IpaLine {
  final String label;
  final String ipa;

  const IpaLine({required this.label, required this.ipa});
}

class IpaDisplayData {
  final List<IpaLine> lines;
  final String listeningHint;

  const IpaDisplayData({
    this.lines = const [],
    this.listeningHint = '',
  });

  bool get hasIpa => lines.isNotEmpty;

  bool get hasListeningHint => listeningHint.trim().isNotEmpty;

  bool get isEmpty => !hasIpa && !hasListeningHint;
}

class IpaDisplayParser {
  static final RegExp _gbLine = RegExp(
    r'^(?:Anh-Anh|Anh-Anh \(khác\)|British English|UK English|GB)\s*:\s*(.+)$',
    caseSensitive: false,
  );
  static final RegExp _usLine = RegExp(
    r'^(?:Anh-Mỹ(?:\s*\(khác\))?|American English|US English|US)\s*:\s*(.+)$',
    caseSensitive: false,
  );

  static IpaDisplayData parse({
    String phoneticNote = '',
    String ipaGb = '',
    String ipaUs = '',
    String pronunciation = '',
  }) {
    final gb = ipaGb.trim();
    final us = ipaUs.trim();
    final rawNote = phoneticNote.trim().isNotEmpty ? phoneticNote.trim() : pronunciation.trim();
    final note = IpaDisplayLabels.normalizeUserFacingLabels(rawNote);

    final parsedFromNote = _parseNoteLines(note);
    final lines = <IpaLine>[];
    final preferGbOnly = true;

    if (gb.isNotEmpty) {
      lines.add(IpaLine(label: IpaDisplayLabels.anhAnh, ipa: gb));
    } else if (parsedFromNote.gb.isNotEmpty) {
      lines.add(IpaLine(label: IpaDisplayLabels.anhAnh, ipa: parsedFromNote.gb));
    }

    final hasGb = gb.isNotEmpty || parsedFromNote.gb.isNotEmpty;
    if (!preferGbOnly || !hasGb) {
      if (us.isNotEmpty) {
        lines.addAll(_usLinesFromField(us));
      } else if (parsedFromNote.us.isNotEmpty) {
        lines.addAll(parsedFromNote.us);
      }
    }

    var hint = IpaDisplayLabels.normalizeUserFacingLabels(parsedFromNote.hint);
    final hasStructuredIpaFields = gb.isNotEmpty || us.isNotEmpty;
    if (hint.isEmpty && note.isNotEmpty && lines.isNotEmpty && !hasStructuredIpaFields) {
      hint = IpaDisplayLabels.normalizeUserFacingLabels(_stripIpaLinesFromNote(note));
    }
    hint = _dedupeRepeatedSentences(hint);

    return IpaDisplayData(lines: lines, listeningHint: hint.trim());
  }

  static List<IpaLine> _usLinesFromField(String raw) {
    final variants = _splitIpaVariants(raw);
    if (variants.isEmpty) {
      return [];
    }
    return [
      for (var i = 0; i < variants.length; i++)
        IpaLine(
          label: i == 0 ? IpaDisplayLabels.anhMy : IpaDisplayLabels.anhMyAlt,
          ipa: variants[i],
        ),
    ];
  }

  static List<String> _splitIpaVariants(String ipa) {
    final trimmed = ipa.trim();
    if (trimmed.isEmpty) {
      return [];
    }
    if (!trimmed.contains(',')) {
      return [trimmed];
    }
    return trimmed
        .split(',')
        .map((part) => part.trim())
        .where((part) => part.isNotEmpty)
        .toList();
  }

  static _ParsedNote _parseNoteLines(String note) {
    if (note.isEmpty) {
      return const _ParsedNote();
    }

    final gbParts = <String>[];
    final usLines = <IpaLine>[];
    final hintLines = <String>[];

    for (final rawLine in note.split(RegExp(r'\r?\n'))) {
      final line = rawLine.trim();
      if (line.isEmpty) {
        continue;
      }

      final gbMatch = _gbLine.firstMatch(line);
      if (gbMatch != null) {
        gbParts.add(gbMatch.group(1)!.trim());
        continue;
      }

      final usMatch = _usLine.firstMatch(line);
      if (usMatch != null) {
        final label = line.toLowerCase().contains('(khác)') ? IpaDisplayLabels.anhMyAlt : IpaDisplayLabels.anhMy;
        usLines.add(IpaLine(label: label, ipa: usMatch.group(1)!.trim()));
        continue;
      }

      hintLines.add(line);
    }

    return _ParsedNote(
      gb: gbParts.isNotEmpty ? gbParts.first : '',
      us: usLines,
      hint: hintLines.join(' ').trim(),
    );
  }

  static String _stripIpaLinesFromNote(String note) {
    final kept = <String>[];
    for (final rawLine in note.split(RegExp(r'\r?\n'))) {
      final line = rawLine.trim();
      if (line.isEmpty) {
        continue;
      }
      if (_gbLine.hasMatch(line) || _usLine.hasMatch(line)) {
        continue;
      }
      kept.add(line);
    }
    return kept.join('\n').trim();
  }

  static String _dedupeRepeatedSentences(String text) {
    final trimmed = text.trim();
    if (trimmed.isEmpty) {
      return '';
    }
    final parts = trimmed.split(RegExp(r'(?<=[.!?])\s+'));
    final seen = <String>{};
    final kept = <String>[];
    for (final part in parts) {
      final sentence = part.trim();
      if (sentence.isEmpty) {
        continue;
      }
      final key = sentence.toLowerCase();
      if (seen.add(key)) {
        kept.add(sentence);
      }
    }
    if (kept.length == parts.length) {
      final half = trimmed.length ~/ 2;
      if (half > 8 && trimmed.substring(0, half).trim() == trimmed.substring(half).trim()) {
        return trimmed.substring(0, half).trim();
      }
    }
    return kept.join(' ').trim();
  }
}

class _ParsedNote {
  final String gb;
  final List<IpaLine> us;
  final String hint;

  const _ParsedNote({
    this.gb = '',
    this.us = const [],
    this.hint = '',
  });
}

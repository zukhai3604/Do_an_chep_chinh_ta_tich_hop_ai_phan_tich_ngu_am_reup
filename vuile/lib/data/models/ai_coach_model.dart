import '../../core/utils/ipa_display_parser.dart';

class DiagnosisSummary {
  final int listeningScore;
  final int typingScore;
  final String listeningLevel;
  final List<String> diagnosis;
  final List<String> strengthsFound;
  final List<String> gapsNotSeen;

  const DiagnosisSummary({
    this.listeningScore = 0,
    this.typingScore = 0,
    this.listeningLevel = '',
    this.diagnosis = const [],
    this.strengthsFound = const [],
    this.gapsNotSeen = const [],
  });

  bool get hasScores => listeningScore > 0 || typingScore > 0;

  factory DiagnosisSummary.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const DiagnosisSummary();
    return DiagnosisSummary(
      listeningScore: int.tryParse('${json['listening_score']}') ?? 0,
      typingScore: int.tryParse('${json['typing_score']}') ?? 0,
      listeningLevel: AiCoachModel._asString(json['listening_level']),
      diagnosis: AiCoachModel._stringList(json['diagnosis']),
      strengthsFound: AiCoachModel._stringList(json['strengths_found']),
      gapsNotSeen: AiCoachModel._stringList(json['gaps_not_seen']),
    );
  }
}

class AiCoachModel {
  final String overallAssessment;
  final DiagnosisSummary diagnosisSummary;
  final List<MisheardWord> listeningErrors;
  final List<MisheardWord> typingErrors;
  final List<ListeningPattern> listeningPatterns;
  final List<MisheardWord> blankWordAnalysis;
  final List<MisheardWord> misheardAnalysis;
  final List<GrammarHighlight> grammarHighlights;
  final List<SentencePatternHighlight> sentencePatterns;
  final List<VocabularyHighlight> vocabularyHighlights;
  final List<String> connectedSpeechNotes;
  final List<PronunciationAnalysis> pronunciationAnalysis;
  final List<AcademicWord> academicWords;
  final List<String> strengths;
  final List<String> practicePlan;
  final String recurringMistakesAssessment;
  final String learningVictoriesAssessment;
  final String learningRecommendation;

  AiCoachModel({
    required this.overallAssessment,
    this.diagnosisSummary = const DiagnosisSummary(),
    this.listeningErrors = const [],
    this.typingErrors = const [],
    required this.listeningPatterns,
    required this.blankWordAnalysis,
    required this.misheardAnalysis,
    required this.grammarHighlights,
    required this.sentencePatterns,
    required this.vocabularyHighlights,
    required this.connectedSpeechNotes,
    this.pronunciationAnalysis = const [],
    this.academicWords = const [],
    required this.strengths,
    required this.practicePlan,
    this.recurringMistakesAssessment = '',
    this.learningVictoriesAssessment = '',
    this.learningRecommendation = '',
  });

  factory AiCoachModel.fromJson(Map<String, dynamic> json) {
    final rawPatterns = json['listening_patterns'] ?? json['error_patterns'] ?? [];
    final rawBlanks = json['blank_word_analysis'] ?? [];
    final rawErrors = json['misheard_analysis'] ?? json['key_errors'] ?? [];

    final blanks = _parseMisheardList(rawBlanks);
    final legacyErrors = _parseMisheardList(rawErrors);
    final listeningErrors = _parseMisheardList(json['listening_errors']);
    final typingErrors = _parseMisheardList(json['typing_errors']);
    final blankAnalysis = blanks.isNotEmpty
        ? blanks
        : legacyErrors.where((e) => e.actual == '(trống)' || e.actual.isEmpty).toList();

    return AiCoachModel(
      overallAssessment: _asString(json['overall_assessment']),
      diagnosisSummary: DiagnosisSummary.fromJson(
        json['diagnosis_summary'] is Map ? Map<String, dynamic>.from(json['diagnosis_summary'] as Map) : null,
      ),
      listeningErrors: listeningErrors,
      typingErrors: typingErrors,
      listeningPatterns: _parsePatternList(rawPatterns),
      blankWordAnalysis: blankAnalysis,
      misheardAnalysis: legacyErrors,
      grammarHighlights: _parseGrammarHighlights(json['grammar_highlights']),
      sentencePatterns: _parseSentencePatterns(json['sentence_patterns']),
      vocabularyHighlights: _parseVocabularyHighlights(json['vocabulary_highlights']),
      connectedSpeechNotes: _stringList(json['connected_speech_notes']),
      pronunciationAnalysis: _parsePronunciationAnalysis(json['pronunciation_analysis']),
      academicWords: _parseAcademicWords(json['academic_words']),
      strengths: _stringList(json['strengths']),
      practicePlan: _stringList(json['practice_plan']),
      recurringMistakesAssessment: _asString(json['recurring_mistakes_assessment']),
      learningVictoriesAssessment: _asString(json['learning_victories_assessment']),
      learningRecommendation: _asString(json['learning_recommendation']),
    );
  }

  static String _asString(dynamic value) {
    if (value == null) return '';
    return value.toString();
  }

  static List<String> _stringList(dynamic value) {
    if (value is! List) return [];
    return value.map((e) => e?.toString() ?? '').where((e) => e.isNotEmpty).toList();
  }

  static List<ListeningPattern> _parsePatternList(dynamic value) {
    if (value is! List) return [];
    return value
        .whereType<Map>()
        .map((e) => ListeningPattern.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }

  static List<MisheardWord> _parseMisheardList(dynamic value) {
    if (value is! List) return [];
    return value
        .whereType<Map>()
        .map((e) => MisheardWord.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }

  static List<GrammarHighlight> _parseGrammarHighlights(dynamic value) {
    if (value is! List) return [];
    return value
        .whereType<Map>()
        .map((e) => GrammarHighlight.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }

  static List<SentencePatternHighlight> _parseSentencePatterns(dynamic value) {
    if (value is! List) return [];
    return value
        .whereType<Map>()
        .map((e) => SentencePatternHighlight.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }

  static List<VocabularyHighlight> _parseVocabularyHighlights(dynamic value) {
    if (value is! List) return [];
    return value
        .whereType<Map>()
        .map((e) => VocabularyHighlight.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }

  static List<PronunciationAnalysis> _parsePronunciationAnalysis(dynamic value) {
    if (value is! List) return [];
    return value
        .whereType<Map>()
        .map((e) => PronunciationAnalysis.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }

  static List<AcademicWord> _parseAcademicWords(dynamic value) {
    if (value is! List) return [];
    return value
        .whereType<Map>()
        .map((e) => AcademicWord.fromJson(Map<String, dynamic>.from(e)))
        .toList();
  }
}

class ListeningPattern {
  final String id;
  final String title;
  final int count;
  final int totalErrors;
  final List<String> examples;
  final List<String> representativeExamples;
  final List<String> allExamples;
  final String whyItHappens;
  final String pronunciationNote;
  final String listeningStrategy;
  final String grammarNote;
  final int impactLevel;
  final String impactLabel;

  ListeningPattern({
    required this.id,
    required this.title,
    required this.count,
    required this.totalErrors,
    required this.examples,
    required this.representativeExamples,
    required this.allExamples,
    required this.whyItHappens,
    required this.pronunciationNote,
    required this.listeningStrategy,
    required this.grammarNote,
    required this.impactLevel,
    required this.impactLabel,
  });

  factory ListeningPattern.fromJson(Map<String, dynamic> json) {
    final legacyExplanation = AiCoachModel._asString(json['explanation']);
    final allExamples = AiCoachModel._stringList(json['all_examples']);
    final representative = AiCoachModel._stringList(json['representative_examples']);
    final fallbackExamples = AiCoachModel._stringList(json['examples']);
    final resolvedRepresentative =
        representative.isNotEmpty ? representative : (fallbackExamples.length > 3 ? fallbackExamples.sublist(0, 3) : fallbackExamples);
    final resolvedAll = allExamples.isNotEmpty ? allExamples : fallbackExamples;
    final totalErrors = int.tryParse('${json['total_errors']}') ?? int.tryParse('${json['count']}') ?? resolvedAll.length;

    return ListeningPattern(
      id: AiCoachModel._asString(json['id']),
      title: AiCoachModel._asString(json['title'] ?? json['pattern']),
      count: int.tryParse('${json['count']}') ?? totalErrors,
      totalErrors: totalErrors,
      examples: resolvedRepresentative,
      representativeExamples: resolvedRepresentative,
      allExamples: resolvedAll,
      whyItHappens: AiCoachModel._asString(json['why_it_happens']).isNotEmpty
          ? AiCoachModel._asString(json['why_it_happens'])
          : legacyExplanation,
      pronunciationNote: AiCoachModel._asString(json['pronunciation_note']),
      listeningStrategy: AiCoachModel._asString(json['listening_strategy']),
      grammarNote: AiCoachModel._asString(json['grammar_note']),
      impactLevel: int.tryParse('${json['impact_level']}') ?? 2,
      impactLabel: AiCoachModel._asString(json['impact_label']),
    );
  }
}

class GrammarHighlight {
  final String title;
  final String formula;
  final String exampleInAudio;
  final String focusPoint;
  final String grammarClause;
  final String meaningInContext;
  final bool linkedToError;
  final String errorLinkNote;

  GrammarHighlight({
    required this.title,
    required this.formula,
    required this.exampleInAudio,
    required this.focusPoint,
    required this.grammarClause,
    required this.meaningInContext,
    required this.linkedToError,
    required this.errorLinkNote,
  });

  factory GrammarHighlight.fromJson(Map<String, dynamic> json) {
    return GrammarHighlight(
      title: AiCoachModel._asString(json['title']),
      formula: AiCoachModel._asString(json['formula']),
      exampleInAudio: AiCoachModel._asString(json['example_in_audio']),
      focusPoint: AiCoachModel._asString(json['focus_point']),
      grammarClause: AiCoachModel._asString(json['grammar_clause']),
      meaningInContext: AiCoachModel._asString(json['meaning_in_context']),
      linkedToError: json['linked_to_error'] == true,
      errorLinkNote: AiCoachModel._asString(json['error_link_note']),
    );
  }
}

class SentencePatternHighlight {
  final String title;
  final String exampleInAudio;
  final String pattern;
  final String usage;

  SentencePatternHighlight({
    required this.title,
    required this.exampleInAudio,
    required this.pattern,
    required this.usage,
  });

  factory SentencePatternHighlight.fromJson(Map<String, dynamic> json) {
    return SentencePatternHighlight(
      title: AiCoachModel._asString(json['title']),
      exampleInAudio: AiCoachModel._asString(json['example_in_audio']),
      pattern: AiCoachModel._asString(json['pattern']),
      usage: AiCoachModel._asString(json['usage']),
    );
  }
}

class VocabularyHighlight {
  final String word;
  final String meaning;
  final String exampleInAudio;
  final String collocation;
  final String userTyped;
  final String whyHardToHear;
  final String wordTypeLabel;
  final String pronunciation;
  final IpaDisplayData ipaDisplay;

  VocabularyHighlight({
    required this.word,
    required this.meaning,
    required this.exampleInAudio,
    required this.collocation,
    this.userTyped = '',
    this.whyHardToHear = '',
    this.wordTypeLabel = '',
    this.pronunciation = '',
    IpaDisplayData? ipaDisplay,
  }) : ipaDisplay = ipaDisplay ?? const IpaDisplayData();

  factory VocabularyHighlight.fromJson(Map<String, dynamic> json) {
    final pronunciation = AiCoachModel._asString(json['pronunciation']);
    return VocabularyHighlight(
      word: AiCoachModel._asString(json['word']),
      meaning: AiCoachModel._asString(json['meaning']),
      exampleInAudio: AiCoachModel._asString(json['example_in_audio']),
      collocation: AiCoachModel._asString(json['collocation']),
      userTyped: AiCoachModel._asString(json['user_typed']),
      whyHardToHear: AiCoachModel._asString(json['why_hard_to_hear']),
      wordTypeLabel: AiCoachModel._asString(json['word_type_label']),
      pronunciation: pronunciation,
      ipaDisplay: IpaDisplayParser.parse(
        pronunciation: pronunciation,
        ipaGb: AiCoachModel._asString(json['ipa_gb']),
        ipaUs: AiCoachModel._asString(json['ipa_us']),
      ),
    );
  }
}

class MisheardWord {
  final String expected;
  final String actual;
  final String reason;
  final String category;
  final String categoryLabel;
  final String phoneticNote;
  final String grammarNote;
  final String contextPhrase;
  final IpaDisplayData ipaDisplay;

  final String summary;
  final String listeningVsTyping;

  MisheardWord({
    required this.expected,
    required this.actual,
    required this.reason,
    required this.category,
    required this.categoryLabel,
    required this.phoneticNote,
    this.grammarNote = '',
    this.contextPhrase = '',
    this.summary = '',
    this.listeningVsTyping = '',
    IpaDisplayData? ipaDisplay,
  }) : ipaDisplay = ipaDisplay ?? const IpaDisplayData();

  String get displayNote => summary.isNotEmpty ? summary : reason;

  bool get isBlank => actual.isEmpty || actual == '(trống)';

  String get categoryDisplay {
    if (_isInternalCategoryCode(categoryLabel)) {
      return _fallbackCategoryLabel(category);
    }
    if (categoryLabel.isNotEmpty) {
      return categoryLabel;
    }
    return _fallbackCategoryLabel(category);
  }

  static bool _isInternalCategoryCode(String value) {
    final trimmed = value.trim();
    if (trimmed.isEmpty) return false;
    return RegExp(r'^[a-z][a-z0-9_]+$').hasMatch(trimmed);
  }

  factory MisheardWord.fromJson(Map<String, dynamic> json) {
    final category = AiCoachModel._asString(json['category']);
    final phoneticNote = AiCoachModel._asString(json['phonetic_note'] ?? json['listening_tip']);
    return MisheardWord(
      expected: AiCoachModel._asString(json['expected']),
      actual: AiCoachModel._asString(json['actual']),
      reason: AiCoachModel._asString(json['reason']),
      category: category,
      categoryLabel: AiCoachModel._asString(json['category_label']),
      phoneticNote: phoneticNote,
      grammarNote: AiCoachModel._asString(json['grammar_note']),
      contextPhrase: AiCoachModel._asString(json['context_phrase']),
      summary: AiCoachModel._asString(json['summary']),
      listeningVsTyping: AiCoachModel._asString(json['listening_vs_typing']),
      ipaDisplay: IpaDisplayParser.parse(
        phoneticNote: phoneticNote,
        ipaGb: AiCoachModel._asString(json['ipa_gb']),
        ipaUs: AiCoachModel._asString(json['ipa_us']),
      ),
    );
  }

  static String _fallbackCategoryLabel(String category) {
    switch (category) {
      case 'spelling':
      case 'spelling_errors':
        return 'Gõ sai chính tả';
      case 'grammar':
      case 'missing_plural':
      case 'missing_past_tense':
      case 'missing_final_consonants':
        return 'Bỏ sót âm cuối / đuôi ngữ pháp';
      case 'apostrophe_grammar':
        return 'Nhầm dạng có/không apostrophe';
      case 'vocabulary':
      case 'homophones':
        return 'Đồng âm khác nghĩa';
      case 'similar_sounding_words':
      case 'vowel_confusion':
        return 'Nghe nhầm từ';
      case 'word_form_errors':
        return 'Sai dạng từ (word form)';
      case 'numbers_names':
        return 'Sai số / tên riêng';
      case 'capitalization':
        return 'Thiếu viết hoa danh từ riêng';
      case 'extra_words':
        return 'Thêm chữ thừa';
      case 'other_errors':
        return 'Lỗi khác';
      case 'weak_form':
      case 'weak_forms':
        return 'Các từ được phát âm rất nhẹ';
      case 'short_function_words':
      case 'function_word':
        return 'Từ ngữ pháp ngắn thường bị bỏ sót';
      case 'contractions':
        return 'Dạng viết tắt khi nói';
      case 'connected_speech':
        return 'Các từ bị nối âm khi nói nhanh';
      case 'academic_vocabulary':
        return 'Từ vựng học thuật hoặc chuyên ngành';
      case 'multi_syllable_vocabulary':
        return 'Từ dài nhiều âm tiết';
      case 'unfamiliar_vocabulary':
        return 'Từ ít gặp hoặc chưa quen thuộc';
      case 'missing':
        return 'Bỏ trống';
      case 'truncated_typing':
      case 'final_letter_typo':
        return 'Gõ thiếu đuôi từ';
      case 'contraction_spelling':
      case 'reduced_pronunciation':
        return 'Âm bị nuốt khi nói nhanh';
      default:
        return category;
    }
  }
}

class PronunciationAnalysis {
  final String word;
  final String actual;
  final String analysis;
  final String listeningHint;
  final String listeningAcousticTip;
  final String spellingPhoneticTip;
  final List<String> phonemeDiffList;
  final String confidenceLabel;
  final String phoneticFocus;
  final String missingPhoneme;
  final String missingSegment;
  final String listeningVsTyping;
  final String contextPhrase;
  final String contextLeft;
  final String contextRight;
  final String sentenceSpan;
  final String sentenceIpaLine;
  final String sentenceLinkingNote;
  final double? whisperConfidence;
  final IpaDisplayData ipaDisplay;

  PronunciationAnalysis({
    required this.word,
    this.actual = '',
    this.analysis = '',
    this.listeningHint = '',
    this.listeningAcousticTip = '',
    this.spellingPhoneticTip = '',
    this.phonemeDiffList = const [],
    this.confidenceLabel = '',
    this.phoneticFocus = '',
    this.missingPhoneme = '',
    this.missingSegment = '',
    this.listeningVsTyping = '',
    this.contextPhrase = '',
    this.contextLeft = '',
    this.contextRight = '',
    this.sentenceSpan = '',
    this.sentenceIpaLine = '',
    this.sentenceLinkingNote = '',
    this.whisperConfidence,
    IpaDisplayData? ipaDisplay,
  }) : ipaDisplay = ipaDisplay ?? const IpaDisplayData();

  factory PronunciationAnalysis.fromJson(Map<String, dynamic> json) {
    final whisper = json['whisper_p'] ?? json['whisper_confidence'];
    return PronunciationAnalysis(
      word: AiCoachModel._asString(json['word']),
      actual: AiCoachModel._asString(json['actual']),
      analysis: AiCoachModel._asString(json['analysis']),
      listeningHint: AiCoachModel._asString(json['listening_hint'] ?? json['listening_acoustic_tip']),
      listeningAcousticTip: AiCoachModel._asString(json['listening_acoustic_tip'] ?? json['listening_hint']),
      spellingPhoneticTip: AiCoachModel._asString(json['spelling_phonetic_tip']),
      phonemeDiffList: (json['phoneme_diff_list'] as List<dynamic>? ?? const [])
          .map((e) => AiCoachModel._asString(e))
          .where((e) => e.isNotEmpty)
          .toList(),
      confidenceLabel: AiCoachModel._asString(json['confidence_label']),
      phoneticFocus: AiCoachModel._asString(json['phonetic_focus']),
      missingPhoneme: AiCoachModel._asString(json['missing_phoneme']),
      missingSegment: AiCoachModel._asString(json['missing_segment']),
      listeningVsTyping: AiCoachModel._asString(json['listening_vs_typing']),
      contextPhrase: AiCoachModel._asString(json['context_phrase']),
      contextLeft: AiCoachModel._asString(json['context_left']),
      contextRight: AiCoachModel._asString(json['context_right']),
      sentenceSpan: AiCoachModel._asString(json['sentence_span']),
      sentenceIpaLine: AiCoachModel._asString(json['sentence_ipa_line']),
      sentenceLinkingNote: AiCoachModel._asString(json['sentence_linking_note']),
      whisperConfidence: double.tryParse('$whisper'),
      ipaDisplay: IpaDisplayParser.parse(
        phoneticNote: AiCoachModel._asString(
          json['phonetic_note'] ?? json['listening_hint'] ?? json['listening_acoustic_tip'] ?? '',
        ),
        ipaGb: AiCoachModel._asString(json['ipa_gb']),
        ipaUs: AiCoachModel._asString(json['ipa_us']),
      ),
    );
  }

  String get listeningVsTypingLabel {
    switch (listeningVsTyping) {
      case 'listening':
        return 'Có thể là lỗi nghe';
      case 'typing':
        return 'Có thể là lỗi gõ';
      case 'mixed':
        return 'Vừa khó nghe vừa dễ gõ thiếu';
      default:
        return '';
    }
  }
}

class AcademicWord {
  final String word;
  final String meaning;
  final String whyHardToHear;
  final String exampleInAudio;
  final String academicLevel;
  final String confidenceLabel;
  final double? whisperConfidence;
  final int syllables;
  final IpaDisplayData ipaDisplay;

  AcademicWord({
    required this.word,
    this.meaning = '',
    this.whyHardToHear = '',
    this.exampleInAudio = '',
    this.academicLevel = '',
    this.confidenceLabel = '',
    this.whisperConfidence,
    this.syllables = 0,
    IpaDisplayData? ipaDisplay,
  }) : ipaDisplay = ipaDisplay ?? const IpaDisplayData();

  factory AcademicWord.fromJson(Map<String, dynamic> json) {
    return AcademicWord(
      word: AiCoachModel._asString(json['word']),
      meaning: AiCoachModel._asString(json['meaning']),
      whyHardToHear: AiCoachModel._asString(json['why_hard_to_hear']),
      exampleInAudio: AiCoachModel._asString(json['example_in_audio']),
      academicLevel: AiCoachModel._asString(json['academic_level']),
      confidenceLabel: AiCoachModel._asString(json['confidence_label']),
      whisperConfidence: double.tryParse('${json['whisper_confidence']}'),
      syllables: int.tryParse('${json['syllables']}') ?? 0,
      ipaDisplay: IpaDisplayParser.parse(
        ipaGb: AiCoachModel._asString(json['ipa_gb']),
        ipaUs: AiCoachModel._asString(json['ipa_us']),
      ),
    );
  }
}

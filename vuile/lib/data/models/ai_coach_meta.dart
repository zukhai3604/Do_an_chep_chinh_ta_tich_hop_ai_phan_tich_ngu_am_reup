class AiCoachMeta {
  final String source;
  final String model;
  final bool isEnhanced;
  final bool enhancementPending;
  final int coachVersion;
  final int logicVersion;

  const AiCoachMeta({
    required this.source,
    required this.model,
    required this.isEnhanced,
    required this.enhancementPending,
    this.coachVersion = 0,
    this.logicVersion = 0,
  });

  factory AiCoachMeta.fromJson(Map<String, dynamic> json) {
    return AiCoachMeta(
      source: json['source']?.toString() ?? 'unknown',
      model: json['model']?.toString() ?? '',
      isEnhanced: json['is_enhanced'] == true,
      enhancementPending: json['enhancement_pending'] == true,
      coachVersion: int.tryParse(json['coach_version']?.toString() ?? '') ?? 0,
      logicVersion: int.tryParse(json['logic_version']?.toString() ?? '') ?? 0,
    );
  }


  bool get isStaleCoachVersion =>
      coachVersion > 0 && logicVersion > 0 && coachVersion < logicVersion;

  bool get shouldPoll => enhancementPending && !isEnhanced;

  bool get isPending => source == 'pending' || shouldPoll;

  String get statusLabel {
    if (isEnhanced) return 'Phân tích AI';
    if (isPending) return 'Đang phân tích...';
    if (source == 'fallback' || source == 'emergency') return 'Phân tích cơ bản (AI tạm không khả dụng)';
    if (source == 'perfect') return 'Phân tích hoàn hảo';
    return 'Phân tích sẵn có';
  }
}

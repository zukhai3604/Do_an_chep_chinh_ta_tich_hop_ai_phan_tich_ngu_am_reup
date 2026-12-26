import 'ai_coach_meta.dart';
import 'ai_coach_model.dart';

class AiCoachResult {
  final AiCoachModel? feedback;
  final AiCoachMeta meta;

  const AiCoachResult({
    required this.feedback,
    required this.meta,
  });


  bool get isReady => feedback != null && !meta.shouldPoll;
}

import '../data/models/ai_coach_result.dart';
import '../data/repositories/ai_coach_repository.dart';

class AiCoachService {
  final AiCoachRepository _repository;

  static const Duration _pollInterval = Duration(seconds: 5);
  static const int _maxPollAttempts = 36;

  AiCoachService({AiCoachRepository? repository}) : _repository = repository ?? AiCoachRepository();

  Future<AiCoachResult> getListeningCoachAnalysis(
    String attemptId, {
    bool refresh = false,
    void Function(AiCoachResult partial)? onUpdate,
  }) async {
    var current = await _repository.getFeedback(attemptId, refresh: refresh);

    if (current.isReady && current.meta.isStaleCoachVersion && !refresh) {
      current = await _repository.getFeedback(attemptId, refresh: true);
    }

    if (current.isReady) {
      return current;
    }

    if (!current.meta.shouldPoll) {
      onUpdate?.call(current);
      return current;
    }

    onUpdate?.call(current);

    for (var i = 0; i < _maxPollAttempts; i++) {
      await Future.delayed(_pollInterval);
      current = await _repository.getFeedback(attemptId, refresh: false);

      if (current.isReady) {
        return current;
      }

      if (!current.meta.shouldPoll) {
        onUpdate?.call(current);
        return current;
      }
    }

    return current;
  }
}

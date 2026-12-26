import 'dart:convert';

import '../../services/api_service.dart';
import '../models/ai_coach_meta.dart';
import '../models/ai_coach_model.dart';
import '../models/ai_coach_result.dart';

class AiCoachRepository {
  final ApiService _apiService;

  AiCoachRepository({ApiService? apiService}) : _apiService = apiService ?? ApiService();

  Future<AiCoachResult> getFeedback(String attemptId, {bool refresh = false}) async {
    final query = refresh ? '?refresh=1' : '';
    final response = await _apiService.get(
      '/auth/learning/exercises/attempts/$attemptId/ai-coach$query',
      timeout: const Duration(seconds: 300),
    );

    final dynamic root = response['data'] ?? response;
    if (root is! Map) {
      throw Exception('Phản hồi AI Coach không hợp lệ');
    }

    final map = Map<String, dynamic>.from(root);
    final metaMap = map['meta'] is Map
        ? Map<String, dynamic>.from(map['meta'] as Map)
        : <String, dynamic>{};
    final meta = AiCoachMeta.fromJson(metaMap);

    final rawFeedback = map['feedback'];
    if (rawFeedback == null) {
      return AiCoachResult(feedback: null, meta: meta);
    }

    try {
      final Map<String, dynamic> feedbackMap = _coerceFeedbackMap(rawFeedback);
      return AiCoachResult(
        feedback: AiCoachModel.fromJson(feedbackMap),
        meta: meta,
      );
    } catch (_) {
      throw Exception('Phản hồi AI Coach không hợp lệ');
    }
  }

  Map<String, dynamic> _coerceFeedbackMap(dynamic rawFeedback) {
    if (rawFeedback is Map) {
      return Map<String, dynamic>.from(rawFeedback);
    }

    if (rawFeedback is String && rawFeedback.trim().isNotEmpty) {
      final decoded = jsonDecode(rawFeedback);
      if (decoded is Map) {
        return Map<String, dynamic>.from(decoded);
      }
    }

    throw Exception('Phản hồi AI Coach không hợp lệ');
  }
}

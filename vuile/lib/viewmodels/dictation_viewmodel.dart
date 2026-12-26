import 'dart:async';
import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../core/constants/cloze_level.dart';
import '../data/models/audio_model.dart';
import '../services/api_service.dart';
import '../utils/test_answer_filler.dart';
import '../utils/test_error_mode.dart';

class DictationViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();


  Map<int, String> _userBlanks = {};
  Map<int, String> get userBlanks => _userBlanks;

  final Map<int, TextEditingController> _controllers = {};
  Map<int, TextEditingController> get controllers => _controllers;

  final Map<int, FocusNode> _focusNodes = {};
  Map<int, FocusNode> get focusNodes => _focusNodes;

  bool _isEasyMode = true;
  bool get isEasyMode => _isEasyMode;

  double _accuracy = 0.0;
  double get accuracy => _accuracy;

  int _score = 0;
  int get score => _score;
  int? _pointsAwarded;
  int? get pointsAwarded => _pointsAwarded;
  int get totalBlanks => _reviewTotalBlanks ?? _controllers.length;

  bool _isLoading = false;
  bool get isLoading => _isLoading;

  String? _errorMessage;
  String? get errorMessage => _errorMessage;

  String? _progressError;
  String? get progressError => _progressError;

  List<int> _wrongIndexes = [];
  List<int> get wrongIndexes => _wrongIndexes;

  String? _attemptId;
  String? get attemptId => _attemptId;

  int? _reviewTotalBlanks;

  Timer? _debounceTimer;
  Timer? _localDraftTimer;
  static const Duration _localDraftDebounce = Duration(milliseconds: 500);

  String _draftStorageKey(String exerciseId) => 'dictation_draft_$exerciseId';

  void setMode(bool isEasy) {
    _isEasyMode = isEasy;
    notifyListeners();
  }


  void initExercise(AudioModel audio, bool isEasy) {
    _isEasyMode = isEasy;
    _userBlanks.clear();
    _wrongIndexes.clear();
    _attemptId = null;
    _reviewTotalBlanks = null;
    _accuracy = 0.0;
    _score = 0;
    _pointsAwarded = null;
    _errorMessage = null;


    _debounceTimer?.cancel();
    _localDraftTimer?.cancel();
    _controllers.forEach((k, v) => v.dispose());
    _focusNodes.forEach((k, v) => v.dispose());
    _controllers.clear();
    _focusNodes.clear();

    final activeLevelKey = isEasy ? ClozeLevel.easy : ClozeLevel.hard;
    final List<int> rawBlankIndexes = audio.blankIndexesForLevel(activeLevelKey);
    

    final List<int> activeBlankIndexes = rawBlankIndexes
        .where((index) => index >= 0 && index < audio.tokens.length)
        .toList();

    for (var index in activeBlankIndexes) {
      final controller = TextEditingController();
      _controllers[index] = controller;
      _focusNodes[index] = FocusNode();


      controller.addListener(() {
        _userBlanks[index] = controller.text;
      });
    }

    debugPrint('[DictationVM] Initialized level $activeLevelKey. '
               'Raw: ${rawBlankIndexes.length} blanks, '
               'Validated: ${activeBlankIndexes.length} blanks, '
               'Tokens: ${audio.tokens.length}');
    notifyListeners();

    unawaited(_restoreLocalDraft(audio.id));


    loadProgressFromServer(audio.id);
  }

  Future<void> _restoreLocalDraft(String exerciseId) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString(_draftStorageKey(exerciseId));
      if (raw == null || raw.isEmpty) return;

      final decoded = jsonDecode(raw);
      if (decoded is! Map) return;

      final level = ClozeLevel.normalize(decoded['level']?.toString());
      if (level == ClozeLevel.easy || level == ClozeLevel.hard) {
        _isEasyMode = level == ClozeLevel.easy;
      }

      final answers = decoded['answers'];
      if (answers is! Map) return;

      Map<String, dynamic>.from(answers).forEach((key, value) {
        final index = int.tryParse(key);
        if (index != null && _controllers.containsKey(index)) {
          final text = value?.toString() ?? '';
          _controllers[index]!.text = text;
          _userBlanks[index] = text;
        }
      });

      notifyListeners();
    } catch (e) {
      debugPrint('[DictationVM] Local draft restore skipped: $e');
    }
  }

  Future<void> _persistLocalDraft(String exerciseId) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final payload = jsonEncode({
        'level': _isEasyMode ? ClozeLevel.easy : ClozeLevel.hard,
        'answers': _userBlanks.map((k, v) => MapEntry(k.toString(), v)),
        'saved_at': DateTime.now().toIso8601String(),
      });
      await prefs.setString(_draftStorageKey(exerciseId), payload);
    } catch (e) {
      debugPrint('[DictationVM] Local draft save failed: $e');
    }
  }

  Future<void> _clearLocalDraft(String exerciseId) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_draftStorageKey(exerciseId));
  }


  Future<void> loadProgressFromServer(String exerciseId) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      debugPrint('[DictationVM] Loading progress from server...');
      final response = await _apiService.get('/auth/learning/exercises/$exerciseId/progress');
      if (response != null && response['data'] != null) {
        final dataMap = response['data'];
        if (dataMap is Map && dataMap['status'] == 'not_started') {
          debugPrint('[DictationVM] No active progress on server. Initializing draft...');
          await _apiService.put('/auth/learning/exercises/$exerciseId/progress', {
            'answers': {},
            'level': _isEasyMode ? ClozeLevel.easy : ClozeLevel.hard,
          });
          _isLoading = false;
          notifyListeners();
          return;
        }

        final savedLevel = response['data']['level'];
        if (savedLevel != null) {
          _isEasyMode = ClozeLevel.isEasy(savedLevel?.toString());
        }

        final draftData = response['data']['draft_answers'];
        if (draftData != null) {
          Map<String, dynamic> answersMap = {};
          if (draftData is Map) {
            answersMap = Map<String, dynamic>.from(draftData);
          } else if (draftData is List) {
            final List<int> sortedBlankIndexes = _controllers.keys.toList()..sort();
            for (int i = 0; i < draftData.length; i++) {
              if (draftData[i] != null && i < sortedBlankIndexes.length) {
                final int targetTokenIndex = sortedBlankIndexes[i];
                answersMap[targetTokenIndex.toString()] = draftData[i];
              }
            }
          }

          answersMap.forEach((key, value) {
            final int? index = int.tryParse(key);
            if (index != null && _controllers.containsKey(index)) {
              _controllers[index]!.text = value.toString();
              _userBlanks[index] = value.toString();
            }
          });
          debugPrint('[DictationVM] Draft successfully loaded and populated: ${answersMap.length} blanks.');
        }
      }
    } catch (e) {
      _progressError = e.toString().replaceAll('Exception: ', '');
      debugPrint('[DictationVM] Load Progress Warning: $_progressError');
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }


  void updateBlank(int index, String value, String exerciseId) {
    _userBlanks[index] = value;

    _localDraftTimer?.cancel();
    _localDraftTimer = Timer(_localDraftDebounce, () {
      _persistLocalDraft(exerciseId);
    });

    _debounceTimer?.cancel();
    _debounceTimer = Timer(const Duration(seconds: 3), () {
      saveProgressToServer(exerciseId);
    });
  }


  Future<Map<String, dynamic>?> checkProgressFromServer(String exerciseId) async {
    try {
      final response = await _apiService.get('/auth/learning/exercises/$exerciseId/progress');
      if (response != null && response['data'] != null) {
        final dataMap = Map<String, dynamic>.from(response['data']);
        if (dataMap['status'] == 'not_started') {
          return null;
        }
        return dataMap;
      }
    } catch (e) {
      debugPrint('[DictationVM] Check Progress Error: $e');
    }
    return null;
  }


  Future<void> retryExercise(String exerciseId) async {
    try {
      await _apiService.post('/auth/learning/exercises/$exerciseId/retry', {});
    } catch (e) {
      debugPrint('[DictationVM] Retry Error: $e');
    }
  }


  Future<void> saveProgressToServer(String exerciseId, {bool force = false}) async {
    _debounceTimer?.cancel();
    _localDraftTimer?.cancel();
    final Map<String, String> stringKeyedAnswers = {};
    _userBlanks.forEach((key, value) {
      if (value.trim().isNotEmpty) {
        stringKeyedAnswers[key.toString()] = value.trim();
      }
    });

    if (stringKeyedAnswers.isEmpty && !force) {
      debugPrint('[DictationVM] No answers entered. Skipping server save.');
      return;
    }

    try {
      debugPrint('[DictationVM] Progress saving...');
      await _apiService.put('/auth/learning/exercises/$exerciseId/progress', {
        'answers': stringKeyedAnswers,
        'level': _isEasyMode ? ClozeLevel.easy : ClozeLevel.hard,
      });
      debugPrint('[DictationVM] Progress successfully saved.');
      _progressError = null;
    } catch (e) {
      _progressError = e.toString().replaceAll('Exception: ', '');
      debugPrint('[DictationVM] Save Progress Warning: $_progressError');
    }
  }


  void applyTestAnswers(
    AudioModel audio,
    double correctRatio,
    String exerciseId, {
    TestErrorMode mode = TestErrorMode.mixed,
  }) {
    final generated = TestAnswerFiller.generate(
      audio: audio,
      isEasyMode: _isEasyMode,
      correctRatio: correctRatio,
      mode: mode,
    );

    for (final entry in generated.entries) {
      final controller = _controllers[entry.key];
      if (controller == null) continue;
      controller.text = entry.value;
      _userBlanks[entry.key] = entry.value;
    }

    notifyListeners();
    saveProgressToServer(exerciseId, force: true);
  }

  List<int> _parseIndexList(dynamic raw) {
    if (raw is! List) return const [];
    final result = <int>[];
    for (final e in raw) {
      final parsed = int.tryParse(e.toString());
      if (parsed != null) result.add(parsed);
    }
    return result;
  }

  void _hydrateUserBlanksFromAnswers(dynamic answers, AudioModel audio, bool isEasy) {
    _userBlanks.clear();
    if (answers == null) return;

    final sortedBlanks = audio.blankIndexesForLevel(isEasy ? ClozeLevel.easy : ClozeLevel.hard)..sort();
    if (sortedBlanks.isEmpty) return;

    final idToIndex = <String, int>{};
    for (int i = 0; i < audio.tokens.length; i++) {
      final id = audio.tokens[i].id;
      if (id.isNotEmpty) {
        idToIndex[id] = i;
      }
    }

    void putAnswer(int tokenIndex, dynamic value) {
      if (tokenIndex < 0 || tokenIndex >= audio.tokens.length) return;
      final text = value?.toString().trim() ?? '';
      if (text.isNotEmpty) {
        _userBlanks[tokenIndex] = text;
      }
    }


    if (answers is List) {
      for (int i = 0; i < answers.length && i < sortedBlanks.length; i++) {
        putAnswer(sortedBlanks[i], answers[i]);
      }
      return;
    }

    if (answers is String) {
      try {
        final decoded = jsonDecode(answers);
        _hydrateUserBlanksFromAnswers(decoded, audio, isEasy);
      } catch (_) {}
      return;
    }

    if (answers is! Map) return;

    final map = Map<String, dynamic>.from(answers);
    for (final entry in map.entries) {
      final key = entry.key.toString();
      final value = entry.value;

      if (idToIndex.containsKey(key)) {
        putAnswer(idToIndex[key]!, value);
        continue;
      }

      if (key.startsWith('w_')) {
        final suffix = int.tryParse(key.substring(2));
        if (suffix != null) {
          putAnswer(suffix, value);
          continue;
        }
      }

      final numericKey = int.tryParse(key);
      if (numericKey == null) continue;

      if (sortedBlanks.contains(numericKey)) {
        putAnswer(numericKey, value);
        continue;
      }

      if (numericKey >= 0 && numericKey < sortedBlanks.length) {
        putAnswer(sortedBlanks[numericKey], value);
      }
    }
  }


  Future<bool> submitToServer(String exerciseId) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    _debounceTimer?.cancel();
    _localDraftTimer?.cancel();

    final Map<String, String> stringKeyedAnswers = {};
    for (final entry in _controllers.entries) {
      stringKeyedAnswers[entry.key.toString()] = entry.value.text.trim();
    }
    _userBlanks.forEach((key, value) {
      final k = key.toString();
      final trimmed = value.trim();
      if (trimmed.isNotEmpty) {
        stringKeyedAnswers[k] = trimmed;
      }
    });

    if (stringKeyedAnswers.isEmpty) {
      _errorMessage =
          'Bài tập chưa có ô trống hoặc chưa tải được đề. Vào lại từ chi tiết bài nghe hoặc kiểm tra CMS đã thiết kế cloze chưa.';
      _isLoading = false;
      notifyListeners();
      return false;
    }

    try {
      final response = await _apiService.post('/auth/learning/exercises/$exerciseId/complete', {
        'answers': stringKeyedAnswers,
        'level': _isEasyMode ? ClozeLevel.easy : ClozeLevel.hard,
      });

      if (response != null && response['data'] != null) {
        final data = response['data'];
        _accuracy = (data['accuracy_score'] ?? 0.0).toDouble();
        _score = data['score'] ?? (data['correct_words'] ?? 0);
        
        _wrongIndexes = _parseIndexList(data['wrong_indexes']);
        _attemptId = data['id']?.toString() ?? data['attempt_id']?.toString();
        _pointsAwarded = _parsePoints(data);

        debugPrint('[DictationVM] Evaluated successfully. Score: $_score, Accuracy: $_accuracy%, VP: $_pointsAwarded, Attempt ID: $_attemptId');
        await _clearLocalDraft(exerciseId);
        _isLoading = false;
        notifyListeners();
        return true;
      }
      throw Exception('Mẫu dữ liệu trả về sai cấu trúc hoặc trống.');
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      debugPrint('[DictationVM] Evaluation Error: $_errorMessage');
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }


  Future<bool> loadAttemptForReview(String attemptId, AudioModel audio) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiService.get('/auth/learning/exercises/attempts/$attemptId');
      if (response == null || response['data'] == null) {
        throw Exception('Không tải được kết quả lượt làm bài.');
      }

      final data = Map<String, dynamic>.from(response['data'] as Map);

      _debounceTimer?.cancel();
    _localDraftTimer?.cancel();
      _controllers.forEach((k, v) => v.dispose());
      _focusNodes.forEach((k, v) => v.dispose());
      _controllers.clear();
      _focusNodes.clear();
      _userBlanks.clear();
      _wrongIndexes.clear();

      _attemptId = attemptId;
      _isEasyMode = ClozeLevel.isEasy(data['level']?.toString());
      _accuracy = (data['accuracy_score'] ?? 0.0).toDouble();
      _score = data['correct_words'] ?? 0;
      _pointsAwarded = _parsePoints(data);
      _reviewTotalBlanks = data['total_words'] is int
          ? data['total_words'] as int
          : int.tryParse(data['total_words']?.toString() ?? '');

      _wrongIndexes = _parseIndexList(data['wrong_indexes']);

      _hydrateUserBlanksFromAnswers(data['answers_json'], audio, _isEasyMode);

      debugPrint('[DictationVM] Loaded attempt review: ${_userBlanks.length} answers hydrated.');

      _isLoading = false;
      notifyListeners();
      return true;
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      debugPrint('[DictationVM] Load attempt review error: $_errorMessage');
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }


  void reset() {
    _debounceTimer?.cancel();
    _localDraftTimer?.cancel();
    _controllers.forEach((k, v) => v.dispose());
    _focusNodes.forEach((k, v) => v.dispose());
    _controllers.clear();
    _focusNodes.clear();
    _userBlanks.clear();
    _wrongIndexes.clear();
    _attemptId = null;
    _reviewTotalBlanks = null;
    _accuracy = 0.0;
    _score = 0;
    _pointsAwarded = null;
    _errorMessage = null;
    notifyListeners();
  }

  int? _parsePoints(Map<String, dynamic> data) {
    final raw = data['vuile_points'] ?? data['points_awarded'];
    if (raw == null) return null;
    final points = raw is num ? raw.toInt() : int.tryParse(raw.toString());
    if (points == null || points <= 0) return null;
    return points;
  }

  @override
  void dispose() {
    _debounceTimer?.cancel();
    _localDraftTimer?.cancel();
    _controllers.forEach((k, v) => v.dispose());
    _focusNodes.forEach((k, v) => v.dispose());
    super.dispose();
  }
}

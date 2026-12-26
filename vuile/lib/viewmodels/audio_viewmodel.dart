import 'dart:io';

import 'package:flutter/foundation.dart';
import '../services/secure_token_storage.dart';
import '../services/api_service.dart';
import 'library_viewmodel.dart';
import 'playback_viewmodel.dart';

class AudioViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();

  LibraryViewModel? _libraryVm;
  PlaybackViewModel? _playbackVm;

  bool _isLoading = false;
  bool get isLoading => _isLoading;

  bool _sessionDataLoaded = false;

  String? _errorMessage;
  String? get errorMessage => _errorMessage;

  void attachLibrary(LibraryViewModel library) {
    _libraryVm = library;
  }

  void attachPlayback(PlaybackViewModel playback) {
    _playbackVm = playback;
  }

  Future<void> loadSessionData({bool force = false}) async {
    if (!await _hasAuthToken()) {
      _sessionDataLoaded = false;
      return;
    }
    if (_sessionDataLoaded && !force) return;

    await _libraryVm?.loadSessionData(force: force);
    _playbackVm?.syncSelectedFromLibrary();
    await _playbackVm?.refreshListeningStreakStatus();
    _sessionDataLoaded = true;
  }

  Future<bool> submitReport({
    required String reportableType,
    required String reportableId,
    required String reason,
    String? description,
  }) async {
    try {
      await _apiService.post('/auth/social/reports', {
        'reportable_type': reportableType,
        'reportable_id': reportableId,
        'reason': reason,
        if (description != null && description.isNotEmpty) 'description': description,
      });
      return true;
    } catch (e) {
      debugPrint('[AudioVM] Error submitting report ($reportableType): $e');
      return false;
    }
  }

  Future<bool> reportAudio({
    required String audioId,
    required String reason,
    String? description,
  }) async {
    return submitReport(
      reportableType: 'audio',
      reportableId: audioId,
      reason: reason,
      description: description,
    );
  }

  Future<bool> reportPlaylist({
    required String playlistId,
    required String reason,
    String? description,
  }) async {
    return submitReport(
      reportableType: 'playlist',
      reportableId: playlistId,
      reason: reason,
      description: description,
    );
  }

  Future<List<Map<String, dynamic>>> fetchAudioAttempts(String audioId) async {
    try {
      final response = await _apiService.get('/auth/learning/exercises/$audioId/attempts');
      if (response is Map && response['data'] is List) {
        return (response['data'] as List)
            .map((item) => Map<String, dynamic>.from(item as Map))
            .toList();
      }
    } catch (e) {
      debugPrint('[AudioVM] Error fetching audio attempts: $e');
    }
    return [];
  }

  Future<List<Map<String, dynamic>>> fetchUserAttempts() async {
    try {
      final response = await _apiService.get('/auth/me/attempts');
      if (response is Map && response['data'] is List) {
        return (response['data'] as List)
            .map((item) => Map<String, dynamic>.from(item as Map))
            .toList();
      }
    } catch (e) {
      debugPrint('[AudioVM] Error fetching user attempts: $e');
    }
    return [];
  }

  List<Map<String, dynamic>> _categories = [];
  List<Map<String, dynamic>> get categories => _categories;

  List<Map<String, dynamic>> _sources = [];
  List<Map<String, dynamic>> get sources => _sources;

  List<Map<String, dynamic>> _tags = [];
  List<Map<String, dynamic>> get tags => _tags;

  List<Map<String, dynamic>> _exploreTopics = [];
  List<Map<String, dynamic>> get exploreTopics => _exploreTopics;

  List<Map<String, dynamic>> _difficulties = [];
  List<Map<String, dynamic>> get difficulties => _difficulties;

  Future<void> fetchFilterOptions() async {
    try {
      final response = await _apiService.get('/audios/filters');
      if (response is Map && response.containsKey('data')) {
        _applyFilterOptionsData(response['data']);
        notifyListeners();
      }
    } catch (e) {
      debugPrint('[AudioVM] Error fetching filter options: $e');
      await fetchUploadOptions();
    }
  }

  void _applyFilterOptionsData(dynamic data) {
    if (data is! Map) return;
    _categories = List<Map<String, dynamic>>.from(data['categories'] ?? []);
    _sources = List<Map<String, dynamic>>.from(data['sources'] ?? []);
    _tags = List<Map<String, dynamic>>.from(data['tags'] ?? []);
    _exploreTopics = List<Map<String, dynamic>>.from(data['explore_topics'] ?? []);
    _difficulties = List<Map<String, dynamic>>.from(data['difficulties'] ?? []);
  }

  Future<void> fetchUploadOptions() async {
    try {
      final response = await _apiService.get('/auth/audios/options');
      if (response is Map && response.containsKey('data')) {
        _applyFilterOptionsData(response['data']);
        notifyListeners();
      }
    } catch (e) {
      debugPrint('[AudioVM] Error fetching upload options: $e');
    }
  }

  Future<void> uploadNewAudio({
    required String title,
    required String description,
    required String difficulty,
    required File audioFile,
    File? thumbnailFile,
    String? transcriptText,
    String? uploaderNote,
    String? categoryId,
    String? audioSourceId,
    String? tagsCsv,
    String? topicsCsv,
  }) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final fields = {
        'title': title,
        'description': description,
        'difficulty': difficulty,
        if (transcriptText != null && transcriptText.isNotEmpty) 'transcript_text': transcriptText,
        if (uploaderNote != null && uploaderNote.isNotEmpty) 'uploader_note': uploaderNote,
        if (categoryId != null && categoryId.isNotEmpty) 'category_id': categoryId,
        if (audioSourceId != null && audioSourceId.isNotEmpty) 'audio_source_id': audioSourceId,
        if (tagsCsv != null && tagsCsv.isNotEmpty) 'tags': tagsCsv,
        if (topicsCsv != null && topicsCsv.isNotEmpty) 'topics': topicsCsv,
      };

      final files = {
        'audio_file': audioFile,
        if (thumbnailFile != null) 'thumbnail_file': thumbnailFile,
      };

      await _apiService.postMultipartMultiple('/auth/audios/upload', fields, files);
      await _libraryVm?.fetchAudios();
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      debugPrint('[AudioVM] Upload error: $_errorMessage');
      rethrow;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  void clearUserData() {
    _sessionDataLoaded = false;
    notifyListeners();
  }

  Future<bool> _hasAuthToken() async {
    return SecureTokenStorage.instance.hasToken();
  }
}

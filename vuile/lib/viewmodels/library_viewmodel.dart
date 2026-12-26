import 'dart:io';

import 'package:flutter/foundation.dart';
import '../services/secure_token_storage.dart';
import '../data/models/audio_model.dart';
import '../data/models/banner_model.dart';
import '../services/api_service.dart';

class LibraryViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();

  List<BannerModel> _banners = [];
  List<BannerModel> get banners => _banners;

  List<AudioModel> _audios = [];
  List<AudioModel> get audios => _audios;

  List<AudioModel> _recentAudios = [];
  List<AudioModel> get recentAudios => _recentAudios;

  List<AudioModel> _inProgressAudios = [];
  List<AudioModel> get inProgressAudios => _inProgressAudios;

  bool _isLoading = false;
  bool get isLoading => _isLoading;

  bool _isLoadingBanners = false;
  bool get isLoadingBanners => _isLoadingBanners;

  bool _isLoadingRecent = false;
  bool get isLoadingRecent => _isLoadingRecent;

  bool _isLoadingInProgress = false;
  bool get isLoadingInProgress => _isLoadingInProgress;

  String? _errorMessage;
  String? get errorMessage => _errorMessage;

  final Map<String, bool> _favorites = {};
  List<AudioModel> _favoriteAudios = [];
  List<AudioModel> get favoriteAudios => _favoriteAudios;
  bool isFavorite(String id) => _favorites[id] ?? false;

  final Map<String, bool> _archived = {};
  bool isArchived(String id) => _archived[id] ?? false;

  List<dynamic> _userPlaylists = [];
  List<dynamic> get userPlaylists => _userPlaylists;

  bool _isLoadingPlaylists = false;
  bool get isLoadingPlaylists => _isLoadingPlaylists;

  bool _sessionDataLoaded = false;

  Future<bool> _hasAuthToken() async {
    return SecureTokenStorage.instance.hasToken();
  }

  Future<void> loadSessionData({bool force = false}) async {
    if (!await _hasAuthToken()) {
      _sessionDataLoaded = false;
      return;
    }
    if (_sessionDataLoaded && !force) return;

    await Future.wait([
      fetchBanners(),
      fetchAudios(silent: true),
      fetchRecentAudios(),
      fetchInProgressAudios(),
      fetchFavorites(),
      fetchUserPlaylists(),
    ]);
    _sessionDataLoaded = true;
  }

  AudioModel? findAudioById(String id) {
    for (final audio in _audios) {
      if (audio.id == id) return audio;
    }
    for (final audio in _recentAudios) {
      if (audio.id == id) return audio;
    }
    for (final audio in _favoriteAudios) {
      if (audio.id == id) return audio;
    }
    return null;
  }

  void patchAudioInCaches(AudioModel audio) {
    final audioId = audio.id;
    final listIdx = _audios.indexWhere((a) => a.id == audioId);
    if (listIdx != -1) _audios[listIdx] = audio;

    final recentIdx = _recentAudios.indexWhere((a) => a.id == audioId);
    if (recentIdx != -1) _recentAudios[recentIdx] = audio;

    final favIdx = _favoriteAudios.indexWhere((a) => a.id == audioId);
    if (favIdx != -1) _favoriteAudios[favIdx] = audio;

    notifyListeners();
  }

  Future<void> fetchAudios({bool silent = false}) async {
    if (!silent) {
      _isLoading = true;
      _errorMessage = null;
      notifyListeners();
    }

    try {
      final response = await _apiService.get('/audios');

      if (response is Map && response.containsKey('data')) {
        final audioList = response['data'] as List;
        _audios = audioList
            .map((audio) => AudioModel.fromJson(Map<String, dynamic>.from(audio as Map)))
            .toList();
      } else if (response is List) {
        _audios = response
            .map((audio) => AudioModel.fromJson(Map<String, dynamic>.from(audio as Map)))
            .toList();
      } else {
        _audios = [];
      }

      debugPrint('[LibraryVM] Loaded ${_audios.length} published audios');
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      debugPrint('[LibraryVM] Error: $_errorMessage');
      _audios = [];
    } finally {
      if (!silent) {
        _isLoading = false;
      }
      notifyListeners();
    }
  }

  Future<void> fetchRecentAudios() async {
    if (!await _hasAuthToken()) return;
    _isLoadingRecent = true;
    notifyListeners();

    try {
      final response = await _apiService.get('/auth/me/history');
      debugPrint('[LibraryVM] History API Response: $response');

      if (response is Map && response.containsKey('data')) {
        final audioList = response['data'] as List;
        _recentAudios = audioList
            .map((audio) => AudioModel.fromJson(Map<String, dynamic>.from(audio as Map)))
            .toList();
      } else {
        _recentAudios = [];
      }

      debugPrint('[LibraryVM] Loaded ${_recentAudios.length} recent audios');
    } catch (e) {
      debugPrint('[LibraryVM] Failed to load recent audios: $e');
      _recentAudios = [];
    } finally {
      _isLoadingRecent = false;
      notifyListeners();
    }
  }

  Future<void> fetchInProgressAudios() async {
    if (!await _hasAuthToken()) return;
    _isLoadingInProgress = true;
    notifyListeners();

    try {
      final response = await _apiService.get('/auth/learning/exercises/in-progress');
      debugPrint('[LibraryVM] In-Progress API Response: $response');

      if (response is Map && response.containsKey('data')) {
        final exerciseList = response['data'] as List;
        final tempAudios = <AudioModel>[];
        for (final exercise in exerciseList) {
          if (exercise is Map && exercise.containsKey('audio') && exercise['audio'] != null) {
            tempAudios.add(
              AudioModel.fromJson(Map<String, dynamic>.from(exercise['audio'] as Map)),
            );
          }
        }
        _inProgressAudios = tempAudios;
      } else {
        _inProgressAudios = [];
      }
      debugPrint('[LibraryVM] Loaded ${_inProgressAudios.length} in-progress audios');
    } catch (e) {
      debugPrint('[LibraryVM] Failed to load in-progress audios: $e');
      _inProgressAudios = [];
    } finally {
      _isLoadingInProgress = false;
      notifyListeners();
    }
  }

  Future<AudioModel?> fetchAudioDetails(String audioId, {bool trackView = false}) async {
    try {
      debugPrint('[LibraryVM] Fetching track details: $audioId, trackView: $trackView');
      final response = await _apiService.get(
        '/audios/$audioId',
        queryParameters: {'track_view': trackView ? '1' : '0'},
      );
      if (response is Map && response.containsKey('data')) {
        final freshAudio = AudioModel.fromJson(
          Map<String, dynamic>.from(response['data'] as Map),
        );
        patchAudioInCaches(freshAudio);
        return freshAudio;
      }
    } catch (e) {
      debugPrint('[LibraryVM] Error loading details for $audioId: $e');
    }
    return null;
  }

  Future<void> fetchFavorites() async {
    if (!await _hasAuthToken()) return;
    try {
      final response = await _apiService.get('/auth/social/favorites');
      if (response is Map && response.containsKey('data')) {
        final data = response['data'] as List;
        _favoriteAudios = data
            .map((audio) => AudioModel.fromJson(Map<String, dynamic>.from(audio as Map)))
            .toList();

        _favorites.clear();
        for (final audio in _favoriteAudios) {
          _favorites[audio.id] = true;
        }
        notifyListeners();
      }
    } catch (e) {
      debugPrint('[LibraryVM] Error fetching favorites: $e');
    }
  }

  Future<void> toggleFavorite(String id, {AudioModel? fallbackAudio}) async {
    final currentlyFavorite = isFavorite(id);

    _favorites[id] = !currentlyFavorite;

    if (currentlyFavorite) {
      _favoriteAudios.removeWhere((a) => a.id == id);
    } else {
      final audioInList = findAudioById(id) ?? fallbackAudio;
      if (audioInList != null && !_favoriteAudios.any((a) => a.id == id)) {
        _favoriteAudios.insert(0, audioInList);
      }
    }

    notifyListeners();

    try {
      if (currentlyFavorite) {
        await _apiService.delete('/auth/social/audios/$id/favorite');
        debugPrint('[LibraryVM] Removed from favorites: $id');
      } else {
        await _apiService.post('/auth/social/audios/$id/favorite', {});
        debugPrint('[LibraryVM] Added to favorites: $id');
      }
    } catch (e) {
      _favorites[id] = currentlyFavorite;
      notifyListeners();
      await fetchFavorites();
      debugPrint('[LibraryVM] Error toggling favorite: $e');
    }
  }

  void toggleArchive(String id) {
    _archived[id] = !isArchived(id);
    notifyListeners();
  }

  Future<void> fetchBanners() async {
    _isLoadingBanners = true;
    notifyListeners();

    try {
      final response = await _apiService.get('/banners?placement=homepage');
      debugPrint('[LibraryVM] Banners Response: $response');

      if (response is Map && response.containsKey('data')) {
        final bannerList = response['data'] as List;
        _banners = bannerList
            .map((b) => BannerModel.fromJson(Map<String, dynamic>.from(b as Map)))
            .toList();
      } else {
        _banners = [];
      }
      debugPrint('[LibraryVM] Loaded ${_banners.length} banners');
    } catch (e) {
      debugPrint('[LibraryVM] Error fetching banners: $e');
      _banners = [];
    } finally {
      _isLoadingBanners = false;
      notifyListeners();
    }
  }

  Future<void> fetchUserPlaylists() async {
    if (!await _hasAuthToken()) return;
    _isLoadingPlaylists = true;
    notifyListeners();

    try {
      final response = await _apiService.get('/playlists');
      debugPrint('[LibraryVM] Playlists Response: $response');

      if (response is Map && response.containsKey('data')) {
        _userPlaylists = response['data'] as List;
      } else {
        _userPlaylists = [];
      }
      debugPrint('[LibraryVM] Loaded ${_userPlaylists.length} playlists');
    } catch (e) {
      debugPrint('[LibraryVM] Error fetching playlists: $e');
      _userPlaylists = [];
    } finally {
      _isLoadingPlaylists = false;
      notifyListeners();
    }
  }

  Future<bool> createUserPlaylist(String name, String? description) async {
    try {
      final response = await _apiService.post('/playlists', {
        'name': name,
        'description': description ?? '',
        'is_public': false,
      });
      debugPrint('[LibraryVM] Create Playlist Response: $response');
      if (response != null) {
        await fetchUserPlaylists();
        return true;
      }
    } catch (e) {
      debugPrint('[LibraryVM] Error creating playlist: $e');
    }
    return false;
  }

  Future<bool> addAudioToPlaylist(String playlistId, String audioId) async {
    try {
      await _apiService.post('/playlists/$playlistId/audios', {
        'audio_id': audioId,
      });
      await fetchUserPlaylists();
      return true;
    } catch (e) {
      debugPrint('[LibraryVM] Error adding audio to playlist: $e');
    }
    return false;
  }

  Future<bool> removeAudioFromPlaylist(String playlistId, String audioId) async {
    try {
      await _apiService.post('/playlists/$playlistId/audios/remove', {
        'audio_id': audioId,
      });
      return true;
    } catch (e) {
      debugPrint('[LibraryVM] Error removing audio from playlist: $e');
    }
    return false;
  }

  Future<bool> updateUserPlaylist(
    String playlistId,
    String name,
    String? description, {
    bool? isPublic,
    File? coverFile,
  }) async {
    try {
      final fields = <String, String>{
        'name': name,
        'description': description ?? '',
        if (isPublic != null) 'is_public': isPublic ? '1' : '0',
      };

      dynamic response;
      if (coverFile != null) {
        response = await _apiService.postMultipartGeneric(
          '/playlists/$playlistId/update',
          fields,
          fileFieldName: 'cover',
          file: coverFile,
        );
      } else {
        response = await _apiService.post('/playlists/$playlistId/update', {
          'name': name,
          'description': description ?? '',
          if (isPublic != null) 'is_public': isPublic ? 1 : 0,
        });
      }
      debugPrint('[LibraryVM] Update Playlist Response: $response');
      await fetchUserPlaylists();
      return true;
    } catch (e) {
      debugPrint('[LibraryVM] Error updating playlist: $e');
    }
    return false;
  }

  void clearUserData() {
    _sessionDataLoaded = false;
    _favorites.clear();
    _favoriteAudios.clear();
    _userPlaylists = [];
    _recentAudios = [];
    _inProgressAudios = [];
    notifyListeners();
    debugPrint('[LibraryVM] Cleared user library data on logout');
  }
}

import 'package:flutter/foundation.dart';
import '../services/secure_token_storage.dart';
import '../data/models/audio_model.dart';
import '../data/models/banner_model.dart';
import '../data/models/system_playlist_group.dart';
import '../services/api_service.dart';

class ExploreViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();

  List<BannerModel> _banners = [];
  List<BannerModel> get exploreBanners => _banners;

  bool _isLoadingBanners = false;
  bool get isLoadingExploreBanners => _isLoadingBanners;

  List<Map<String, dynamic>> _exploreTopics = [];
  List<Map<String, dynamic>> get exploreTopics => _exploreTopics;

  List<AudioModel> _audios = [];
  List<AudioModel> get exploreAudios => _audios;

  bool _isLoading = false;
  bool get isExploreLoading => _isLoading;

  String? _errorMessage;
  String? get exploreError => _errorMessage;

  String _search = '';
  String? _categoryId;
  String? _difficultyId;
  String? _topicId;
  final Set<String> _tagIds = {};

  String get exploreSearch => _search;
  String? get exploreCategoryId => _categoryId;
  String? get exploreDifficultyId => _difficultyId;
  String? get exploreTopicId => _topicId;
  Set<String> get exploreTagIds => Set.unmodifiable(_tagIds);

  bool get hasActiveExploreFilters =>
      _search.isNotEmpty ||
      _categoryId != null ||
      _difficultyId != null ||
      _topicId != null ||
      _tagIds.isNotEmpty;

  List<SystemPlaylistGroup> _systemPlaylists = [];
  List<SystemPlaylistGroup> get systemPlaylists => _systemPlaylists;

  bool _isLoadingSystemPlaylists = false;
  bool get isLoadingSystemPlaylists => _isLoadingSystemPlaylists;

  bool _shouldExpandGridOnLoad = false;
  bool get shouldExpandGridOnLoad => _shouldExpandGridOnLoad;


  void requestExpandBrowseGrid() {
    _shouldExpandGridOnLoad = true;
    notifyListeners();
  }

  void consumeExpandBrowseGridRequest() {
    if (!_shouldExpandGridOnLoad) return;
    _shouldExpandGridOnLoad = false;
    notifyListeners();
  }

  Future<bool> _hasAuthToken() async {
    return SecureTokenStorage.instance.hasToken();
  }

  void applyExploreTopics(List<Map<String, dynamic>> topics) {
    _exploreTopics = topics;
    notifyListeners();
  }

  void setExploreSearch(String value) {
    _search = value.trim();
  }

  void setExploreCategory(String? categoryId) {
    _categoryId = categoryId;
  }

  void setExploreDifficulty(String? difficultyId) {
    _difficultyId = difficultyId;
  }

  void toggleExploreTag(String tagId) {
    if (_tagIds.contains(tagId)) {
      _tagIds.remove(tagId);
    } else {
      _tagIds.add(tagId);
    }
  }

  void setSingleExploreTopic(String? topicId) {
    _topicId = (topicId != null && topicId.isNotEmpty) ? topicId : null;
  }

  void setSingleExploreTag(String? tagId) {
    _tagIds.clear();
    if (tagId != null && tagId.isNotEmpty) {
      _tagIds.add(tagId);
    }
  }

  void clearExploreFilters() {
    _search = '';
    _categoryId = null;
    _difficultyId = null;
    _topicId = null;
    _tagIds.clear();
  }

  Future<void> fetchSystemPlaylists() async {
    if (!await _hasAuthToken()) return;
    _isLoadingSystemPlaylists = true;
    notifyListeners();

    try {
      final response = await _apiService.get('/playlists/system');
      final rawList = response is Map && response['data'] is List
          ? response['data'] as List
          : response is List
              ? response
              : <dynamic>[];

      _systemPlaylists = rawList
          .whereType<Map>()
          .map((item) => SystemPlaylistGroup.fromJson(Map<String, dynamic>.from(item)))
          .where((group) => group.audios.isNotEmpty)
          .toList();
    } catch (e) {
      debugPrint('[ExploreVM] Error fetching system playlists: $e');
      _systemPlaylists = [];
    } finally {
      _isLoadingSystemPlaylists = false;
      notifyListeners();
    }
  }

  Future<void> fetchExploreAudios() async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final params = <String, String>{};
      if (_search.isNotEmpty) params['search'] = _search;
      if (_categoryId != null && _categoryId!.isNotEmpty) {
        params['category_id'] = _categoryId!;
      }
      if (_difficultyId != null && _difficultyId!.isNotEmpty) {
        params['difficulty_id'] = _difficultyId!;
      }
      if (_topicId != null && _topicId!.isNotEmpty) {
        params['topics'] = _topicId!;
      }
      if (_tagIds.isNotEmpty) {
        params['tags'] = _tagIds.join(',');
      }

      final query = params.entries
          .map((e) => '${Uri.encodeQueryComponent(e.key)}=${Uri.encodeQueryComponent(e.value)}')
          .join('&');
      final endpoint = query.isEmpty ? '/audios' : '/audios?$query';

      final response = await _apiService.get(endpoint);
      if (response is Map && response['data'] is List) {
        _audios = (response['data'] as List)
            .map((audio) => AudioModel.fromJson(Map<String, dynamic>.from(audio as Map)))
            .toList();
      } else if (response is List) {
        _audios = response
            .map((audio) => AudioModel.fromJson(Map<String, dynamic>.from(audio as Map)))
            .toList();
      } else {
        _audios = [];
      }
    } catch (e) {
      _errorMessage = e.toString().replaceAll('Exception: ', '');
      _audios = [];
      debugPrint('[ExploreVM] Explore search error: $_errorMessage');
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> fetchExploreBanners() async {
    _isLoadingBanners = true;
    notifyListeners();

    try {
      final response = await _apiService.get('/banners?placement=explore');
      final bannerList = _extractBannerList(response);
      _banners = bannerList
          .map((b) => BannerModel.fromJson(Map<String, dynamic>.from(b as Map)))
          .toList();
    } catch (e) {
      debugPrint('[ExploreVM] Error fetching explore banners: $e');
      _banners = [];
    } finally {
      _isLoadingBanners = false;
      notifyListeners();
    }
  }

  List<dynamic> _extractBannerList(dynamic response) {
    if (response is List) return response;
    if (response is Map && response['data'] is List) return response['data'] as List;
    return const [];
  }

  void clearUserData() {
    _systemPlaylists = [];
    _banners = [];
    _audios = [];
    _exploreTopics = [];
    _shouldExpandGridOnLoad = false;
    clearExploreFilters();
    notifyListeners();
  }
}

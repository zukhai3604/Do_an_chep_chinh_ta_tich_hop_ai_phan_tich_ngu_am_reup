import 'package:flutter/foundation.dart';
import '../data/models/audio_model.dart';
import '../services/api_service.dart';

class PublicProfileViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();

  bool _isLoading = false;
  bool get isLoading => _isLoading;

  String? _errorMessage;
  String? get errorMessage => _errorMessage;

  Map<String, dynamic>? _user;
  Map<String, dynamic>? get user => _user;

  List<AudioModel> _recentAudios = [];
  List<AudioModel> get recentAudios => _recentAudios;

  List<Map<String, dynamic>> _publicPlaylists = [];
  List<Map<String, dynamic>> get publicPlaylists => _publicPlaylists;

  Future<void> fetchPublicProfile(String userId) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiService.get('/users/$userId/public-profile');
      
      if (response['data'] != null || response['errors'] == null) {
        final data = response['data'] ?? response;
        
        _user = data['user'] as Map<String, dynamic>?;
        
        if (data['recent_audios'] != null) {
          _recentAudios = (data['recent_audios'] as List)
              .map((audioJson) => AudioModel.fromJson(audioJson))
              .toList();
        }
        
        if (data['public_playlists'] != null) {
          _publicPlaylists = (data['public_playlists'] as List)
              .cast<Map<String, dynamic>>();
        }
      } else {
        _errorMessage = response['message'] ?? 'Failed to load profile';
      }
    } catch (e) {
      _errorMessage = e.toString();
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }
}

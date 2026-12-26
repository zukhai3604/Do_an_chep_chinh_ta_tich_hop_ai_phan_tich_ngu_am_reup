import 'package:flutter/foundation.dart';
import '../data/models/audio_model.dart';
import '../services/api_service.dart';

class PlaylistDetailViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();

  bool _isLoading = false;
  bool get isLoading => _isLoading;

  String? _errorMessage;
  String? get errorMessage => _errorMessage;

  Map<String, dynamic>? _playlist;
  Map<String, dynamic>? get playlist => _playlist;

  List<AudioModel> _audios = [];
  List<AudioModel> get audios => _audios;

  Future<void> fetchPlaylistDetails(String playlistId) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiService.get('/playlists/$playlistId');
      
      if (response['data'] != null || response['errors'] == null) {
        final data = response['data'] ?? response;
        
        _playlist = data as Map<String, dynamic>;
        
        if (data['audios'] != null) {
          _audios = (data['audios'] as List)
              .map((audioJson) => AudioModel.fromJson(audioJson))
              .toList();
        } else {
          _audios = [];
        }
      } else {
        _errorMessage = response['message'] ?? 'Failed to load playlist details';
      }
    } catch (e) {
      _errorMessage = e.toString();
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<bool> clonePlaylist(String creatorName) async {
    if (_playlist == null || _audios.isEmpty) return false;
    
    try {

      final String originalName = _playlist!['name'] ?? 'Playlist';
      

      String cleanedName = originalName.replaceAll(RegExp(r'\s+của tôi$', caseSensitive: false), '');
      
      final String clonedName = "$cleanedName (từ $creatorName)";
      final createResponse = await _apiService.post('/playlists', {
        'name': clonedName,
        'description': _playlist!['description'] ?? '',
        'is_public': false,
      });

      if (createResponse['data'] == null && createResponse['id'] == null) {
        return false;
      }

      final newPlaylistData = createResponse['data'] ?? createResponse;
      final String newPlaylistId = newPlaylistData['id'];


      for (final audio in _audios) {
        await _apiService.post('/playlists/$newPlaylistId/audios', {
          'audio_id': audio.id,
        });
      }

      return true;
    } catch (e) {
      debugPrint("Lỗi khi clone playlist: $e");
      return false;
    }
  }
}

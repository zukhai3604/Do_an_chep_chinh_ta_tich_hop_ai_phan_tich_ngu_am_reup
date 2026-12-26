import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:just_audio/just_audio.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/secure_token_storage.dart';
import '../data/models/audio_model.dart';
import '../services/api_service.dart';
import 'library_viewmodel.dart';

class PlaybackViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();
  final AudioPlayer _audioPlayer = AudioPlayer();

  LibraryViewModel? _libraryVm;

  void attachLibrary(LibraryViewModel library) {
    _libraryVm = library;
  }

  StreamSubscription? _positionSub;
  StreamSubscription? _durationSub;
  StreamSubscription? _stateSub;

  bool _hasTrackedPlay = false;
  String? _trackedPlayAudioId;

  int _listeningPendingSeconds = 0;
  bool _listeningStreakCreditedToday = false;
  static const int _listeningHeartbeatBatchSeconds = 30;

  int _lastSyncedPositionMs = 0;
  Timer? _progressSyncTimer;

  VoidCallback? onStreakCredited;

  String? _errorMessage;
  String? get errorMessage => _errorMessage;

  AudioModel? _selectedAudio;
  AudioModel? get selectedAudio => _selectedAudio;

  List<AudioModel> _playlistQueue = [];
  List<AudioModel> get playlistQueue => _playlistQueue;

  String? _currentPlaylistId;
  String? get currentPlaylistId => _currentPlaylistId;

  bool get hasPlaylistQueue => _playlistQueue.isNotEmpty;

  bool get hasNextAudio {
    if (_selectedAudio == null || _playlistQueue.isEmpty) return false;
    final index = _playlistQueue.indexWhere((a) => a.id == _selectedAudio!.id);
    return index != -1 && index < _playlistQueue.length - 1;
  }

  bool get hasPreviousAudio {
    if (_selectedAudio == null || _playlistQueue.isEmpty) return false;
    final index = _playlistQueue.indexWhere((a) => a.id == _selectedAudio!.id);
    return index != -1 && index > 0;
  }

  bool _isPlaying = false;
  bool get isPlaying => _isPlaying;

  bool _isBuffering = false;
  bool get isBuffering => _isBuffering;

  bool _isInDictationMode = false;
  bool get isInDictationMode => _isInDictationMode;

  bool _showScriptInPlayer = true;
  bool get showScriptInPlayer => _showScriptInPlayer;

  bool _isPlayerReady = false;
  bool get isPlayerReady => _isPlayerReady;

  bool _miniPlayerEnabled = false;
  bool _fullPlayerActive = false;
  bool get isFullPlayerActive => _fullPlayerActive;
  bool get showMiniPlayer =>
      _miniPlayerEnabled && _selectedAudio != null && !_isInDictationMode && !_fullPlayerActive;

  Duration _currentPosition = Duration.zero;
  Duration get currentPosition => _currentPosition;
  Duration _totalDuration = Duration.zero;
  double _volume = 0.8;
  double _playbackSpeed = 1.0;

  double get progress {
    if (_totalDuration.inMilliseconds == 0) return 0.0;
    return (_currentPosition.inMilliseconds / _totalDuration.inMilliseconds).clamp(0.0, 1.0);
  }

  double get volume => _volume;
  double get playbackSpeed => _playbackSpeed;

  int _currentWordIndex = -1;
  int get currentWordIndex => _currentWordIndex;

  int _currentLineIndex = -1;
  int get currentLineIndex => _currentLineIndex;

  String get currentTimeFormatted => _formatDuration(_currentPosition.inSeconds.toDouble());

  String get durationFormatted {
    if (_totalDuration.inSeconds > 0) {
      return _formatDuration(_totalDuration.inSeconds.toDouble());
    }
    if (_selectedAudio != null && _selectedAudio!.duration.isNotEmpty) {
      return _selectedAudio!.duration;
    }
    return '00:00';
  }

  String? _loadingAudioId;

  PlaybackViewModel() {
    _initAudioPlayer();
    unawaited(_loadPersistedSpeed());
  }

  Future<void> _loadPersistedSpeed() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getDouble('playback_speed');
      if (saved == null || saved == _playbackSpeed) return;
      _playbackSpeed = saved.clamp(0.5, 2.0);
      await _audioPlayer.setSpeed(_playbackSpeed);
      notifyListeners();
    } catch (e) {
      debugPrint('[PlaybackVM] Load playback speed: $e');
    }
  }

  void syncSelectedFromLibrary() {
    if (_selectedAudio == null || _libraryVm == null) return;
    final fresh = _libraryVm!.findAudioById(_selectedAudio!.id);
    if (fresh != null) {
      _selectedAudio = fresh;
      notifyListeners();
    }
  }

  void _initAudioPlayer() {
    _positionSub = _audioPlayer.positionStream.listen((pos) {
      if (_selectedAudio == null) return;

      final newPosition = pos;
      if (newPosition.inSeconds != _currentPosition.inSeconds) {
        _currentPosition = newPosition;
        _updateWordIndex();
        if (_isPlaying) {
          _accumulateListeningSecond();
        }
        notifyListeners();
      } else {
        _currentPosition = newPosition;
        _updateWordIndex();
      }
    });

    _durationSub = _audioPlayer.durationStream.listen((dur) {
      if (dur != null) {
        _totalDuration = dur;
        notifyListeners();
      }
    });

    _stateSub = _audioPlayer.playerStateStream.listen((state) {
      _isPlaying = state.playing;
      _isBuffering = state.processingState == ProcessingState.buffering ||
          state.processingState == ProcessingState.loading;

      if (state.playing && _selectedAudio != null && _trackedPlayAudioId != _selectedAudio!.id) {
        _trackedPlayAudioId = _selectedAudio!.id;
        _hasTrackedPlay = true;
        if (!_isInDictationMode && !_fullPlayerActive) {
          enableMiniPlayer();
        }
        debugPrint('[PlaybackVM] Tracking play for: ${_selectedAudio!.id}');
        final body = <String, dynamic>{};
        if (_currentPlaylistId != null && _currentPlaylistId!.isNotEmpty) {
          body['playlist_id'] = _currentPlaylistId;
        }
        _apiService.post('/auth/learning/audios/${_selectedAudio!.id}/play', body).catchError((e) {
          debugPrint('[PlaybackVM] Failed to track play: $e');
        });
      }

      if (!state.playing) {
        _flushListeningHeartbeat();
        _stopProgressSyncTimer();
        unawaited(_syncPlaybackProgress(force: true));
      } else {
        _startProgressSyncTimer();
      }

      if (state.processingState == ProcessingState.completed) {
        if (hasNextAudio) {
          skipToNext();
        } else {
          _audioPlayer.seek(Duration.zero);
          _audioPlayer.pause();
        }
      }
      notifyListeners();
    });
  }

  @override
  void dispose() {
    _flushListeningHeartbeat();
    _stopProgressSyncTimer();
    unawaited(_syncPlaybackProgress(force: true));
    _positionSub?.cancel();
    _durationSub?.cancel();
    _stateSub?.cancel();
    _audioPlayer.dispose();
    super.dispose();
  }

  String resolveHost(String url) {
    if (url.isEmpty) return url;

    try {
      final uri = Uri.parse(url);
      if (uri.host == 'localhost' || uri.host == '127.0.0.1') {
        final apiUri = Uri.parse(ApiService.baseUrl);
        final newUri = uri.replace(
          host: apiUri.host,
          port: apiUri.port == 80 ? null : apiUri.port,
        );
        return newUri.toString();
      }
    } catch (e) {
      debugPrint('[PlaybackVM] Failed to resolve stream address: $e');
    }
    return url;
  }

  String getFullAudioUrl(String path) {
    if (path.isEmpty) return '';
    if (path.startsWith('http://') || path.startsWith('https://')) return path;

    final apiUri = Uri.parse(ApiService.baseUrl);
    final host = '${apiUri.scheme}://${apiUri.host}:${apiUri.port}';
    final filename = path.split('/').last.replaceAll('.mp3', '');
    return '$host/api/audios/proxy/$filename';
  }

  void setPlaylistQueue(List<AudioModel> queue, {String? playlistId}) {
    _playlistQueue = List.from(queue);
    _currentPlaylistId = playlistId;
    notifyListeners();
  }

  void clearPlaylistQueue() {
    if (_playlistQueue.isNotEmpty || _currentPlaylistId != null) {
      _playlistQueue.clear();
      _currentPlaylistId = null;
      notifyListeners();
    }
  }

  void skipToNext() {
    if (!hasNextAudio) return;
    final index = _playlistQueue.indexWhere((a) => a.id == _selectedAudio!.id);
    if (index != -1) {
      selectAudio(_playlistQueue[index + 1], autoPlay: true, keepQueue: true);
    }
  }

  void skipToPrevious() {
    if (!hasPreviousAudio) return;
    final index = _playlistQueue.indexWhere((a) => a.id == _selectedAudio!.id);
    if (index != -1) {
      selectAudio(_playlistQueue[index - 1], autoPlay: true, keepQueue: true);
    }
  }

  Future<void> selectAudio(
    AudioModel audio, {
    bool autoPlay = false,
    bool keepQueue = false,
  }) async {
    if (!keepQueue) {
      clearPlaylistQueue();
    }
    final audioId = audio.id;
    if (_loadingAudioId == audioId) return;

    if (_selectedAudio?.id == audioId) {
      if (audio.tokens.isNotEmpty && _selectedAudio!.tokens.isEmpty) {
        _selectedAudio = audio;
      }
      if (autoPlay && !_isPlaying) {
        _audioPlayer.play();
      }
      return;
    }

    _loadingAudioId = audioId;
    _selectedAudio = audio;
    _currentWordIndex = -1;
    _currentPosition = Duration.zero;
    _totalDuration = Duration.zero;
    _isPlayerReady = false;
    _errorMessage = null;
    _lastSyncedPositionMs = 0;
    _hasTrackedPlay = false;
    _trackedPlayAudioId = null;
    notifyListeners();

    if (audio.tokens.isNotEmpty && audio.lines.isNotEmpty) {
      _isPlayerReady = true;
      _loadingAudioId = null;

      final resolvedUrl = resolveHost(getFullAudioUrl(_selectedAudio!.audioUrl));
      try {
        await _audioPlayer.stop();
        await Future.delayed(const Duration(milliseconds: 100));
        await _audioPlayer.setUrl(resolvedUrl);
        _isPlayerReady = true;
        if (autoPlay) {
          _audioPlayer.play();
        }
        unawaited(_loadPlaybackProgress(audioId));
        notifyListeners();
      } catch (e) {
        _errorMessage = '❌ Lỗi phát nhạc: $e';
        notifyListeners();
      }
      return;
    }

    try {
      final resolvedUrl = resolveHost(getFullAudioUrl(_selectedAudio!.audioUrl));
      await _audioPlayer.stop();

      _audioPlayer.setUrl(resolvedUrl).then((_) {
        if (_selectedAudio?.id == audioId) {
          _isPlayerReady = true;
          if (autoPlay) {
            _audioPlayer.play();
          }
          unawaited(_loadPlaybackProgress(audioId));
          notifyListeners();
        }
      }).catchError((e) {
        if (_selectedAudio?.id == audioId) {
          _errorMessage = '❌ Lỗi phát nhạc: $e';
          notifyListeners();
        }
      });

      final detailResponse = await _apiService.get(
        '/audios/$audioId',
        queryParameters: const {'track_view': '0'},
      );
      if (detailResponse is Map && detailResponse.containsKey('data')) {
        final freshAudio = AudioModel.fromJson(
          Map<String, dynamic>.from(detailResponse['data'] as Map),
        );
        if (_selectedAudio?.id == audioId) {
          _selectedAudio = freshAudio;
          _libraryVm?.patchAudioInCaches(freshAudio);
          notifyListeners();
        }
      }
    } catch (e) {
      if (_selectedAudio?.id == audioId) {
        _isPlayerReady = true;
        final errStr = e.toString().toLowerCase();
        if (errStr.contains('404')) {
          _errorMessage = '❌ Lỗi 404: Không tìm thấy file trên server';
        } else if (errStr.contains('connection aborted')) {
          _errorMessage = '❌ Lỗi: Kết nối bị gián đoạn (Race condition)';
        } else if (errStr.contains('timeout')) {
          _errorMessage = '❌ Lỗi: Server phản hồi quá chậm';
        } else {
          _errorMessage = '❌ Lỗi phát nhạc: $e';
        }
        await _audioPlayer.stop();
        notifyListeners();
      }
    } finally {
      if (_loadingAudioId == audioId) {
        _loadingAudioId = null;
      }
    }
  }

  void refreshSelectedAudioFrom(AudioModel audio) {
    if (_selectedAudio?.id == audio.id) {
      _selectedAudio = audio;
      notifyListeners();
    }
  }

  void enableMiniPlayer() {
    if (_selectedAudio != null && !_isInDictationMode && !_fullPlayerActive) {
      _miniPlayerEnabled = true;
      notifyListeners();
    }
  }

  void disableMiniPlayer() {
    _miniPlayerEnabled = false;
    notifyListeners();
  }

  void setFullPlayerActive(bool active) {
    _fullPlayerActive = active;
    if (active) {
      _miniPlayerEnabled = false;
    }
    notifyListeners();
  }

  void stopAndClear() {
    _stopProgressSyncTimer();
    unawaited(_syncPlaybackProgress(force: true));
    _selectedAudio = null;
    _isPlaying = false;
    _miniPlayerEnabled = false;
    _fullPlayerActive = false;
    _audioPlayer.stop();
    notifyListeners();
  }

  void setDictationMode(bool value) {
    _isInDictationMode = value;
    if (value) _miniPlayerEnabled = false;
    notifyListeners();
  }

  void togglePlay() {
    if (_selectedAudio == null) return;
    if (_isPlaying) {
      _flushListeningHeartbeat();
      _audioPlayer.pause();
    } else {
      _audioPlayer.play();
    }
  }

  void togglePlayerView() {
    _showScriptInPlayer = !_showScriptInPlayer;
    notifyListeners();
  }

  void seekForward() {
    final target = _currentPosition + const Duration(seconds: 5);
    _audioPlayer.seek(target < _totalDuration ? target : _totalDuration);
  }

  void seekBackward() {
    final target = _currentPosition - const Duration(seconds: 5);
    _audioPlayer.seek(target > Duration.zero ? target : Duration.zero);
  }

  void seekTo(int ms) {
    _audioPlayer.seek(Duration(milliseconds: ms));
  }

  void updateProgress(double value) {
    if (_totalDuration.inMilliseconds > 0) {
      final targetMs = (value * _totalDuration.inMilliseconds).toInt();
      _audioPlayer.seek(Duration(milliseconds: targetMs));
    }
  }

  void updateVolume(double value) {
    _volume = value.clamp(0.0, 1.0);
    _audioPlayer.setVolume(_volume);
    notifyListeners();
  }

  void setSpeed(double speed) {
    _playbackSpeed = speed.clamp(0.5, 2.0);
    _audioPlayer.setSpeed(_playbackSpeed);
    SharedPreferences.getInstance().then((prefs) {
      prefs.setDouble('playback_speed', _playbackSpeed);
    });
    notifyListeners();
  }

  Future<void> refreshListeningStreakStatus() async {
    if (!await _hasAuthToken()) return;

    try {
      final response = await _apiService.get('/auth/learning/listening/today');
      final data = response is Map ? response['data'] : null;
      if (data is Map && data['streak_credited'] == true) {
        _listeningStreakCreditedToday = true;
        notifyListeners();
      }
    } catch (e) {
      debugPrint('[PlaybackVM] Refresh listening streak status: $e');
    }
  }

  void clearUserData() {
    _flushListeningHeartbeat();
    _listeningStreakCreditedToday = false;
    _playlistQueue.clear();
    _currentPlaylistId = null;
    notifyListeners();
  }

  Future<bool> _hasAuthToken() async {
    return SecureTokenStorage.instance.hasToken();
  }

  void _accumulateListeningSecond() {
    if (_listeningStreakCreditedToday) return;
    _listeningPendingSeconds++;
    if (_listeningPendingSeconds >= _listeningHeartbeatBatchSeconds) {
      _flushListeningHeartbeat(forceSeconds: _listeningHeartbeatBatchSeconds);
    }
  }

  void _flushListeningHeartbeat({int? forceSeconds}) {
    final seconds = forceSeconds ?? _listeningPendingSeconds;
    if (seconds <= 0) return;

    if (forceSeconds != null) {
      _listeningPendingSeconds -= forceSeconds;
    } else {
      _listeningPendingSeconds = 0;
    }

    _sendListeningHeartbeat(seconds);
  }

  Future<void> _sendListeningHeartbeat(int seconds) async {
    if (seconds <= 0 || seconds > 300) return;

    try {
      final response = await _apiService.post('/auth/learning/listening/heartbeat', {
        'seconds': seconds,
      });

      final data = response is Map ? response['data'] : null;
      if (data is Map && data['streak_credited'] == true) {
        _listeningStreakCreditedToday = true;
        _listeningPendingSeconds = 0;
        onStreakCredited?.call();
      }
    } catch (e) {
      debugPrint('[PlaybackVM] Listening heartbeat failed: $e');
      _listeningPendingSeconds += seconds;
    }
  }

  Future<void> _loadPlaybackProgress(String audioId) async {
    if (!await _hasAuthToken()) return;

    try {
      final response = await _apiService.get('/auth/learning/audios/$audioId/progress');
      final dynamic data = response is Map ? (response['data'] ?? response) : response;

      int positionMs = 0;
      if (data is num) {
        positionMs = data.toInt();
      } else if (data is Map) {
        final raw = data['position_ms'] ?? data['last_position_ms'];
        if (raw is num) positionMs = raw.toInt();
      }

      if (positionMs <= 0 || _selectedAudio?.id != audioId) return;

      await _audioPlayer.seek(Duration(milliseconds: positionMs));
      _currentPosition = Duration(milliseconds: positionMs);
      _lastSyncedPositionMs = positionMs;
      _updateWordIndex();
      notifyListeners();
    } catch (e) {
      debugPrint('[PlaybackVM] Load playback progress: $e');
    }
  }

  Future<void> _syncPlaybackProgress({bool force = false}) async {
    if (_selectedAudio == null) return;
    if (!await _hasAuthToken()) return;

    final posMs = _currentPosition.inMilliseconds;
    if (!force && (posMs - _lastSyncedPositionMs).abs() < 5000) return;

    try {
      await _apiService.post('/auth/learning/audios/${_selectedAudio!.id}/progress', {
        'position_ms': posMs,
      });
      _lastSyncedPositionMs = posMs;
    } catch (e) {
      debugPrint('[PlaybackVM] Sync playback progress: $e');
    }
  }

  void _startProgressSyncTimer() {
    _progressSyncTimer?.cancel();
    _progressSyncTimer = Timer.periodic(const Duration(seconds: 30), (_) {
      unawaited(_syncPlaybackProgress(force: true));
    });
  }

  void _stopProgressSyncTimer() {
    _progressSyncTimer?.cancel();
    _progressSyncTimer = null;
  }

  void _updateWordIndex() {
    if (_selectedAudio == null || _selectedAudio!.lines.isEmpty) {
      _currentWordIndex = -1;
      _currentLineIndex = -1;
      return;
    }

    final currentTimeMs = _currentPosition.inMilliseconds;
    final lines = _selectedAudio!.lines;
    final tokens = _selectedAudio!.tokens;

    int foundLineIndex = -1;
    AudioLineModel? currentLine;

    for (int i = 0; i < lines.length; i++) {
      final line = lines[i];
      final nextLineStart = i + 1 < lines.length
          ? lines[i + 1].startTimeMs
          : line.endTimeMs + 1;
      if (currentTimeMs >= line.startTimeMs && currentTimeMs < nextLineStart) {
        currentLine = line;
        foundLineIndex = i;
        break;
      }
    }

    _currentLineIndex = foundLineIndex;

    if (currentLine == null || tokens.isEmpty) {
      _currentWordIndex = -1;
      return;
    }


    if (currentLine.startIndex <= currentLine.endIndex) {
      for (int t = currentLine.startIndex; t <= currentLine.endIndex && t < tokens.length; t++) {
        final token = tokens[t];
        if (!token.isWordToken) continue;
        final start = token.startMs;
        final end = token.endMs;
        if (start == null) continue;
        final effectiveEnd = end ?? (start + 200);
        if (currentTimeMs >= start && currentTimeMs < effectiveEnd + 40) {
          _currentWordIndex = t;
          return;
        }
      }
    }


    final lineDuration = currentLine.endTimeMs - currentLine.startTimeMs;
    if (lineDuration <= 0) {
      _currentWordIndex = -1;
      return;
    }

    final lineProgress =
        (currentTimeMs - currentLine.startTimeMs).clamp(0, lineDuration) / lineDuration;
    final tokenCount = currentLine.endIndex - currentLine.startIndex + 1;
    if (tokenCount <= 0) {
      _currentWordIndex = -1;
      return;
    }

    _currentWordIndex = (currentLine.startIndex + (lineProgress * tokenCount).floor())
        .clamp(currentLine.startIndex, currentLine.endIndex);
  }

  String _formatDuration(double totalSeconds) {
    final minutes = (totalSeconds / 60).floor();
    final seconds = (totalSeconds % 60).floor();
    return '$minutes:${seconds.toString().padLeft(2, '0')}';
  }
}

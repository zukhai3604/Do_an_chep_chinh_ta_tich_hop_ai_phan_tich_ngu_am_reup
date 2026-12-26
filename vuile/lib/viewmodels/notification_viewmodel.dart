import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../data/models/notification_model.dart';
import '../data/models/audio_model.dart';
import '../services/api_service.dart';
import '../services/push_notification_service.dart';
import '../services/secure_token_storage.dart';

class NotificationViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();

  static const _pushPrefKey = 'push_notifications_enabled';

  List<NotificationModel> _notifications = [];
  List<NotificationModel> get notifications => _notifications;

  bool _isLoading = false;
  bool get isLoading => _isLoading;

  bool _isLoadingMore = false;
  bool get isLoadingMore => _isLoadingMore;

  bool _hasMore = true;
  bool get hasMore => _hasMore;

  int _currentPage = 1;

  int _unreadCount = 0;
  int get unreadCount => _unreadCount;

  String? _errorMessage;
  String? get errorMessage => _errorMessage;

  bool? _pushNotificationsEnabled;
  bool get pushNotificationsEnabled => _pushNotificationsEnabled ?? true;

  bool _isUpdatingPushSetting = false;
  bool get isUpdatingPushSetting => _isUpdatingPushSetting;

  Future<void> loadPushSettings() async {
    if (!await SecureTokenStorage.instance.hasToken()) {
      return;
    }

    final prefs = await SharedPreferences.getInstance();

    if (prefs.containsKey(_pushPrefKey)) {
      _pushNotificationsEnabled = prefs.getBool(_pushPrefKey);
      notifyListeners();
    }

    try {
      final response = await _apiService.get('/auth/me/notifications/push-settings');
      final data = response is Map ? response['data'] : null;
      if (data is Map) {
        _pushNotificationsEnabled = data['push_enabled'] == true;
        await prefs.setBool(_pushPrefKey, _pushNotificationsEnabled!);
        notifyListeners();
      }
    } catch (e) {
      debugPrint('[NotificationVM] Error loading push settings: $e');
    }
  }

  Future<bool> setPushNotificationsEnabled(bool enabled) async {
    if (_isUpdatingPushSetting) {
      return false;
    }

    _isUpdatingPushSetting = true;
    final previous = pushNotificationsEnabled;
    _pushNotificationsEnabled = enabled;
    notifyListeners();

    try {
      await _apiService.put('/auth/me/notifications/push-settings', {
        'push_enabled': enabled,
      });

      final prefs = await SharedPreferences.getInstance();
      await prefs.setBool(_pushPrefKey, enabled);

      if (enabled) {
        await PushNotificationService.instance.syncAfterLogin();
      } else {
        await PushNotificationService.instance.unregisterToken();
      }

      return true;
    } catch (e) {
      _pushNotificationsEnabled = previous;
      debugPrint('[NotificationVM] Error updating push settings: $e');
      return false;
    } finally {
      _isUpdatingPushSetting = false;
      notifyListeners();
    }
  }

  Future<void> fetchUnreadCount() async {
    if (!await SecureTokenStorage.instance.hasToken()) {
      _unreadCount = 0;
      notifyListeners();
      return;
    }

    try {
      final response = await _apiService.get('/auth/me/notifications/unread-count');
      final data = response is Map ? response['data'] : null;
      if (data is Map) {
        _unreadCount = (data['count'] as num?)?.toInt() ?? 0;
      }
    } catch (e) {
      debugPrint('[NotificationVM] Error fetching unread count: $e');
    }
    notifyListeners();
  }

  Future<void> fetchNotifications({bool refresh = true}) async {
    if (!await SecureTokenStorage.instance.hasToken()) return;

    if (refresh) {
      _isLoading = true;
      _currentPage = 1;
      _hasMore = true;
      _errorMessage = null;
    } else {
      if (_isLoadingMore || !_hasMore) return;
      _isLoadingMore = true;
    }
    notifyListeners();

    try {
      final response = await _apiService.get(
        '/auth/me/notifications',
        queryParameters: {'page': '$_currentPage', 'per_page': '15'},
      );

      final list = _extractNotificationList(response);
      final parsed = list
          .map((c) => NotificationModel.fromJson(Map<String, dynamic>.from(c as Map)))
          .toList();

      if (refresh) {
        _notifications = parsed;
      } else {
        _notifications = [..._notifications, ...parsed];
      }

      final meta = response is Map ? response['meta'] : null;
      if (meta is Map) {
        final currentPage = (meta['current_page'] as num?)?.toInt() ?? _currentPage;
        final lastPage = (meta['last_page'] as num?)?.toInt() ?? currentPage;
        _hasMore = currentPage < lastPage;
        _currentPage = currentPage + 1;
      } else {
        _hasMore = parsed.length >= 15;
        if (_hasMore) _currentPage++;
      }

      await fetchUnreadCount();
    } catch (e) {
      if (refresh) {
        _errorMessage = e.toString().replaceAll('Exception: ', '');
      }
      debugPrint('[NotificationVM] Error fetching notifications: $e');
    } finally {
      _isLoading = false;
      _isLoadingMore = false;
      notifyListeners();
    }
  }

  Future<void> loadMoreNotifications() => fetchNotifications(refresh: false);

  Future<bool> markAsRead(String notificationId) async {
    try {
      await _apiService.post('/auth/me/notifications/$notificationId/read', {});

      final index = _notifications.indexWhere((n) => n.id == notificationId);
      if (index != -1 && !_notifications[index].isRead) {
        _notifications[index] = _notifications[index].copyWith(
          isRead: true,
          readAt: DateTime.now(),
        );
        if (_unreadCount > 0) {
          _unreadCount--;
        }
        notifyListeners();
      } else {
        await fetchUnreadCount();
      }
      return true;
    } catch (e) {
      debugPrint('[NotificationVM] Error marking notification as read: $e');
      return false;
    }
  }

  Future<bool> markAllAsRead() async {
    try {
      await _apiService.post('/auth/me/notifications/read-all', {});

      _notifications = _notifications.map((n) {
        if (!n.isRead) {
          return n.copyWith(isRead: true, readAt: DateTime.now());
        }
        return n;
      }).toList();
      _unreadCount = 0;
      notifyListeners();
      return true;
    } catch (e) {
      debugPrint('[NotificationVM] Error marking all notifications as read: $e');
      return false;
    }
  }

  void clearOnLogout() {
    _notifications = [];
    _unreadCount = 0;
    _currentPage = 1;
    _hasMore = true;
    _pushNotificationsEnabled = null;
    SharedPreferences.getInstance().then((prefs) {
      prefs.remove(_pushPrefKey);
    });
    notifyListeners();
  }

  Future<AudioModel?> fetchAudioForDeepLink(String audioId) async {
    try {
      final detailResponse = await _apiService.get('/audios/$audioId');
      if (detailResponse is Map && detailResponse.containsKey('data')) {
        return AudioModel.fromJson(
          Map<String, dynamic>.from(detailResponse['data'] as Map),
        );
      }
    } catch (e) {
      debugPrint('[NotificationVM] Error fetching audio for deep link: $e');
    }
    return null;
  }

  List<dynamic> _extractNotificationList(dynamic response) {
    if (response is List) {
      return response;
    }

    if (response is! Map) {
      return const [];
    }

    final data = response['data'];
    if (data is List) {
      return data;
    }

    if (data is Map && data['data'] is List) {
      return data['data'] as List;
    }

    return const [];
  }
}

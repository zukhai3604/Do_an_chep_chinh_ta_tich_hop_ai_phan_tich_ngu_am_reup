import 'dart:async';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'secure_token_storage.dart';

import '../app_navigator.dart';
import '../core/routes/app_router.dart';
import '../data/models/audio_model.dart';
import '../views/audio_detail/audio_detail_screen.dart';
import 'api_service.dart';
import '../utils/notification_helper.dart';

@pragma('vm:entry-point')
Future<void> firebaseMessagingBackgroundHandler(RemoteMessage message) async {
  await Firebase.initializeApp();
}

class PushNotificationService {
  PushNotificationService._();

  static final PushNotificationService instance = PushNotificationService._();

  static const _pushPrefKey = 'push_notifications_enabled';

  FirebaseMessaging get _messaging => FirebaseMessaging.instance;
  bool _initialized = false;
  bool _initializing = false;

  Future<bool> isPushEnabledLocally() async {
    final prefs = await SharedPreferences.getInstance();
    if (!prefs.containsKey(_pushPrefKey)) {
      return true;
    }
    return prefs.getBool(_pushPrefKey) ?? true;
  }

  Future<void> initialize() async {
    if (_initialized || _initializing || kIsWeb) {
      return;
    }

    _initializing = true;
    try {
      await Firebase.initializeApp().timeout(const Duration(seconds: 10));
      FirebaseMessaging.onBackgroundMessage(firebaseMessagingBackgroundHandler);


      FirebaseMessaging.onMessage.listen(_handleForegroundMessage);
      FirebaseMessaging.onMessageOpenedApp.listen(_handleNotificationTap);


      final initialMessage = await _messaging.getInitialMessage();
      if (initialMessage != null) {
        Future.delayed(const Duration(milliseconds: 1200), () {
          _handleNotificationTap(initialMessage);
        });
      }

      await _messaging.requestPermission(
        alert: true,
        badge: true,
        sound: true,
      ).timeout(const Duration(seconds: 10));

      final token = await _messaging.getToken().timeout(
        const Duration(seconds: 10),
        onTimeout: () => null,
      );
      if (token != null) {
        await registerToken(token);
      }

      _messaging.onTokenRefresh.listen(registerToken);
      _initialized = true;
    } catch (e) {
      debugPrint('[PushNotification] Init skipped: $e');
    } finally {
      _initializing = false;
    }
  }

  void _handleForegroundMessage(RemoteMessage message) {
    final title = message.notification?.title ?? 'Thông báo';
    final body = message.notification?.body ?? '';
    final targetUrl = message.data['target_url']?.toString();

    final context = AppNavigator.key.currentContext;
    if (context == null) return;

    NotificationHelper.showPushNotification(
      context: context,
      title: title,
      body: body,
      actionLabel: targetUrl != null && targetUrl.isNotEmpty ? 'Xem' : null,
      onAction: targetUrl != null && targetUrl.isNotEmpty
          ? () => _navigateToTargetUrl(context, targetUrl)
          : null,
    );
  }

  void _handleNotificationTap(RemoteMessage message) {
    final targetUrl = message.data['target_url']?.toString();
    if (targetUrl == null || targetUrl.isEmpty) {
      return;
    }

    final context = AppNavigator.key.currentContext;
    if (context == null) return;

    _navigateToTargetUrl(context, targetUrl);
  }

  void _navigateToTargetUrl(BuildContext context, String targetUrl) {
    final uri = Uri.tryParse(targetUrl);
    if (uri == null) return;

    if (uri.scheme == 'audio') {
      final audioId = uri.host.isNotEmpty ? uri.host : uri.path.replaceAll('/', '');
      if (audioId.isEmpty) return;


      final skeletonAudio = AudioModel(
        id: audioId,
        title: 'Đang tải...',
        description: '',
        thumbnail: 'assets/images/logo.png',
        transcript: '',
        segments: [],
        category: 'General',
        duration: '00:00',
        source: 'Unknown',
        attribution: const AudioAttribution(type: 'vuile', label: 'Đăng bởi VuiLe'),
        reviews: [],
        rating: 0.0,
        tokens: [],
        blankMap: {},
        lines: [],
        audioUrl: '',
      );

      AppRouter.pushFromRoot(AudioDetailScreen(audio: skeletonAudio));
    }
  }

  Future<void> registerToken(String token) async {
    if (!await SecureTokenStorage.instance.hasToken()) {
      return;
    }
    if (!await isPushEnabledLocally()) {
      return;
    }

    try {
      await ApiService.resolveActiveHost();
      await ApiService().post('/auth/me/device-token', {
        'token': token,
        'platform': Platform.isIOS ? 'ios' : 'android',
      });
      debugPrint('[PushNotification] Token registered via ${ApiService.baseUrl}');
    } catch (e) {
      debugPrint('[PushNotification] Register token failed: $e');
    }
  }

  Future<void> unregisterToken() async {
    if (!_initialized) {
      return;
    }

    try {
      final token = await _messaging.getToken().timeout(
        const Duration(seconds: 8),
        onTimeout: () => null,
      );
      if (token == null) {
        return;
      }

      await ApiService().delete('/auth/me/device-token', body: {'token': token});
    } catch (e) {
      debugPrint('[PushNotification] Unregister token failed: $e');
    }
  }

  Future<void> syncAfterLogin() async {
    if (!await isPushEnabledLocally()) {
      return;
    }

    try {
      await initialize();
      final token = await _messaging.getToken().timeout(
        const Duration(seconds: 10),
        onTimeout: () => null,
      );
      if (token != null) {
        await registerToken(token);
      }
    } catch (e) {

      debugPrint('[PushNotification] syncAfterLogin skipped: $e');
    }
  }
}

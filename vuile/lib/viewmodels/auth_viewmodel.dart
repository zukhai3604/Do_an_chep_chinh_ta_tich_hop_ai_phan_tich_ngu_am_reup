import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:google_sign_in/google_sign_in.dart';
import '../services/api_service.dart';
import '../services/push_notification_service.dart';
import '../services/secure_token_storage.dart';
import '../utils/profile_formatters.dart';

class AuthViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();
  final GoogleSignIn _googleSignIn = GoogleSignIn(
    scopes: ['email', 'profile'],
    serverClientId: '939636972050-kphv07629tflrs2uf3t5br699mqttmto.apps.googleusercontent.com',
  );
  
  bool _isLoading = false;
  bool get isLoading => _isLoading;

  String? _userId;
  String? get userId => _userId;

  String _userName = "Người dùng";
  String get userName => _userName;

  String? _username;
  String? get username => _username;

  bool get needsUsernameSetup =>
      isAuthenticated && _profileHydrated && (_username == null || _username!.trim().isEmpty);

  bool _profileHydrated = false;
  bool get profileHydrated => _profileHydrated;

  String? _avatarUrl;
  int _avatarCacheVersion = 0;
  String? get avatarUrl {
    if (_avatarUrl == null) return null;
    return ProfileFormatters.withAvatarCacheBuster(_avatarUrl!, _avatarCacheVersion);
  }

  String? _email;
  String? get email => _email;

  String? _phone;
  String? get phone => _phone;

  String? _gender;
  String? get gender => _gender;

  String? _birthDate;
  String? get birthDate => _birthDate;

  bool _isNewUser = false;
  bool get isNewUser => _isNewUser;

  bool _profileCompleted = false;
  bool get profileCompleted => _profileCompleted;
  
  int _currentStreak = 0;
  int get currentStreak => _currentStreak;

  int _longestStreak = 0;
  int get longestStreak => _longestStreak;

  int _totalSubmittedExercises = 0;
  int get totalSubmittedExercises => _totalSubmittedExercises;

  int _totalListeningExercises = 0;
  int get totalListeningExercises => _totalListeningExercises;

  double _accuracyScore = 0;
  double get accuracyScore => _accuracyScore;
  
  List<String> _roles = [];
  List<String> get roles => _roles;

  bool _usesGoogleAuth = false;
  bool get usesGoogleAuth => _usesGoogleAuth;

  bool _googleLoginInProgress = false;

  bool get isAdmin => _roles.contains('admin') || _roles.contains('mod');
  
  String? _token;
  bool _authReady = false;
  bool get authReady => _authReady;
  bool get isAuthenticated => _token != null;

  AuthViewModel();

  Future<void> loadToken() async {
    await SecureTokenStorage.instance.migrateLegacyTokenIfNeeded();
    _token = await SecureTokenStorage.instance.getToken();
    final prefs = await SharedPreferences.getInstance();
    if (_token != null) {
      _userId = prefs.getString('user_id');
      _userName = prefs.getString('user_name') ?? "Người dùng";
      _username = prefs.getString('user_username');
      _avatarUrl = prefs.getString('user_avatar');
      _avatarCacheVersion = prefs.getInt('user_avatar_cache_v') ?? 0;
      _email = prefs.getString('user_email');
      _phone = prefs.getString('user_phone');
      _gender = prefs.getString('user_gender');
      _birthDate = prefs.getString('user_birth_date');
      _profileCompleted = prefs.getBool('user_profile_completed') ?? false;
      _currentStreak = prefs.getInt('user_current_streak') ?? 0;
      _longestStreak = prefs.getInt('user_longest_streak') ?? 0;
      _totalSubmittedExercises = prefs.getInt('user_total_submitted_exercises') ?? 0;
      _totalListeningExercises = prefs.getInt('user_total_listening_exercises') ?? 0;
      _accuracyScore = prefs.getDouble('user_accuracy_score') ?? 0;
      _usesGoogleAuth = prefs.getBool('user_uses_google_auth') ?? false;
      _roles = prefs.getStringList('user_roles') ?? [];
    } else {
      _profileHydrated = true;
    }
    notifyListeners();
  }

  String? _formatAvatarUrl(dynamic raw) {
    if (raw == null) return null;
    final String value = raw.toString().trim();
    if (value.isEmpty) return null;
    if (value.startsWith('http://') || value.startsWith('https://')) {
      return value;
    }
    return '${ApiService.baseUrl.replaceAll('/api', '')}/storage/$value';
  }

  Future<void> _saveAuthData(
    Map<String, dynamic> userData,
    String token, {
    bool bustAvatarCache = false,
  }) async {
    final prefs = await SharedPreferences.getInstance();
    final name = userData['name'] ?? userData['full_name'] ?? "Người dùng";
    final id = userData['id']?.toString() ?? "";
    await SecureTokenStorage.instance.setToken(token);
    await prefs.setString('user_id', id);
    await prefs.setString('user_name', name);
    if (userData['username'] != null) {
      await prefs.setString('user_username', userData['username'].toString());
    }
    if (userData['avatar_url'] != null) {
      final formatted = _formatAvatarUrl(userData['avatar_url']);
      if (formatted != null) {
        await prefs.setString('user_avatar', formatted);
        if (bustAvatarCache || formatted != _avatarUrl) {
          _avatarCacheVersion = DateTime.now().millisecondsSinceEpoch;
          await prefs.setInt('user_avatar_cache_v', _avatarCacheVersion);
        }
      }
    }
    if (userData['email'] != null) await prefs.setString('user_email', userData['email']);
    if (userData['phone'] != null) await prefs.setString('user_phone', userData['phone']);
    if (userData['gender'] != null) {
      await prefs.setString(
        'user_gender',
        ProfileFormatters.normalizeGenderForDisplay(userData['gender']?.toString()),
      );
    }
    if (userData['birth_date'] != null) {
      await prefs.setString(
        'user_birth_date',
        ProfileFormatters.formatBirthDateForDisplay(userData['birth_date']?.toString()) ?? '',
      );
    }
    await prefs.setBool('user_profile_completed', userData['profile_completed'] ?? false);
    if (userData['current_streak'] != null) await prefs.setInt('user_current_streak', userData['current_streak']);
    if (userData['longest_streak'] != null) await prefs.setInt('user_longest_streak', userData['longest_streak']);
    if (userData['total_submitted_exercises'] != null) await prefs.setInt('user_total_submitted_exercises', userData['total_submitted_exercises']);
    if (userData['total_listening_exercises'] != null) await prefs.setInt('user_total_listening_exercises', userData['total_listening_exercises']);
    if (userData['accuracy_score'] != null) await prefs.setDouble('user_accuracy_score', (userData['accuracy_score'] as num).toDouble());
    if (userData['uses_google_auth'] != null) {
      await prefs.setBool('user_uses_google_auth', userData['uses_google_auth'] == true);
    }
    
    List<String> userRoles = [];
    if (userData['roles'] != null && userData['roles'] is Iterable) {
      userRoles = List<String>.from(userData['roles']);
    }
    await prefs.setStringList('user_roles', userRoles);
    _roles = userRoles;
    
    _token = token;
    _userId = id;
    _userName = name;
    _username = userData['username']?.toString();
    _avatarUrl = _formatAvatarUrl(userData['avatar_url']);
    _email = userData['email'];
    _phone = userData['phone'];
    _gender = ProfileFormatters.normalizeGenderForDisplay(userData['gender']?.toString());
    _birthDate = ProfileFormatters.formatBirthDateForDisplay(userData['birth_date']?.toString());
    _profileCompleted = userData['profile_completed'] ?? false;
    _currentStreak = userData['current_streak'] ?? 0;
    _longestStreak = userData['longest_streak'] ?? 0;
    _totalSubmittedExercises = userData['total_submitted_exercises'] ?? 0;
    _totalListeningExercises = userData['total_listening_exercises'] ?? 0;
    _accuracyScore = (userData['accuracy_score'] as num?)?.toDouble() ?? 0;
    _usesGoogleAuth = userData['uses_google_auth'] == true;
    notifyListeners();
  }

  Future<void> _completeAuthFromResponse(Map<String, dynamic> data) async {
    final user = data['user'];
    final token = data['token']?.toString();
    if (user is Map && token != null && token.isNotEmpty) {
      await _saveAuthData(Map<String, dynamic>.from(user), token);
    }
  }

  Future<bool> checkUsernameAvailable(String username) async {
    final trimmed = username.trim();
    const paths = ['/auth/check-username', '/check-username'];

    Object? lastError;
    for (final path in paths) {
      try {
        final response = await _apiService.get(
          path,
          queryParameters: {'username': trimmed},
          timeout: const Duration(seconds: 15),
          authenticated: false,
        );
        final payload = response['data'] ?? response;
        return payload['available'] == true;
      } catch (e) {
        lastError = e;
        final message = e.toString();
        if (message.contains('404') || message.contains('not found')) {
          continue;
        }
        rethrow;
      }
    }

    throw lastError ?? Exception('Không kiểm tra được username.');
  }

  Future<void> setUsername(String username) async {
    _setLoading(true);
    try {
      final response = await _apiService.post('/auth/set-username', {
        'username': username.trim(),
      });
      final data = response['data'] ?? response;
      final userData = data['user'];
      if (userData is Map && _token != null) {
        await _saveAuthData(Map<String, dynamic>.from(userData), _token!);
      }
    } finally {
      _setLoading(false);
    }
  }

  Future<void> login(String email, String password) async {
    _setLoading(true);
    try {
      final response = await _apiService.post(
        '/auth/login',
        {
          'email': email,
          'password': password,
        },
        authenticated: false,
        sessionExpiredOn401: false,
      );
      final data = response['data'] ?? response;
      _isNewUser = data['is_new_user'] == true;
      await _completeAuthFromResponse(Map<String, dynamic>.from(data));
      unawaited(fetchProfile(logoutOnUnauthorized: false));
      unawaited(
        PushNotificationService.instance.syncAfterLogin().catchError((Object e) {
          debugPrint('[AuthVM] Push sync skipped: $e');
        }),
      );
    } finally {
      _setLoading(false);
    }
  }

  Future<void> googleLogin() async {
    if (_googleLoginInProgress || _isLoading) return;
    _googleLoginInProgress = true;
    _setLoading(true);
    try {
      await _googleSignIn.signOut();
      final GoogleSignInAccount? googleUser = await _googleSignIn.signIn();
      if (googleUser == null) {
        return;
      }

      final GoogleSignInAuthentication googleAuth = await googleUser.authentication;
      final String? idToken = googleAuth.idToken;

      if (idToken == null) {
        throw Exception('Không lấy được ID Token từ Google. Thử đăng nhập email/mật khẩu.');
      }

      final response = await _apiService.post(
        '/auth/google-login',
        {
          'id_token': idToken,
        },
        authenticated: false,
        sessionExpiredOn401: false,
      );

      final data = response['data'] ?? response;
      _isNewUser = data['is_new_user'] == true;
      await _completeAuthFromResponse(Map<String, dynamic>.from(data));
      unawaited(fetchProfile(logoutOnUnauthorized: false));
      unawaited(
        PushNotificationService.instance.syncAfterLogin().catchError((Object e) {
          debugPrint('[AuthVM] Push sync skipped: $e');
        }),
      );
    } finally {
      _googleLoginInProgress = false;
      _setLoading(false);
    }
  }

  Future<void> sendOtpRegister(
    String email,
    String fullName,
    String password,
    String passwordConfirmation, {
    String? username,
  }) async {
    _setLoading(true);
    try {
      await _apiService.post(
        '/auth/register/send-otp',
        {
          'email': email,
          'full_name': fullName,
          'password': password,
          'password_confirmation': passwordConfirmation,
          if (username != null && username.trim().isNotEmpty) 'username': username.trim(),
        },
        authenticated: false,
        sessionExpiredOn401: false,
      );
    } finally {
      _setLoading(false);
    }
  }

  Future<void> verifyRegister(String email, String otp) async {
    _setLoading(true);
    try {
      final response = await _apiService.post(
        '/auth/register/verify-otp',
        {
          'email': email,
          'otp': otp,
        },
        authenticated: false,
        sessionExpiredOn401: false,
      );
      final data = response['data'] ?? response;
      _isNewUser = data['is_new_user'] == true;
      await _completeAuthFromResponse(Map<String, dynamic>.from(data));
      unawaited(fetchProfile(logoutOnUnauthorized: false));
      unawaited(
        PushNotificationService.instance.syncAfterLogin().catchError((Object e) {
          debugPrint('[AuthVM] Push sync skipped: $e');
        }),
      );
    } finally {
      _setLoading(false);
    }
  }

  Future<void> sendOtpForgot(String email) async {
    _setLoading(true);
    try {
      await _apiService.post(
        '/auth/forgot/send-otp',
        {
          'email': email,
        },
        authenticated: false,
        sessionExpiredOn401: false,
      );
    } finally {
      _setLoading(false);
    }
  }

  Future<String> verifyOtpForgot(String email, String otp) async {
    _setLoading(true);
    try {
      final response = await _apiService.post(
        '/auth/forgot/verify-otp',
        {
          'email': email,
          'otp': otp,
        },
        authenticated: false,
        sessionExpiredOn401: false,
      );
      return response['reset_token'];
    } finally {
      _setLoading(false);
    }
  }

  Future<void> resetPassword(String email, String resetToken, String password, String passwordConfirmation) async {
    _setLoading(true);
    try {
      await _apiService.post(
        '/auth/forgot/reset',
        {
          'email': email,
          'reset_token': resetToken,
          'new_password': password,
          'new_password_confirmation': passwordConfirmation,
        },
        authenticated: false,
        sessionExpiredOn401: false,
      );
    } finally {
      _setLoading(false);
    }
  }

  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
    required String newPasswordConfirmation,
  }) async {
    _setLoading(true);
    try {
      await _apiService.put('/auth/me/password', {
        'current_password': currentPassword,
        'password': newPassword,
        'password_confirmation': newPasswordConfirmation,
      });
    } finally {
      _setLoading(false);
    }
  }

  Future<String?> obtainGoogleIdTokenForReauth() async {
    final GoogleSignInAccount? googleUser = await _googleSignIn.signIn();
    if (googleUser == null) {
      return null;
    }

    final GoogleSignInAuthentication googleAuth = await googleUser.authentication;
    return googleAuth.idToken;
  }

  Future<void> deleteAccount({
    String? currentPassword,
    String? googleIdToken,
  }) async {
    _setLoading(true);
    try {
      await _apiService.delete('/auth/me/account', body: {
        if (currentPassword != null) 'current_password': currentPassword,
        if (googleIdToken != null) 'google_id_token': googleIdToken,
      });
      await _clearStoredSession(keepGoogleSignedOut: true);
    } finally {
      _setLoading(false);
    }
  }

  Future<void> _clearStoredSession({bool keepGoogleSignedOut = false}) async {
    final prefs = await SharedPreferences.getInstance();
    await SecureTokenStorage.instance.deleteToken();
    await prefs.remove('user_id');
    await prefs.remove('user_name');
    await prefs.remove('user_username');
    await prefs.remove('user_avatar');
    await prefs.remove('user_avatar_cache_v');
    await prefs.remove('user_email');
    await prefs.remove('user_phone');
    await prefs.remove('user_gender');
    await prefs.remove('user_birth_date');
    await prefs.remove('user_profile_completed');
    await prefs.remove('user_current_streak');
    await prefs.remove('user_longest_streak');
    await prefs.remove('user_total_submitted_exercises');
    await prefs.remove('user_total_listening_exercises');
    await prefs.remove('user_accuracy_score');
    await prefs.remove('user_roles');
    await prefs.remove('user_uses_google_auth');
    _token = null;
    _userId = null;
    _userName = "Người dùng";
    _username = null;
    _avatarUrl = null;
    _avatarCacheVersion = 0;
    _email = null;
    _phone = null;
    _gender = null;
    _birthDate = null;
    _profileCompleted = false;
    _currentStreak = 0;
    _longestStreak = 0;
    _totalSubmittedExercises = 0;
    _totalListeningExercises = 0;
    _accuracyScore = 0;
    _usesGoogleAuth = false;
    _roles = [];
    _profileHydrated = true;
    if (keepGoogleSignedOut) {
      try {
        await _googleSignIn.signOut();
      } catch (_) {}
    }
    notifyListeners();
  }

  Future<void> updateProfile({
    String? fullName,
    String? username,
    String? phone,
    String? birthDate,
    String? gender,
    File? avatarFile,
  }) async {
    _setLoading(true);
    try {
      final Map<String, String> fields = {};
      if (fullName != null) fields['full_name'] = fullName;
      if (username != null) fields['username'] = username;
      if (phone != null) fields['phone'] = phone;
      if (birthDate != null) fields['birth_date'] = birthDate;
      if (gender != null) fields['gender'] = gender;

      final response = await _apiService.postMultipart(
        '/user/profile',
        fields,
        imageFile: avatarFile,
      );

      final rawUser = response['user'] ?? response['data'];
      if (rawUser is! Map) {
        throw Exception('Không nhận được dữ liệu người dùng từ máy chủ');
      }

      await _saveAuthData(
        Map<String, dynamic>.from(rawUser),
        _token!,
        bustAvatarCache: avatarFile != null,
      );
    } finally {
      _setLoading(false);
    }
  }

  Future<void> logout() async {
    _setLoading(true);
    try {
      if (_token != null) {
        await PushNotificationService.instance.unregisterToken();
        await _apiService.post('/auth/logout', {});
      }
    } catch (e) {

    } finally {
      await _clearStoredSession(keepGoogleSignedOut: true);
      _setLoading(false);
    }
  }

  void _setLoading(bool value) {
    _isLoading = value;
    notifyListeners();
  }

  Future<void> initializeAuthState() async {
    try {
      await loadToken();
      if (_token != null) {
        await fetchProfile(logoutOnUnauthorized: true);
      }
    } finally {
      _profileHydrated = true;
      _authReady = true;
      notifyListeners();
    }

    if (isAuthenticated) {
      unawaited(
        ApiService.resolveActiveHost().then((_) {
          return PushNotificationService.instance.syncAfterLogin();
        }).catchError((Object e) {
          debugPrint('[AuthVM] Push sync skipped: $e');
        }),
      );
    }
  }

  void clearIsNewUser() {
    _isNewUser = false;
    notifyListeners();
  }

  Future<void> fetchProfile({bool logoutOnUnauthorized = true}) async {
    if (_token == null) return;
    try {
      final response = await _apiService.get(
        '/auth/me',
        timeout: const Duration(seconds: 20),
      );
      final userData = response['user'] ?? response['data'] ?? response;
      if (userData is Map) {
        final name = userData['name'] ?? userData['full_name'] ?? "Người dùng";
        final id = userData['id']?.toString() ?? "";
        _userId = id;
        _userName = name;
        _username = userData['username']?.toString();
        _email = userData['email'];
        _phone = userData['phone'];
        _gender = ProfileFormatters.normalizeGenderForDisplay(userData['gender']?.toString());
        _birthDate = ProfileFormatters.formatBirthDateForDisplay(userData['birth_date']?.toString());
        _profileCompleted = userData['profile_completed'] ?? false;
        _currentStreak = userData['current_streak'] ?? 0;
        _longestStreak = userData['longest_streak'] ?? 0;
        _totalSubmittedExercises = userData['total_submitted_exercises'] ?? 0;
        _totalListeningExercises = userData['total_listening_exercises'] ?? 0;
        _accuracyScore = (userData['accuracy_score'] as num?)?.toDouble() ?? 0;

        List<String> userRoles = [];
        if (userData['roles'] != null) {
          userRoles = List<String>.from(userData['roles']);
        }
        _roles = userRoles;
        _usesGoogleAuth = userData['uses_google_auth'] == true;

        _avatarUrl = _formatAvatarUrl(userData['avatar_url']);

        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('user_id', id);
        await prefs.setString('user_name', name);
        if (_username != null) await prefs.setString('user_username', _username!);
        if (_avatarUrl != null) await prefs.setString('user_avatar', _avatarUrl!);
        if (userData['email'] != null) await prefs.setString('user_email', userData['email']);
        if (userData['phone'] != null) await prefs.setString('user_phone', userData['phone']);
        if (userData['gender'] != null) {
          await prefs.setString(
            'user_gender',
            ProfileFormatters.normalizeGenderForDisplay(userData['gender']?.toString()),
          );
        }
        if (userData['birth_date'] != null) {
          await prefs.setString(
            'user_birth_date',
            ProfileFormatters.formatBirthDateForDisplay(userData['birth_date']?.toString()) ?? '',
          );
        }
        await prefs.setBool('user_profile_completed', _profileCompleted);
        await prefs.setInt('user_current_streak', _currentStreak);
        await prefs.setInt('user_longest_streak', _longestStreak);
        await prefs.setInt('user_total_submitted_exercises', _totalSubmittedExercises);
        await prefs.setInt('user_total_listening_exercises', _totalListeningExercises);
        await prefs.setDouble('user_accuracy_score', _accuracyScore);
        await prefs.setBool('user_uses_google_auth', _usesGoogleAuth);
        await prefs.setStringList('user_roles', _roles);
        if (userData.containsKey('push_notifications_enabled')) {
          await prefs.setBool(
            'push_notifications_enabled',
            userData['push_notifications_enabled'] == true,
          );
        }

        notifyListeners();
        debugPrint('[AuthVM] Successfully fetched and synchronized real user profile: $name, ID: $id, Avatar: $_avatarUrl');
      }
    } catch (e) {
      debugPrint('[AuthVM] Error fetching user profile from /auth/me: $e');
      

      final errStr = e.toString().toLowerCase();
      if (logoutOnUnauthorized &&
          (errStr.contains('401') || errStr.contains('unauthorized') || errStr.contains('unauthenticated') || errStr.contains('hết hạn'))) {
        await clearSessionLocally();
      }
    }
  }

  Future<void> clearSessionLocally() async {
    debugPrint('[AuthVM] Clearing local session...');
    await _clearStoredSession();
  }
}

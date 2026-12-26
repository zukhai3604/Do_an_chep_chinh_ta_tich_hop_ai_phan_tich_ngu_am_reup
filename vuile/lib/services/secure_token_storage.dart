import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';


class SecureTokenStorage {
  SecureTokenStorage._();

  static final SecureTokenStorage instance = SecureTokenStorage._();

  static const _tokenKey = 'auth_token';
  static const _migratedKey = 'auth_token_migrated_to_secure';
  static const _fallbackKey = 'auth_token_use_prefs_fallback';

  static const _storage = FlutterSecureStorage(
    aOptions: AndroidOptions(
      encryptedSharedPreferences: true,
      resetOnError: true,
    ),
  );

  bool? _secureAvailable;

  bool _isPluginMissing(Object error) {
    if (error is MissingPluginException) return true;
    if (error is PlatformException &&
        error.message?.contains('No implementation found') == true) {
      return true;
    }
    return false;
  }

  Future<bool> _useSecureStorage() async {
    if (_secureAvailable != null) {
      return _secureAvailable!;
    }

    final prefs = await SharedPreferences.getInstance();
    if (prefs.getBool(_fallbackKey) == true) {
      _secureAvailable = false;
      return false;
    }

    try {
      await _storage.read(key: _tokenKey);
      _secureAvailable = true;
      return true;
    } catch (e) {
      if (_isPluginMissing(e)) {
        debugPrint('[SecureTokenStorage] Plugin unavailable — using SharedPreferences');
      } else {
        debugPrint('[SecureTokenStorage] Secure storage read failed: $e');
      }
      _secureAvailable = false;
      await prefs.setBool(_fallbackKey, true);
      return false;
    }
  }

  Future<void> _disableSecureStorage() async {
    _secureAvailable = false;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_fallbackKey, true);
  }

  Future<void> migrateLegacyTokenIfNeeded() async {
    final prefs = await SharedPreferences.getInstance();
    if (prefs.getBool(_migratedKey) == true) {
      return;
    }

    final legacyToken = prefs.getString(_tokenKey);
    if (legacyToken != null &&
        legacyToken.isNotEmpty &&
        await _useSecureStorage()) {
      try {
        await _storage.write(key: _tokenKey, value: legacyToken);
        await prefs.remove(_tokenKey);
      } catch (e) {
        await _disableSecureStorage();
      }
    }

    await prefs.setBool(_migratedKey, true);
  }

  Future<String?> getToken() async {
    await migrateLegacyTokenIfNeeded();

    if (await _useSecureStorage()) {
      try {
        final token = await _storage.read(key: _tokenKey);
        if (token != null && token.isNotEmpty) {
          return token;
        }
      } catch (e) {
        await _disableSecureStorage();
      }
    }

    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(_tokenKey);
  }

  Future<bool> hasToken() async {
    final token = await getToken();
    return token != null && token.isNotEmpty;
  }

  Future<void> setToken(String token) async {
    await migrateLegacyTokenIfNeeded();

    if (await _useSecureStorage()) {
      try {
        await _storage.write(key: _tokenKey, value: token);
        final prefs = await SharedPreferences.getInstance();
        await prefs.remove(_tokenKey);
        return;
      } catch (e) {
        await _disableSecureStorage();
      }
    }

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_tokenKey, token);
  }

  Future<void> deleteToken() async {
    if (await _useSecureStorage()) {
      try {
        await _storage.delete(key: _tokenKey);
      } catch (e) {
        await _disableSecureStorage();
      }
    }

    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
  }
}

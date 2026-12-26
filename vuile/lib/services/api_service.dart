import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

import '../core/constants/api_config.dart';
import 'secure_token_storage.dart';

class ApiService {
  static String _resolvedApiBase = ApiConfig.defaultLocalApiBase;
  static bool _isHealthy = true;


  static VoidCallback? onSessionExpired;

  static String get baseUrl => _resolvedApiBase;


  static String get apiHostLabel {
    try {
      return Uri.parse(_resolvedApiBase).host;
    } catch (_) {
      return _resolvedApiBase;
    }
  }

  static bool get isHealthy => _isHealthy;

  static void _markReachable() {
    _isHealthy = true;
  }

  static Future<void> resolveActiveHost() async {
    try {
      await _resolveActiveHostInner().timeout(const Duration(seconds: 4));
    } on TimeoutException {
      _resolvedApiBase = kDebugMode && !ApiConfig.useProductionApi
          ? ApiConfig.defaultLocalApiBase
          : ApiConfig.productionApiBase;
      debugPrint('[Network] Resolver timed out — using $_resolvedApiBase');
    }
  }

  static Future<void> _resolveActiveHostInner() async {
    if (ApiConfig.envOverride.isNotEmpty) {
      _resolvedApiBase = ApiConfig.normalizeApiBase(ApiConfig.envOverride);
      _isHealthy = true;
      debugPrint('[Network] Using API_BASE_URL from dart-define: $_resolvedApiBase');
      return;
    }

    if (kIsWeb) {
      _resolvedApiBase = ApiConfig.defaultLocalApiBase;
      _isHealthy = true;
      return;
    }


    if (kDebugMode && !ApiConfig.useProductionApi) {
      final localDefault = ApiConfig.defaultLocalApiBase;
      if (await _probeApiBase(localDefault)) {
        _resolvedApiBase = localDefault;
        _isHealthy = true;
        debugPrint('[Network] Using local Laradock API: $_resolvedApiBase');
        return;
      }


      if (!kIsWeb && Platform.isAndroid) {
        for (final host in ApiConfig.localCandidateHosts) {
          if (host == '10.0.2.2' || host == 'localhost' || host == '127.0.0.1') {
            continue;
          }
          final lanBase = ApiConfig.normalizeApiBase('http://$host:${ApiConfig.localDevPort}');
          if (await _probeApiBase(lanBase)) {
            _resolvedApiBase = lanBase;
            _isHealthy = true;
            debugPrint('[Network] Emulator using host LAN API: $_resolvedApiBase');
            return;
          }
        }
      }

      final lanBase = await _scanLocalHosts();
      if (lanBase != null) {
        _resolvedApiBase = lanBase;
        _isHealthy = true;
        debugPrint('[Network] Using scanned local API: $_resolvedApiBase');
        return;
      }

      _resolvedApiBase = localDefault;
      _isHealthy = false;
      debugPrint('[Network] Local API not reachable — defaulting to $_resolvedApiBase');
      return;
    }


    if (await _probeApiBase(ApiConfig.productionApiBase)) {
      _resolvedApiBase = ApiConfig.productionApiBase;
      _isHealthy = true;
      debugPrint('[Network] Using production API: $_resolvedApiBase');
      return;
    }

    debugPrint('[Network] Production offline, scanning LAN...');
    final lanBase = await _scanLocalHosts();
    if (lanBase != null) {
      _resolvedApiBase = lanBase;
      _isHealthy = true;
      debugPrint('[Network] Using LAN API: $_resolvedApiBase');
      return;
    }

    _resolvedApiBase = ApiConfig.productionApiBase;
    _isHealthy = false;
    debugPrint('[Network] No API reachable. Defaulting to $_resolvedApiBase (offline)');
  }

  static Future<bool> _probeApiBase(String apiBase) async {
    try {
      final url = Uri.parse('$apiBase/audios');
      final timeout = (!kIsWeb && Platform.isAndroid)
          ? const Duration(seconds: 8)
          : const Duration(seconds: 3);
      final response = await http.get(url).timeout(timeout);
      return response.statusCode >= 200 && response.statusCode < 500;
    } catch (_) {
      return false;
    }
  }

  static Future<String?> _scanLocalHosts() async {
    final completer = Completer<String?>();
    var found = false;
    var completedCount = 0;
    final total = ApiConfig.localCandidateHosts.length * ApiConfig.localCandidatePorts.length;

    for (final host in ApiConfig.localCandidateHosts) {
      for (final port in ApiConfig.localCandidatePorts) {
        final apiBase = 'http://$host:$port/api';
        http.get(Uri.parse('$apiBase/audios')).timeout(const Duration(milliseconds: 1500)).then((response) {
          if (!found && response.statusCode >= 200 && response.statusCode < 500) {
            found = true;
            if (!completer.isCompleted) completer.complete(apiBase);
          }
        }).catchError((_) {}).whenComplete(() {
          completedCount++;
          if (completedCount >= total && !found && !completer.isCompleted) {
            completer.complete(null);
          }
        });
      }
    }

    return completer.future.timeout(
      const Duration(milliseconds: 2500),
      onTimeout: () => null,
    );
  }

  static const Duration _timeout = Duration(seconds: 120);

  String _getTimeZoneHeaderValue() {
    final duration = DateTime.now().timeZoneOffset;
    final hours = duration.inHours.abs().toString().padLeft(2, '0');
    final minutes = (duration.inMinutes.abs() % 60).toString().padLeft(2, '0');
    final sign = duration.isNegative ? '-' : '+';
    return '$sign$hours:$minutes';
  }

  Future<Map<String, String>> _getHeaders({bool authenticated = true}) async {
    final token = authenticated ? await SecureTokenStorage.instance.getToken() : null;

    return {
      'Content-Type': 'application/json; charset=UTF-8',
      'Accept': 'application/json',
      'Accept-Encoding': 'identity',
      'X-Timezone': _getTimeZoneHeaderValue(),
      if (authenticated && token != null) 'Authorization': 'Bearer $token',
    };
  }

  dynamic _decodeResponse(
    http.Response response, {
    bool authenticated = true,
    bool sessionExpiredOn401 = true,
  }) {
    if (response.statusCode == 401 && authenticated && sessionExpiredOn401) {
      onSessionExpired?.call();
      throw Exception('Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.');
    }

    if (response.body.isEmpty) {
      if (response.statusCode >= 200 && response.statusCode < 300) {
        return {'status': 'success'};
      }
      throw Exception('Phản hồi server trống (${response.statusCode})');
    }

    try {
      return jsonDecode(response.body);
    } on FormatException {
      throw Exception('Phản hồi server không hợp lệ (${response.statusCode})');
    }
  }

  void _throwIfError(dynamic data, int statusCode) {
    if (statusCode >= 200 && statusCode < 300) return;
    if (data is Map) {
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) {
          throw Exception(first.first.toString());
        }
      }
    }
    final message = data is Map ? data['message']?.toString() : null;
    throw Exception(message ?? 'Lỗi server: $statusCode');
  }

  String _connectionError(String detail) {
    final status = _isHealthy ? '' : ' (máy chủ offline)';
    return '❌ $detail — $apiHostLabel$status';
  }

  Future<dynamic> post(
    String endpoint,
    Map<String, dynamic> body, {
    bool authenticated = true,
    bool sessionExpiredOn401 = true,
  }) async {
    final url = Uri.parse('$baseUrl$endpoint');
    final headers = await _getHeaders(authenticated: authenticated);

    debugPrint('[API] POST $url');

    try {
      final response = await http
          .post(url, headers: headers, body: jsonEncode(body))
          .timeout(_timeout);

      debugPrint('[API] Response Status: ${response.statusCode}');

      final data = _decodeResponse(
        response,
        authenticated: authenticated,
        sessionExpiredOn401: sessionExpiredOn401,
      );
      if (response.statusCode >= 200 && response.statusCode < 300) {
        _markReachable();
      }
      _throwIfError(data, response.statusCode);
      return data;
    } on SocketException {
      throw Exception(_connectionError('Không kết nối được tới máy chủ'));
    } on TimeoutException {
      throw Exception(_connectionError('Kết nối quá hạn ${_timeout.inSeconds}s'));
    } on http.ClientException catch (e) {
      throw Exception('❌ Lỗi mạng: ${e.message}');
    }
  }

  Future<dynamic> put(
    String endpoint,
    Map<String, dynamic> body, {
    bool authenticated = true,
    bool sessionExpiredOn401 = true,
  }) async {
    final url = Uri.parse('$baseUrl$endpoint');
    final headers = await _getHeaders(authenticated: authenticated);

    debugPrint('[API] PUT $url');

    try {
      final response = await http
          .put(url, headers: headers, body: jsonEncode(body))
          .timeout(_timeout);

      debugPrint('[API] Response Status: ${response.statusCode}');

      final data = _decodeResponse(
        response,
        authenticated: authenticated,
        sessionExpiredOn401: sessionExpiredOn401,
      );
      _throwIfError(data, response.statusCode);
      return data;
    } on SocketException {
      throw Exception(_connectionError('Không kết nối được tới máy chủ'));
    } on TimeoutException {
      throw Exception(_connectionError('Kết nối quá hạn ${_timeout.inSeconds}s'));
    } on http.ClientException catch (e) {
      throw Exception('❌ Lỗi mạng: ${e.message}');
    }
  }

  Future<dynamic> delete(
    String endpoint, {
    Map<String, dynamic>? body,
    bool authenticated = true,
    bool sessionExpiredOn401 = true,
  }) async {
    final url = Uri.parse('$baseUrl$endpoint');
    final headers = await _getHeaders(authenticated: authenticated);

    debugPrint('[API] DELETE $url');

    try {
      final response = await http
          .delete(
            url,
            headers: headers,
            body: body != null ? jsonEncode(body) : null,
          )
          .timeout(_timeout);

      debugPrint('[API] Response Status: ${response.statusCode}');

      if (response.body.isEmpty) {
        if (response.statusCode >= 200 && response.statusCode < 300) {
          return {'status': 'success'};
        }
        throw Exception('Lỗi server: ${response.statusCode}');
      }

      final data = _decodeResponse(
        response,
        authenticated: authenticated,
        sessionExpiredOn401: sessionExpiredOn401,
      );
      _throwIfError(data, response.statusCode);
      return data;
    } on SocketException {
      throw Exception(_connectionError('Không kết nối được tới máy chủ'));
    } on TimeoutException {
      throw Exception(_connectionError('Kết nối quá hạn ${_timeout.inSeconds}s'));
    } on http.ClientException catch (e) {
      throw Exception('❌ Lỗi mạng: ${e.message}');
    }
  }

  Future<dynamic> get(
    String endpoint, {
    Duration? timeout,
    Map<String, String>? queryParameters,
    bool authenticated = true,
  }) async {
    var url = Uri.parse('$baseUrl$endpoint');
    if (queryParameters != null && queryParameters.isNotEmpty) {
      url = url.replace(queryParameters: queryParameters);
    }
    final headers = await _getHeaders(authenticated: authenticated);
    final effectiveTimeout = timeout ?? _timeout;
    try {
      debugPrint('[API] GET $url');
      final response = await http.get(url, headers: headers).timeout(effectiveTimeout);
      debugPrint('[API] Response Status: ${response.statusCode}');
      if (response.statusCode >= 200 && response.statusCode < 300) {
        _markReachable();
      }
      final data = _decodeResponse(response, authenticated: authenticated);
      _throwIfError(data, response.statusCode);
      return data;
    } on SocketException {
      throw Exception(_connectionError('Máy chủ không phản hồi'));
    } on TimeoutException {
      throw Exception(_connectionError('Timeout'));
    }
  }

  Future<dynamic> postMultipart(String endpoint, Map<String, String> fields, {File? imageFile}) async {
    final url = Uri.parse('$baseUrl$endpoint');
    final token = await SecureTokenStorage.instance.getToken();

    try {
      final request = http.MultipartRequest('POST', url);
      request.headers.addAll({
        'Accept': 'application/json',
        'Accept-Encoding': 'identity',
        'X-Timezone': _getTimeZoneHeaderValue(),
        if (token != null) 'Authorization': 'Bearer $token',
      });
      request.fields.addAll(fields);
      if (imageFile != null) {
        request.files.add(await http.MultipartFile.fromPath('avatar', imageFile.path));
      }
      final streamedResponse = await request.send().timeout(_timeout);
      final response = await http.Response.fromStream(streamedResponse);
      final data = _decodeResponse(response);
      _throwIfError(data, response.statusCode);
      return data;
    } on TimeoutException {
      throw Exception(_connectionError('Upload quá hạn'));
    }
  }

  Future<dynamic> postMultipartGeneric(
    String endpoint,
    Map<String, String> fields, {
    String? fileFieldName,
    File? file,
  }) async {
    final url = Uri.parse('$baseUrl$endpoint');
    final token = await SecureTokenStorage.instance.getToken();

    try {
      final request = http.MultipartRequest('POST', url);
      request.headers.addAll({
        'Accept': 'application/json',
        'Accept-Encoding': 'identity',
        'X-Timezone': _getTimeZoneHeaderValue(),
        if (token != null) 'Authorization': 'Bearer $token',
      });
      request.fields.addAll(fields);
      if (file != null && fileFieldName != null) {
        request.files.add(await http.MultipartFile.fromPath(fileFieldName, file.path));
      }
      final streamedResponse = await request.send().timeout(_timeout);
      final response = await http.Response.fromStream(streamedResponse);
      final data = _decodeResponse(response);
      _throwIfError(data, response.statusCode);
      return data;
    } on TimeoutException {
      throw Exception(_connectionError('Upload quá hạn'));
    }
  }

  Future<dynamic> postMultipartMultiple(
    String endpoint,
    Map<String, String> fields,
    Map<String, File?> files,
  ) async {
    final url = Uri.parse('$baseUrl$endpoint');
    final token = await SecureTokenStorage.instance.getToken();

    try {
      final request = http.MultipartRequest('POST', url);
      request.headers.addAll({
        'Accept': 'application/json',
        'Accept-Encoding': 'identity',
        'X-Timezone': _getTimeZoneHeaderValue(),
        if (token != null) 'Authorization': 'Bearer $token',
      });
      request.fields.addAll(fields);
      for (final entry in files.entries) {
        if (entry.value != null) {
          request.files.add(await http.MultipartFile.fromPath(entry.key, entry.value!.path));
        }
      }
      final streamedResponse = await request.send().timeout(const Duration(minutes: 5));
      final response = await http.Response.fromStream(streamedResponse);
      final data = _decodeResponse(response);
      _throwIfError(data, response.statusCode);
      return data;
    } on TimeoutException {
      throw Exception(_connectionError('Upload quá hạn'));
    }
  }
}

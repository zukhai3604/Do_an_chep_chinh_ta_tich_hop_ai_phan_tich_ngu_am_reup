import 'dart:io' show Platform;

import 'package:flutter/foundation.dart';


class ApiConfig {
  ApiConfig._();

  static const String productionOrigin = 'https://vuile.site';
  static const String productionApiBase = '$productionOrigin/api';


  static const String envOverride =
      String.fromEnvironment('API_BASE_URL', defaultValue: '');


  static const bool useProductionApi = bool.fromEnvironment(
    'USE_PRODUCTION_API',
    defaultValue: false,
  );


  static const String localDevPort = '8080';


  static String get defaultLocalApiBase {
    if (kIsWeb) {
      return 'http://localhost:8080/api';
    }
    if (Platform.isAndroid) {
      return 'http://10.0.2.2:8080/api';
    }
    return 'http://localhost:8080/api';
  }


  static const List<String> localCandidateHosts = [
    '10.0.2.2',
    'localhost',
    '127.0.0.1',
    '192.168.26.103',
    '192.168.1.103',
    '26.154.254.214',
  ];

  static const List<String> localCandidatePorts = ['8080', '80', '8081', '8000'];

  static String normalizeApiBase(String raw) {
    final trimmed = raw.endsWith('/') ? raw.substring(0, raw.length - 1) : raw;
    return trimmed.endsWith('/api') ? trimmed : '$trimmed/api';
  }
}

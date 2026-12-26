import 'package:flutter/material.dart';

import 'core/routes/app_router.dart';


class AppNavigator {
  static GlobalKey<NavigatorState> get key => AppRouter.navigatorKey;
}

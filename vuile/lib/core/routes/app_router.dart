import 'package:flutter/material.dart';

import '../../data/models/audio_model.dart';
import '../../views/audio_detail/audio_detail_screen.dart';
import '../../views/dictation/dictation_screen.dart';
import '../../views/home/home_screen.dart';
import '../../views/landing/landing_screen.dart';
import '../../views/listening/listening_screen.dart';
import '../../views/login/forgot_password_screen.dart';
import '../../views/login/login_screen.dart';
import '../../views/login/new_password_screen.dart';
import '../../views/login/otp_verification_screen.dart';
import '../../views/login/set_username_screen.dart';
import '../../views/login/register_screen.dart';
import '../../views/player/player_screen.dart';
import '../../views/result/result_screen.dart';


class AppRouter {
  AppRouter._();

  static final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

  static Route<T> material<T>(Widget page, {bool fullscreenDialog = false}) {
    return MaterialPageRoute<T>(
      builder: (_) => page,
      fullscreenDialog: fullscreenDialog,
    );
  }

  static Future<T?> push<T>(BuildContext context, Widget page) {
    return Navigator.of(context).push<T>(material(page));
  }

  static Future<T?> pushReplacement<T, TO>(BuildContext context, Widget page) {
    return Navigator.of(context).pushReplacement<T, TO>(material(page));
  }

  static void resetToLanding(BuildContext context) {
    Navigator.of(context).pushAndRemoveUntil(
      material(const LandingScreen()),
      (_) => false,
    );
  }

  static void resetToSetUsername(BuildContext context) {
    Navigator.of(context).pushAndRemoveUntil(
      material(const SetUsernameScreen()),
      (_) => false,
    );
  }

  static void resetToHome(BuildContext context) {
    Navigator.of(context).pushAndRemoveUntil(
      material(const HomeScreen()),
      (_) => false,
    );
  }

  static Future<void> toLanding(BuildContext context, {bool clearStack = false}) {
    if (clearStack) {
      resetToLanding(context);
      return Future.value();
    }
    return push(context, const LandingScreen());
  }

  static Future<void> toHome(BuildContext context, {bool replace = false}) {
    if (replace) {
      return pushReplacement(context, const HomeScreen());
    }
    return push(context, const HomeScreen());
  }

  static Future<void> toLogin(BuildContext context, {bool replace = false}) {
    if (replace) {
      return pushReplacement(context, const LoginScreen());
    }
    return push(context, const LoginScreen());
  }

  static Future<void> toRegister(BuildContext context) => push(context, const RegisterScreen());

  static Future<void> toForgotPassword(BuildContext context) =>
      push(context, const ForgotPasswordScreen());

  static Future<void> toOtpVerification(BuildContext context, {required String email}) {
    return push(context, OtpVerificationScreen(email: email));
  }

  static Future<void> toNewPassword(
    BuildContext context, {
    required String email,
    required String resetToken,
  }) {
    return push(
      context,
      NewPasswordScreen(email: email, resetToken: resetToken),
    );
  }

  static Future<void> toAudioDetail(BuildContext context, AudioModel audio) {
    return push(context, AudioDetailScreen(audio: audio));
  }

  static Future<void> toPlayer(BuildContext context) => push(context, const PlayerScreen());

  static Future<T?> toPlayerFromRoot<T>() => pushFromRoot(const PlayerScreen());

  static Future<void> toDictation(BuildContext context) => push(context, const DictationScreen());

  static Future<void> toListening(BuildContext context) => push(context, const ListeningScreen());

  static Future<void> toResult(BuildContext context) => push(context, const ResultScreen());


  static Future<T?> pushFromRoot<T>(Widget page) {
    return navigatorKey.currentState?.push<T>(material(page)) ?? Future.value(null);
  }
}

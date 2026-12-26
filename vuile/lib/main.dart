import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:google_fonts/google_fonts.dart';
import 'core/constants/app_colors.dart';
import 'viewmodels/auth_viewmodel.dart';
import 'viewmodels/audio_viewmodel.dart';
import 'viewmodels/explore_viewmodel.dart';
import 'viewmodels/library_viewmodel.dart';
import 'viewmodels/playback_viewmodel.dart';
import 'viewmodels/dictation_viewmodel.dart';
import 'viewmodels/comment_viewmodel.dart';
import 'viewmodels/notification_viewmodel.dart';
import 'viewmodels/suggestion_viewmodel.dart';
import 'viewmodels/playlist_detail_viewmodel.dart';
import 'views/landing/landing_screen.dart';
import 'services/api_service.dart';
import 'widgets/global_mini_player.dart';
import 'widgets/app_bootstrap.dart';
import 'core/routes/app_router.dart';
import 'viewmodels/public_profile_viewmodel.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();


  unawaited(ApiService.resolveActiveHost());

  runApp(
    MultiProvider(
      providers: [
        ChangeNotifierProvider(create: (_) => AuthViewModel()..initializeAuthState()),
        ChangeNotifierProvider(create: (_) => LibraryViewModel()),
        ChangeNotifierProvider(create: (_) => PlaybackViewModel()),
        ChangeNotifierProvider(create: (_) => AudioViewModel()),
        ChangeNotifierProvider(create: (_) => ExploreViewModel()),
        ChangeNotifierProvider(create: (_) => DictationViewModel()),
        ChangeNotifierProvider(create: (_) => CommentViewModel()),
        ChangeNotifierProvider(create: (_) => NotificationViewModel()),
        ChangeNotifierProvider(create: (_) => SuggestionViewModel()),
        ChangeNotifierProvider(create: (_) => PublicProfileViewModel()),
        ChangeNotifierProvider(create: (_) => PlaylistDetailViewModel()),
      ],
      child: AppBootstrap(child: const VuileApp()),
    ),
  );
}

class VuileApp extends StatelessWidget {
  const VuileApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      navigatorKey: AppRouter.navigatorKey,
      title: 'VUILE',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        useMaterial3: true,
        scaffoldBackgroundColor: AppColors.background,
        primaryColor: AppColors.primary,
        hintColor: AppColors.textSecondary,
        textTheme: GoogleFonts.interTextTheme(Theme.of(context).textTheme).copyWith(
          titleLarge: GoogleFonts.inter(color: AppColors.textPrimary, fontWeight: FontWeight.bold),
          bodyLarge: GoogleFonts.inter(color: AppColors.textPrimary),
          bodyMedium: GoogleFonts.inter(color: AppColors.textPrimary),
        ),
        appBarTheme: const AppBarTheme(
          backgroundColor: AppColors.primary,
          foregroundColor: AppColors.white,
          elevation: 0,
        ),
        colorScheme: ColorScheme.fromSeed(
          seedColor: AppColors.primary,
          primary: AppColors.primary,
          secondary: AppColors.accent,
          surface: AppColors.card,
          onSurface: AppColors.textPrimary,
          background: AppColors.background,
        ),
        elevatedButtonTheme: ElevatedButtonThemeData(
          style: ElevatedButton.styleFrom(
            backgroundColor: AppColors.primary,
            foregroundColor: AppColors.white,
            shape: const RoundedRectangleBorder(
              borderRadius: BorderRadius.all(Radius.circular(16.0)),
            ),
            padding: const EdgeInsets.symmetric(horizontal: 24.0, vertical: 14.0),
            textStyle: GoogleFonts.inter(
              fontWeight: FontWeight.w600,
              fontSize: 14.0,
            ),
          ),
        ),
        filledButtonTheme: FilledButtonThemeData(
          style: FilledButton.styleFrom(
            backgroundColor: AppColors.primary,
            foregroundColor: AppColors.white,
            shape: const RoundedRectangleBorder(
              borderRadius: BorderRadius.all(Radius.circular(16.0)),
            ),
            padding: const EdgeInsets.symmetric(horizontal: 24.0, vertical: 14.0),
            textStyle: GoogleFonts.inter(
              fontWeight: FontWeight.w600,
              fontSize: 14.0,
            ),
          ),
        ),
        textButtonTheme: TextButtonThemeData(
          style: TextButton.styleFrom(
            foregroundColor: AppColors.primary,
            textStyle: GoogleFonts.inter(
              fontWeight: FontWeight.w600,
              fontSize: 14.0,
            ),
          ),
        ),
        dialogTheme: DialogThemeData(
          backgroundColor: AppColors.background,
          surfaceTintColor: Colors.transparent,
          shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.all(Radius.circular(32.0)),
          ),
          titleTextStyle: GoogleFonts.inter(
            color: AppColors.textPrimary,
            fontSize: 20.0,
            fontWeight: FontWeight.bold,
          ),
          contentTextStyle: GoogleFonts.inter(
            color: AppColors.textSecondary,
            fontSize: 14.0,
          ),
        ),
        inputDecorationTheme: InputDecorationTheme(
          fillColor: AppColors.card,
          filled: true,
          border: OutlineInputBorder(
            borderRadius: BorderRadius.circular(12),
            borderSide: BorderSide.none,
          ),
          hintStyle: const TextStyle(color: AppColors.textSecondary),
        ),
      ),

      builder: (context, child) {
        return Scaffold(
          body: Stack(
            children: [
              if (child != null) child,
              Positioned(
                bottom: 0,
                left: 0,
                right: 0,
                child: SafeArea(
                  child: GlobalMiniPlayer(),
                ),
              ),
            ],
          ),
        );
      },
      home: const LandingScreen(),
    );
  }
}

import 'package:flutter/material.dart';

import 'package:provider/provider.dart';

import 'dart:async';

import '../services/api_service.dart';

import '../viewmodels/auth_viewmodel.dart';

import '../viewmodels/audio_viewmodel.dart';

import '../viewmodels/explore_viewmodel.dart';

import '../viewmodels/library_viewmodel.dart';

import '../viewmodels/playback_viewmodel.dart';

import '../core/routes/app_router.dart';





class AppBootstrap extends StatefulWidget {

  final Widget child;



  const AppBootstrap({super.key, required this.child});



  @override

  State<AppBootstrap> createState() => _AppBootstrapState();

}



class _AppBootstrapState extends State<AppBootstrap> {

  @override

  void initState() {

    super.initState();

    ApiService.onSessionExpired = _handleSessionExpired;

  }



  @override

  void didChangeDependencies() {

    super.didChangeDependencies();

    final audioVM = context.read<AudioViewModel>();

    final libraryVM = context.read<LibraryViewModel>();

    final playbackVM = context.read<PlaybackViewModel>();



    playbackVM.attachLibrary(libraryVM);

    audioVM.attachLibrary(libraryVM);

    audioVM.attachPlayback(playbackVM);



    playbackVM.onStreakCredited = () {

      if (!mounted) return;

      unawaited(context.read<AuthViewModel>().fetchProfile());

    };



    if (context.read<AuthViewModel>().isAuthenticated) {

      unawaited(audioVM.loadSessionData());

    }

  }



  void _handleSessionExpired() {

    final navigator = AppRouter.navigatorKey.currentState;
    final ctx = AppRouter.navigatorKey.currentContext;

    if (navigator == null || ctx == null) return;

    ctx.read<AuthViewModel>().clearSessionLocally();

    final playbackVM = ctx.read<PlaybackViewModel>();

    playbackVM.stopAndClear();

    playbackVM.clearUserData();

    ctx.read<AudioViewModel>().clearUserData();

    ctx.read<ExploreViewModel>().clearUserData();

    ctx.read<LibraryViewModel>().clearUserData();



    if (!ctx.mounted) return;
    AppRouter.resetToLanding(ctx);

  }



  @override

  Widget build(BuildContext context) => widget.child;

}



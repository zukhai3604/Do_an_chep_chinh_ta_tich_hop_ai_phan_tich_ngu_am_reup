import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../core/routes/app_router.dart';
import '../data/models/audio_model.dart';
import '../viewmodels/playback_viewmodel.dart';


class AudioActions {
  static void openDetail(BuildContext context, AudioModel audio, {bool keepQueue = false}) {
    final playbackVM = context.read<PlaybackViewModel>();
    playbackVM.selectAudio(audio, autoPlay: false, keepQueue: keepQueue);
    AppRouter.toAudioDetail(context, audio);
  }

  static void play(BuildContext context, AudioModel audio, {bool keepQueue = false}) {
    final playbackVM = context.read<PlaybackViewModel>();
    playbackVM.selectAudio(audio, autoPlay: true, keepQueue: keepQueue);
    AppRouter.toPlayer(context);
  }

  static void openDetailWithQueue(
    BuildContext context,
    AudioModel audio,
    List<AudioModel> queue, {
    String? playlistId,
  }) {
    final playbackVM = context.read<PlaybackViewModel>();
    playbackVM.setPlaylistQueue(queue, playlistId: playlistId);
    playbackVM.selectAudio(audio, autoPlay: false, keepQueue: true);
    AppRouter.toAudioDetail(context, audio);
  }

  static void playWithQueue(
    BuildContext context,
    AudioModel audio,
    List<AudioModel> queue, {
    String? playlistId,
  }) {
    final playbackVM = context.read<PlaybackViewModel>();
    playbackVM.setPlaylistQueue(queue, playlistId: playlistId);
    playbackVM.selectAudio(audio, autoPlay: true, keepQueue: true);
    AppRouter.toPlayer(context);
  }
}

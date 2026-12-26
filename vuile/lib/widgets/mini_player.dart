import 'package:flutter/material.dart';
import '../widgets/thumbnail_widget.dart';
import 'package:provider/provider.dart';
import '../core/constants/app_colors.dart';
import '../viewmodels/playback_viewmodel.dart';
import '../viewmodels/library_viewmodel.dart';
import '../core/routes/app_router.dart';
import '../data/models/audio_model.dart';

class MiniPlayer extends StatelessWidget {
  const MiniPlayer({super.key});

  @override
  Widget build(BuildContext context) {
    return Selector<PlaybackViewModel, ({AudioModel? audio, bool isPlaying, bool show})>(
      selector: (_, vm) => (
        audio: vm.selectedAudio,
        isPlaying: vm.isPlaying,
        show: vm.showMiniPlayer,
      ),
      builder: (context, data, child) {
        final audio = data.audio;
        if (!data.show || audio == null) return const SizedBox.shrink();

        return GestureDetector(
          onTap: () {
            context.read<PlaybackViewModel>().disableMiniPlayer();
            AppRouter.toPlayer(context);
          },
          child: Container(
            margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
            decoration: BoxDecoration(
              color: AppColors.primary,
              borderRadius: BorderRadius.circular(24),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(0.3),
                  blurRadius: 15,
                  offset: const Offset(0, 5),
                )
              ],
            ),
            child: Row(
              children: [
                ThumbnailWidget(
                  path: audio.thumbnail,
                  width: 48,
                  height: 48,
                  borderRadius: 12,
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        audio.title,
                        style: const TextStyle(
                          color: Colors.white,
                          fontWeight: FontWeight.bold,
                          fontSize: 14,
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      Text(
                        audio.source,
                        style: const TextStyle(color: Colors.white70, fontSize: 11),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ],
                  ),
                ),
                IconButton(
                  icon: Icon(
                    context.watch<LibraryViewModel>().isFavorite(audio.id)
                        ? Icons.favorite
                        : Icons.favorite_border,
                    color: context.watch<LibraryViewModel>().isFavorite(audio.id)
                        ? Colors.red
                        : Colors.white,
                    size: 24,
                  ),
                  onPressed: () => context.read<LibraryViewModel>().toggleFavorite(
                        audio.id,
                        fallbackAudio: audio,
                      ),
                ),
                IconButton(
                  icon: Icon(
                    data.isPlaying ? Icons.pause_circle_filled : Icons.play_circle_filled,
                    color: Colors.white,
                    size: 38,
                  ),
                  onPressed: () => context.read<PlaybackViewModel>().togglePlay(),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

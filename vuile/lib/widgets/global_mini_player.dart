import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../core/constants/app_colors.dart';
import '../core/constants/app_images.dart';
import '../viewmodels/playback_viewmodel.dart';
import '../viewmodels/library_viewmodel.dart';
import '../viewmodels/auth_viewmodel.dart';
import '../core/routes/app_router.dart';

class GlobalMiniPlayer extends StatelessWidget {
  const GlobalMiniPlayer({super.key});

  @override
  Widget build(BuildContext context) {
    return Consumer3<PlaybackViewModel, LibraryViewModel, AuthViewModel>(
      builder: (context, playbackVM, libraryVM, authVM, child) {
        if (!authVM.isAuthenticated) {
          return const SizedBox.shrink();
        }

        final audio = playbackVM.selectedAudio;

        if (audio == null || !playbackVM.showMiniPlayer || playbackVM.isInDictationMode) {
          return const SizedBox.shrink();
        }

        return Container(
          width: double.infinity,
          height: 80,
          padding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
          child: Material(
            color: Colors.transparent,
            child: Container(
              decoration: BoxDecoration(
                color: AppColors.primary,
                borderRadius: BorderRadius.circular(20),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withOpacity(0.3),
                    blurRadius: 10,
                    offset: const Offset(0, 4),
                  ),
                ],
              ),
              child: Row(
                children: [
                  Expanded(
                    flex: 7,
                    child: GestureDetector(
                      behavior: HitTestBehavior.opaque,
                      onTap: () => AppRouter.toPlayerFromRoot(),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        child: Row(
                          children: [
                            ClipRRect(
                              borderRadius: BorderRadius.circular(10),
                              child: Container(
                                width: 40,
                                height: 40,
                                color: Colors.white10,
                                child: Image.asset(
                                  AppImages.logo,
                                  fit: BoxFit.contain,
                                  errorBuilder: (context, error, stackTrace) =>
                                      const Icon(Icons.music_note, color: Colors.white, size: 20),
                                ),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Column(
                                mainAxisAlignment: MainAxisAlignment.center,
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
                          ],
                        ),
                      ),
                    ),
                  ),
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      _buildControlItem(
                        icon: libraryVM.isFavorite(audio.id) ? Icons.favorite : Icons.favorite_border,
                        color: libraryVM.isFavorite(audio.id) ? Colors.red : Colors.white,
                        onTap: () => libraryVM.toggleFavorite(audio.id, fallbackAudio: audio),
                      ),
                      _buildControlItem(
                        icon: playbackVM.isPlaying ? Icons.pause_circle_filled : Icons.play_circle_filled,
                        color: Colors.white,
                        size: 32,
                        onTap: () => playbackVM.togglePlay(),
                      ),
                      _buildControlItem(
                        icon: Icons.close,
                        color: Colors.white70,
                        size: 20,
                        onTap: () => playbackVM.stopAndClear(),
                      ),
                      const SizedBox(width: 8),
                    ],
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }

  Widget _buildControlItem({
    required IconData icon,
    required VoidCallback onTap,
    Color color = Colors.white,
    double size = 24,
  }) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 12),
        child: Icon(icon, color: color, size: size),
      ),
    );
  }
}

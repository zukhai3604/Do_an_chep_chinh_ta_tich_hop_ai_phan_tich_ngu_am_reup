import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../core/constants/app_colors.dart';
import '../data/models/audio_model.dart';
import 'thumbnail_widget.dart';


class AudioListTile extends StatelessWidget {
  final AudioModel audio;
  final VoidCallback onTap;
  final VoidCallback onPlayTap;
  final VoidCallback? onMoreTap;
  final bool enableHero;

  const AudioListTile({
    super.key,
    required this.audio,
    required this.onTap,
    required this.onPlayTap,
    this.onMoreTap,
    this.enableHero = true,
  });

  static String heroTagFor(String audioId) => 'audio_cover_$audioId';

  @override
  Widget build(BuildContext context) {
    Widget cover = ThumbnailWidget(
      path: audio.thumbnail,
      width: 80,
      height: 80,
      borderRadius: 18,
      placeholderIcon: Icons.play_circle_outline,
    );

    if (enableHero) {
      cover = Hero(
        tag: heroTagFor(audio.id),
        child: Material(color: Colors.transparent, child: cover),
      );
    }

    return GestureDetector(
      onTap: onTap,
      child: Container(
        margin: const EdgeInsets.only(bottom: 16),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: AppColors.card,
          borderRadius: BorderRadius.circular(24),
        ),
        child: Row(
          children: [
            cover,
            const SizedBox(width: 16),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    audio.title,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: GoogleFonts.inter(
                      fontSize: 16,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                      height: 1.2,
                    ),
                  ),
                  if (audio.displaySubtitle.isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Text(
                      audio.displaySubtitle,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: GoogleFonts.inter(
                        fontSize: 13,
                        color: AppColors.textSecondary,
                      ),
                    ),
                  ],
                ],
              ),
            ),
            if (onMoreTap != null)
              IconButton(
                icon: const Icon(Icons.more_vert, color: AppColors.textSecondary, size: 24),
                onPressed: onMoreTap,
              ),
            Material(
              color: AppColors.primary,
              shape: const CircleBorder(),
              child: InkWell(
                onTap: onPlayTap,
                customBorder: const CircleBorder(),
                child: const Padding(
                  padding: EdgeInsets.all(8),
                  child: Icon(Icons.play_arrow_rounded, color: AppColors.white, size: 22),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

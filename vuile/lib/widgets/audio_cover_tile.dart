import 'package:flutter/material.dart';
import '../core/constants/app_colors.dart';
import '../core/constants/cover_tile_design.dart';
import '../data/models/audio_model.dart';
import 'cover_tile_image.dart';
import 'audio_list_tile.dart';


class AudioCoverTile extends StatelessWidget {
  final AudioModel audio;
  final VoidCallback onTap;
  final VoidCallback? onPlayTap;
  final double width;
  final bool showPlayButton;
  final bool showCategory;
  final bool enableHero;

  const AudioCoverTile({
    super.key,
    required this.audio,
    required this.onTap,
    this.onPlayTap,
    this.width = 132,
    this.showPlayButton = true,
    this.showCategory = true,
    this.enableHero = true,
  });

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: SizedBox(
        width: width,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Stack(
              children: [
                AspectRatio(
                  aspectRatio: 1,
                  child: _buildCoverImage(),
                ),
                if (showPlayButton && onPlayTap != null)
                  Positioned(
                    right: 8,
                    bottom: 8,
                    child: Material(
                      color: AppColors.primary,
                      shape: const CircleBorder(),
                      child: InkWell(
                        onTap: onPlayTap,
                        customBorder: const CircleBorder(),
                        child: const Padding(
                          padding: EdgeInsets.all(8),
                          child: Icon(Icons.play_arrow_rounded, color: AppColors.white, size: 20),
                        ),
                      ),
                    ),
                  ),
              ],
            ),
            const SizedBox(height: CoverTileDesign.afterCoverSpacing),
            SizedBox(
              height: CoverTileDesign.titleLineHeight,
              child: Text(
                audio.title,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: CoverTileDesign.titleStyle(),
              ),
            ),
            if (showCategory && audio.displaySubtitle.isNotEmpty)
              SizedBox(
                height: CoverTileDesign.subtitleLineHeight,
                child: Text(
                  audio.displaySubtitle,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: CoverTileDesign.subtitleStyle(),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buildCoverImage() {
    Widget cover = CoverTileImage(
      path: audio.thumbnail,
      width: width,
      height: width,
      placeholderIcon: Icons.play_circle_outline,
    );

    if (!enableHero) return cover;

    return Hero(
      tag: AudioListTile.heroTagFor(audio.id),
      child: Material(color: Colors.transparent, child: cover),
    );
  }
}

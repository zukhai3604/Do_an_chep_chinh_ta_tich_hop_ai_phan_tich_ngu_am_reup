import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import '../core/constants/app_colors.dart';
import '../data/models/audio_model.dart';
import 'audio_cover_tile.dart';
import 'explore_horizontal_shelf.dart';
import 'see_more_button.dart';

class AudioHorizontalShelf extends StatelessWidget {
  final String title;
  final List<AudioModel> audios;
  final void Function(AudioModel audio) onOpen;
  final void Function(AudioModel audio)? onPlay;
  final VoidCallback? onSeeMore;
  final double tileWidth;
  final double shelfHeight;
  final EdgeInsetsGeometry headerPadding;
  final EdgeInsetsGeometry shelfPadding;
  final bool showPlayButton;

  const AudioHorizontalShelf({
    super.key,
    required this.title,
    required this.audios,
    required this.onOpen,
    this.onPlay,
    this.onSeeMore,
    this.tileWidth = 132,
    this.shelfHeight = 196,
    this.headerPadding = const EdgeInsets.symmetric(horizontal: 24),
    this.shelfPadding = const EdgeInsets.symmetric(horizontal: 24),
    this.showPlayButton = true,
  });

  @override
  Widget build(BuildContext context) {
    if (audios.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: headerPadding,
          child: Row(
            children: [
              Expanded(
                child: Text(
                  title,
                  style: GoogleFonts.inter(
                    fontSize: 18,
                    fontWeight: FontWeight.bold,
                    color: AppColors.textPrimary,
                  ),
                ),
              ),
              if (onSeeMore != null) SeeMoreButton(onTap: onSeeMore!),
            ],
          ),
        ),
        const SizedBox(height: 12),
        ExploreHorizontalShelf(
          height: shelfHeight,
          padding: shelfPadding,
          itemCount: audios.length,
          itemBuilder: (context, index) {
            final audio = audios[index];
            return AudioCoverTile(
              audio: audio,
              width: tileWidth,
              showPlayButton: showPlayButton,
              onTap: () => onOpen(audio),
              onPlayTap: onPlay != null ? () => onPlay!(audio) : null,
            );
          },
        ),
      ],
    );
  }
}

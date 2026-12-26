import 'package:flutter/material.dart';
import '../data/models/audio_model.dart';
import 'audio_cover_tile.dart';


class AudioGridTile extends StatelessWidget {
  final AudioModel audio;
  final VoidCallback onTap;
  final VoidCallback onPlayTap;

  const AudioGridTile({
    super.key,
    required this.audio,
    required this.onTap,
    required this.onPlayTap,
  });

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        return AudioCoverTile(
          audio: audio,
          width: constraints.maxWidth,
          onTap: onTap,
          onPlayTap: onPlayTap,
        );
      },
    );
  }
}

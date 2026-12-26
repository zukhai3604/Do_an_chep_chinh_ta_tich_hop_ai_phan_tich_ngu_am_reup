import 'package:flutter/material.dart';
import '../data/models/audio_model.dart';
import 'audio_grid_tile.dart';

class AudioGridView extends StatelessWidget {
  final List<AudioModel> audios;
  final void Function(AudioModel audio) onOpen;
  final void Function(AudioModel audio) onPlay;
  final EdgeInsetsGeometry padding;
  final bool shrinkWrap;
  final ScrollPhysics? physics;
  final int crossAxisCount;
  final double childAspectRatio;

  const AudioGridView({
    super.key,
    required this.audios,
    required this.onOpen,
    required this.onPlay,
    this.padding = const EdgeInsets.all(24),
    this.shrinkWrap = false,
    this.physics,
    this.crossAxisCount = 2,
    this.childAspectRatio = 0.72,
  });

  @override
  Widget build(BuildContext context) {
    return GridView.builder(
      padding: padding,
      shrinkWrap: shrinkWrap,
      physics: physics ?? (shrinkWrap ? const NeverScrollableScrollPhysics() : null),
      gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: crossAxisCount,
        mainAxisSpacing: 16,
        crossAxisSpacing: 14,
        childAspectRatio: childAspectRatio,
      ),
      itemCount: audios.length,
      itemBuilder: (context, index) {
        final audio = audios[index];
        return AudioGridTile(
          audio: audio,
          onTap: () => onOpen(audio),
          onPlayTap: () => onPlay(audio),
        );
      },
    );
  }
}

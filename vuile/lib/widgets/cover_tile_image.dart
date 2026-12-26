import 'package:flutter/material.dart';

import '../core/constants/cover_tile_design.dart';
import 'thumbnail_widget.dart';


class CoverTileImage extends StatelessWidget {
  final String path;
  final double? width;
  final double? height;
  final IconData placeholderIcon;

  const CoverTileImage({
    super.key,
    required this.path,
    this.width,
    this.height,
    this.placeholderIcon = Icons.queue_music_rounded,
  });

  @override
  Widget build(BuildContext context) {
    final tileWidth = width ?? CoverTileDesign.defaultTileWidth;
    final tileHeight = height ?? width ?? CoverTileDesign.defaultTileWidth;

    return ClipRRect(
      borderRadius: BorderRadius.circular(CoverTileDesign.coverRadius),
      child: ThumbnailWidget(
        path: path,
        width: tileWidth,
        height: tileHeight,
        borderRadius: CoverTileDesign.coverRadius,
        placeholderIcon: placeholderIcon,
      ),
    );
  }
}

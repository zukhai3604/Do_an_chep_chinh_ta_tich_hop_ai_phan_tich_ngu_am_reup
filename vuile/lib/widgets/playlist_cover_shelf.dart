import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../core/constants/app_colors.dart';
import '../core/constants/cover_tile_design.dart';
import 'cover_tile_image.dart';
import 'explore_horizontal_shelf.dart';
import 'see_more_button.dart';


class PlaylistCoverTile extends StatelessWidget {
  final String name;
  final String coverPath;
  final int trackCount;
  final VoidCallback onTap;
  final double width;

  const PlaylistCoverTile({
    super.key,
    required this.name,
    required this.coverPath,
    required this.trackCount,
    required this.onTap,
    this.width = 140,
  });

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: width,
      child: GestureDetector(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            AspectRatio(
              aspectRatio: 1,
              child: CoverTileImage(
                path: coverPath,
                width: width,
                height: width,
              ),
            ),
            const SizedBox(height: CoverTileDesign.afterCoverSpacing),
            SizedBox(
              height: CoverTileDesign.titleLineHeight,
              child: Text(
                name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: CoverTileDesign.titleStyle(),
              ),
            ),
            SizedBox(
              height: CoverTileDesign.subtitleLineHeight,
              child: Text(
                '$trackCount audio',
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
}

class PlaylistCoverShelf extends StatelessWidget {
  final String title;
  final List<PlaylistCoverShelfItem> items;
  final double shelfHeight;
  final VoidCallback? onSeeMore;

  const PlaylistCoverShelf({
    super.key,
    required this.title,
    required this.items,
    this.shelfHeight = 210,
    this.onSeeMore,
  });

  @override
  Widget build(BuildContext context) {
    if (items.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 24),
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
          itemCount: items.length,
          itemBuilder: (context, index) {
            final item = items[index];
            return PlaylistCoverTile(
              name: item.name,
              coverPath: item.coverPath,
              trackCount: item.trackCount,
              onTap: item.onTap,
            );
          },
        ),
      ],
    );
  }
}

class PlaylistCoverShelfItem {
  final String name;
  final String coverPath;
  final int trackCount;
  final VoidCallback onTap;

  const PlaylistCoverShelfItem({
    required this.name,
    required this.coverPath,
    required this.trackCount,
    required this.onTap,
  });
}

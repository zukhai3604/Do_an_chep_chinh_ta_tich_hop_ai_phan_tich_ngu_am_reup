import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/cover_tile_design.dart';
import '../../data/models/system_playlist_group.dart';
import '../playlist/playlist_detail_screen.dart';
import '../../widgets/playlist_cover_shelf.dart';


class SystemPlaylistsScreen extends StatelessWidget {
  final List<SystemPlaylistGroup> playlists;

  const SystemPlaylistsScreen({
    super.key,
    required this.playlists,
  });

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: AppColors.background,
        elevation: 0,
        iconTheme: const IconThemeData(color: AppColors.textPrimary),
        title: Text(
          'Playlist hệ thống',
          style: GoogleFonts.inter(
            fontWeight: FontWeight.bold,
            color: AppColors.textPrimary,
          ),
        ),
      ),
      body: GridView.builder(
        padding: const EdgeInsets.fromLTRB(24, 8, 24, 32),
        gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
          crossAxisCount: 2,
          mainAxisSpacing: 16,
          crossAxisSpacing: 14,
          childAspectRatio: CoverTileDesign.playlistGridAspectRatio,
        ),
        itemCount: playlists.length,
        itemBuilder: (context, index) {
          final playlist = playlists[index];
          return LayoutBuilder(
            builder: (context, constraints) {
              return PlaylistCoverTile(
                name: playlist.name,
                coverPath: playlist.displayCover,
                trackCount: playlist.totalAudios,
                width: constraints.maxWidth,
                onTap: () {
                  Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (context) => PlaylistDetailScreen(
                        playlistId: playlist.id,
                        playlistName: playlist.name,
                        userName: 'VuiLe',
                      ),
                    ),
                  );
                },
              );
            },
          );
        },
      ),
    );
  }
}

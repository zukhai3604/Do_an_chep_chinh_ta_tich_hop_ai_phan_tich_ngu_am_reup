import 'package:flutter/material.dart';
import '../core/constants/content_limits.dart';
import '../data/models/system_playlist_group.dart';
import '../views/explore/system_playlists_screen.dart';
import '../views/playlist/playlist_detail_screen.dart';
import 'playlist_cover_shelf.dart';


class SystemPlaylistCoverShelf extends StatelessWidget {
  final List<SystemPlaylistGroup> playlists;

  const SystemPlaylistCoverShelf({
    super.key,
    required this.playlists,
  });

  @override
  Widget build(BuildContext context) {
    final preview = playlists.take(ContentLimits.exploreSystemPlaylist).toList();
    final hasMore = playlists.length > ContentLimits.exploreSystemPlaylist;

    return PlaylistCoverShelf(
      title: 'Playlist hệ thống',
      items: preview
          .map(
            (playlist) => PlaylistCoverShelfItem(
              name: playlist.name,
              coverPath: playlist.displayCover,
              trackCount: playlist.totalAudios,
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
            ),
          )
          .toList(),
      onSeeMore: hasMore
          ? () {
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (context) => SystemPlaylistsScreen(playlists: playlists),
                ),
              );
            }
          : null,
    );
  }
}

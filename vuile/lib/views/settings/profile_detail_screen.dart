import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/explore_viewmodel.dart';
import '../../viewmodels/library_viewmodel.dart';
import '../../widgets/audio_actions.dart';
import '../../widgets/audio_cover_tile.dart';
import '../../widgets/explore_horizontal_shelf.dart';
import '../../widgets/playlist_cover_shelf.dart';
import 'edit_profile_screen.dart';
import '../../utils/notification_helper.dart';
import 'avatar_editor_screen.dart';
import '../../widgets/see_more_button.dart';
import '../history/history_screen.dart';
import '../playlist/playlist_screen.dart';
import '../../core/routes/app_router.dart';

class ProfileDetailScreen extends StatefulWidget {
  const ProfileDetailScreen({super.key});

  @override
  State<ProfileDetailScreen> createState() => _ProfileDetailScreenState();
}

class _ProfileDetailScreenState extends State<ProfileDetailScreen> {

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<AuthViewModel>().fetchProfile();
      context.read<LibraryViewModel>().fetchRecentAudios();
      context.read<LibraryViewModel>().fetchFavorites();
      context.read<LibraryViewModel>().fetchUserPlaylists();
    });
  }

  @override
  Widget build(BuildContext context) {
    final authVM = Provider.of<AuthViewModel>(context);
    final libraryVM = Provider.of<LibraryViewModel>(context);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        iconTheme: const IconThemeData(color: AppColors.textPrimary),
        title: Text(
          "Hồ sơ cá nhân",
          style: GoogleFonts.inter(
            fontWeight: FontWeight.bold,
            color: AppColors.textPrimary,
          ),
        ),
        actions: [
          IconButton(
            icon: const Icon(Icons.edit, color: AppColors.textPrimary),
            onPressed: () => Navigator.push(
              context,
              MaterialPageRoute(builder: (context) => const EditProfileScreen()),
            ),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () async {
          await authVM.fetchProfile();
          await libraryVM.fetchRecentAudios();
          await libraryVM.fetchFavorites();
        },
        color: AppColors.primary,
        child: SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [

              Row(
                children: [
                  InkWell(
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(builder: (context) => const AvatarEditorScreen()),
                    ),
                    borderRadius: BorderRadius.circular(50),
                    child: Container(
                      padding: const EdgeInsets.all(4),
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        border: Border.all(color: AppColors.accent, width: 3),
                      ),
                      child: CircleAvatar(
                        radius: 45,
                        backgroundColor: AppColors.card,
                        backgroundImage: authVM.avatarUrl != null
                            ? (authVM.avatarUrl!.startsWith('assets/')
                                ? AssetImage(authVM.avatarUrl!)
                                : NetworkImage(authVM.avatarUrl!)) as ImageProvider
                            : null,
                        child: authVM.avatarUrl == null
                            ? const Icon(Icons.person, size: 45, color: AppColors.textSecondary)
                            : null,
                      ),
                    ),
                  ),
                  const SizedBox(width: 20),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          authVM.userName,
                          style: GoogleFonts.inter(
                            fontSize: 20,
                            fontWeight: FontWeight.bold,
                            color: AppColors.textPrimary,
                          ),
                        ),
                        if (authVM.username != null && authVM.username!.trim().isNotEmpty) ...[
                          const SizedBox(height: 4),
                          Text(
                            '@${authVM.username}',
                            style: GoogleFonts.inter(
                              fontSize: 15,
                              fontWeight: FontWeight.w700,
                              color: AppColors.primary,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 28),


              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(18),
                decoration: BoxDecoration(
                  color: AppColors.primary,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: Colors.white.withOpacity(0.15),
                        borderRadius: BorderRadius.circular(14),
                      ),
                      child: const Icon(Icons.workspace_premium_rounded, color: AppColors.accent, size: 28),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Chuỗi ${authVM.currentStreak} ngày học tập',
                            style: GoogleFonts.inter(
                              color: Colors.white,
                              fontWeight: FontWeight.bold,
                              fontSize: 18,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            'Kỷ lục ${authVM.longestStreak} ngày',
                            style: GoogleFonts.inter(color: Colors.white.withOpacity(0.85), fontSize: 14),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 20),


              Container(
                width: double.infinity,
                padding: const EdgeInsets.symmetric(vertical: 20, horizontal: 16),
                decoration: BoxDecoration(
                  color: AppColors.card,
                  borderRadius: BorderRadius.circular(24),
                  boxShadow: [
                    BoxShadow(
                      color: AppColors.textPrimary.withOpacity(0.04),
                      blurRadius: 10,
                      offset: const Offset(0, 4),
                    ),
                  ],
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceAround,
                  children: [
                    _buildStatItem(
                      icon: Icons.local_fire_department_rounded,
                      iconColor: Colors.orange.shade700,
                      value: "${authVM.currentStreak}",
                      label: "Chuỗi ngày",
                    ),
                    _buildDivider(),
                    _buildStatItem(
                      icon: Icons.check_circle_outline_rounded,
                      iconColor: AppColors.primary,
                      value: "${authVM.totalSubmittedExercises}",
                      label: "Đã nộp",
                    ),
                    _buildDivider(),
                    _buildStatItem(
                      icon: Icons.gps_fixed_rounded,
                      iconColor: const Color(0xFF16A34A),
                      value: _formatAccuracyScore(authVM.accuracyScore),
                      label: "Chính xác",
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 32),

              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    "Nghe gần đây",
                    style: GoogleFonts.inter(
                      fontSize: 18,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  if (libraryVM.recentAudios.length > 3)
                    SeeMoreButton(
                      onTap: () {
                        Navigator.push(
                          context,
                          MaterialPageRoute(builder: (context) => const HistoryScreen()),
                        );
                      },
                    ),
                ],
              ),
              const SizedBox(height: 16),


              _buildRecentList(libraryVM),

              const SizedBox(height: 32),


              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    "Yêu thích",
                    style: GoogleFonts.inter(
                      fontSize: 18,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  if (libraryVM.favoriteAudios.length > 3)
                    SeeMoreButton(
                      onTap: () {
                        Navigator.push(
                          context,
                          MaterialPageRoute(builder: (context) => const FavoritesDetailScreen()),
                        );
                      },
                    ),
                ],
              ),
              const SizedBox(height: 16),


              _buildFavoriteList(libraryVM),
              const SizedBox(height: 32),


              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    "Playlist của tôi",
                    style: GoogleFonts.inter(
                      fontSize: 18,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  if (libraryVM.userPlaylists.length > 3)
                    SeeMoreButton(
                      onTap: () {
                        Navigator.push(
                          context,
                          MaterialPageRoute(builder: (context) => const PlaylistScreen()),
                        );
                      },
                    ),
                ],
              ),
              const SizedBox(height: 16),


              _buildPlaylistsSection(libraryVM),
              const SizedBox(height: 24),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildDivider() {
    return Container(
      height: 40,
      width: 1.5,
      color: AppColors.textPrimary.withOpacity(0.12),
    );
  }

  String _formatAccuracyScore(double score) {
    if (score <= 0) return '—';
    if (score == score.roundToDouble()) return '${score.round()}%';
    return '${score.toStringAsFixed(1)}%';
  }

  Widget _buildStatItem({
    required IconData icon,
    required Color iconColor,
    required String value,
    required String label,
  }) {
    return Expanded(
      child: Column(
        children: [
          Container(
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: AppColors.background.withOpacity(0.6),
              shape: BoxShape.circle,
            ),
            child: Icon(icon, color: iconColor, size: 24),
          ),
          const SizedBox(height: 8),
          Text(
            value,
            style: GoogleFonts.inter(
              fontSize: 18,
              fontWeight: FontWeight.bold,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            style: GoogleFonts.inter(
              fontSize: 12,
              fontWeight: FontWeight.w500,
              color: AppColors.textPrimary.withOpacity(0.6),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildRecentList(LibraryViewModel libraryVM) {
    if (libraryVM.isLoadingRecent) {
      return const Center(
        child: Padding(
          padding: EdgeInsets.all(24.0),
          child: CircularProgressIndicator(color: AppColors.primary),
        ),
      );
    }

    final recentList = libraryVM.recentAudios.take(3).toList();

    if (recentList.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 20),
          child: Column(
            children: [
              Icon(
                Icons.history_rounded,
                size: 40,
                color: AppColors.textSecondary.withOpacity(0.4),
              ),
              const SizedBox(height: 8),
              Text(
                "Chưa có bài nghe gần đây",
                style: GoogleFonts.inter(
                  color: AppColors.textSecondary.withOpacity(0.6),
                  fontSize: 14,
                ),
              ),
            ],
          ),
        ),
      );
    }

    return ExploreHorizontalShelf(
      height: 188,
      padding: EdgeInsets.zero,
      itemCount: recentList.length,
      itemBuilder: (context, index) {
        final audio = recentList[index];
        return AudioCoverTile(
          audio: audio,
          onTap: () => AudioActions.openDetail(context, audio),
          onPlayTap: () => AudioActions.play(context, audio),
        );
      },
    );
  }

  Widget _buildFavoriteList(LibraryViewModel libraryVM) {
    final favoriteList = libraryVM.favoriteAudios.take(3).toList();

    if (favoriteList.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 20),
          child: Column(
            children: [
              Icon(
                Icons.favorite_border_rounded,
                size: 40,
                color: AppColors.textSecondary.withOpacity(0.4),
              ),
              const SizedBox(height: 8),
              Text(
                "Chưa có bài học yêu thích",
                style: GoogleFonts.inter(
                  color: AppColors.textSecondary.withOpacity(0.6),
                  fontSize: 14,
                ),
              ),
            ],
          ),
        ),
      );
    }

    return ExploreHorizontalShelf(
      height: 188,
      padding: EdgeInsets.zero,
      itemCount: favoriteList.length,
      itemBuilder: (context, index) {
        final audio = favoriteList[index];
        return AudioCoverTile(
          audio: audio,
          onTap: () => AudioActions.openDetail(context, audio),
          onPlayTap: () => AudioActions.play(context, audio),
        );
      },
    );
  }

  Widget _buildPlaylistsSection(LibraryViewModel libraryVM) {
    final playlists = libraryVM.userPlaylists;
    if (playlists.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 24.0),
          child: Column(
            children: [
              Icon(Icons.queue_music_rounded, size: 48, color: Colors.grey[300]),
              const SizedBox(height: 12),
              Text(
                "Bạn chưa tạo playlist nào",
                style: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 14),
              ),
            ],
          ),
        ),
      );
    }

    return ExploreHorizontalShelf(
      height: 196,
      padding: EdgeInsets.zero,
      itemCount: playlists.length,
      itemBuilder: (context, index) {
        final playlist = playlists[index];
        final coverUrl = playlist['cover_url']?.toString() ?? '';
        final count = playlist['total_audios'] is num
            ? (playlist['total_audios'] as num).toInt()
            : int.tryParse('${playlist['total_audios']}') ?? 0;

        return PlaylistCoverTile(
          name: playlist['name']?.toString() ?? 'Playlist',
          coverPath: coverUrl,
          trackCount: count,
          onTap: () {
            if (playlist['id'] != null) {
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (context) => CustomPlaylistDetailScreen(
                    playlistId: playlist['id'],
                    playlistName: playlist['name'] ?? 'Playlist',
                  ),
                ),
              );
            }
          },
        );
      },
    );
  }



}
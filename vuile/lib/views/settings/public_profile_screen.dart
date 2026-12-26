import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../viewmodels/public_profile_viewmodel.dart';
import '../../widgets/audio_actions.dart';
import '../../widgets/audio_cover_tile.dart';
import '../../widgets/audio_grid_view.dart';
import '../../widgets/explore_horizontal_shelf.dart';
import '../../widgets/playlist_cover_shelf.dart';
import '../../widgets/see_more_button.dart';
import '../../utils/notification_helper.dart';
import '../playlist/playlist_detail_screen.dart';

class PublicProfileScreen extends StatefulWidget {
  final String userId;

  const PublicProfileScreen({super.key, required this.userId});

  @override
  State<PublicProfileScreen> createState() => _PublicProfileScreenState();
}

class _PublicProfileScreenState extends State<PublicProfileScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<PublicProfileViewModel>().fetchPublicProfile(widget.userId);
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        iconTheme: const IconThemeData(color: AppColors.textPrimary),
        title: Consumer<PublicProfileViewModel>(
          builder: (context, vm, child) {
            return Text(
              vm.user?['name'] ?? "Hồ sơ cá nhân",
              style: GoogleFonts.inter(
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            );
          },
        ),
        actions: [
          PopupMenuButton<String>(
            onSelected: (value) {
              if (value == 'report') {
                NotificationHelper.showSuccess(
                  context,
                  'Cảm ơn bạn đã báo cáo. Chúng tôi sẽ xem xét tài khoản này.',
                );
              }
            },
            icon: const Icon(Icons.more_vert, color: AppColors.textPrimary),
            itemBuilder: (context) => [
              PopupMenuItem(
                value: 'report',
                child: Row(
                  children: [
                    const Icon(Icons.flag_rounded, color: AppColors.error, size: 20),
                    const SizedBox(width: 8),
                    Text('Báo cáo tài khoản', style: GoogleFonts.inter(color: AppColors.error, fontWeight: FontWeight.w600)),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
      body: Consumer<PublicProfileViewModel>(
        builder: (context, vm, child) {
          if (vm.isLoading) {
            return const Center(
              child: CircularProgressIndicator(color: AppColors.primary),
            );
          }

          if (vm.errorMessage != null) {
            return Center(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  const Icon(Icons.error_outline, size: 48, color: Colors.red),
                  const SizedBox(height: 16),
                  Text(
                    vm.errorMessage!,
                    style: GoogleFonts.inter(color: AppColors.textPrimary),
                  ),
                  const SizedBox(height: 16),
                  ElevatedButton(
                    onPressed: () => vm.fetchPublicProfile(widget.userId),
                    child: const Text("Thử lại"),
                  ),
                ],
              ),
            );
          }

          if (vm.user == null) {
            return const Center(child: Text("Không tìm thấy thông tin"));
          }

          final user = vm.user!;

          return RefreshIndicator(
            onRefresh: () => vm.fetchPublicProfile(widget.userId),
            color: AppColors.primary,
            child: SingleChildScrollView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(24),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [

                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.all(4),
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          border: Border.all(color: AppColors.accent, width: 3),
                        ),
                        child: CircleAvatar(
                          radius: 45,
                          backgroundColor: AppColors.card,
                          backgroundImage: (user['avatar_url'] != null && (user['avatar_url'] as String).isNotEmpty)
                              ? ((user['avatar_url'] as String).startsWith('assets/')
                                  ? AssetImage(user['avatar_url'] as String)
                                  : NetworkImage(user['avatar_url'] as String)) as ImageProvider
                              : null,
                          child: (user['avatar_url'] == null || (user['avatar_url'] as String? ?? '').isEmpty)
                              ? const Icon(Icons.person, size: 45, color: AppColors.textSecondary)
                              : null,
                        ),
                      ),
                      const SizedBox(width: 20),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              user['name'] ?? 'Người dùng',
                              style: GoogleFonts.inter(
                                fontSize: 20,
                                fontWeight: FontWeight.bold,
                                color: AppColors.textPrimary,
                              ),
                            ),
                            if (user['username'] != null &&
                                (user['username'] as String).trim().isNotEmpty) ...[
                              const SizedBox(height: 4),
                              Text(
                                '@${user['username']}',
                                style: GoogleFonts.inter(
                                  fontSize: 15,
                                  fontWeight: FontWeight.w700,
                                  color: AppColors.primary,
                                ),
                              ),
                            ],
                            const SizedBox(height: 4),
                            Text(
                              "Thành viên Vui Lên",
                              style: GoogleFonts.inter(
                                fontSize: 14,
                                color: AppColors.textSecondary,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 28),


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
                          value: "${user['current_streak'] ?? 0}",
                          label: "Streak",
                        ),
                        _buildDivider(),
                        _buildStatItem(
                          icon: Icons.check_circle_outline_rounded,
                          iconColor: AppColors.primary,
                          value: "${user['total_submitted_exercises'] ?? 0}",
                          label: "Đã nộp",
                        ),
                        _buildDivider(),
                        _buildStatItem(
                          icon: Icons.gps_fixed_rounded,
                          iconColor: const Color(0xFF16A34A),
                          value: _formatAccuracyScore(user['accuracy_score']),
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
                      if (vm.recentAudios.length > 3)
                        SeeMoreButton(
                          onTap: () {
                            _showAllList(context, "Nghe gần đây", _buildFullRecentList(context, vm));
                          },
                        ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  _buildRecentList(context, vm),

                  const SizedBox(height: 32),


                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        "Playlist công khai",
                        style: GoogleFonts.inter(
                          fontSize: 18,
                          fontWeight: FontWeight.bold,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      if (vm.publicPlaylists.length > 3)
                        SeeMoreButton(
                          onTap: () {
                            _showAllList(context, "Playlist công khai", _buildFullPlaylistList(context, vm));
                          },
                        ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  _buildPlaylistList(context, vm),
                  
                  const SizedBox(height: 24),
                ],
              ),
            ),
          );
        },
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

  String _formatAccuracyScore(dynamic score) {
    final value = (score as num?)?.toDouble() ?? 0;
    if (value <= 0) return '—';
    if (value == value.roundToDouble()) return '${value.round()}%';
    return '${value.toStringAsFixed(1)}%';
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

  Widget _buildRecentList(BuildContext context, PublicProfileViewModel vm) {
    final recentList = vm.recentAudios.take(3).toList();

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
      padding: const EdgeInsets.symmetric(horizontal: 24),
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

  Widget _buildPlaylistList(BuildContext context, PublicProfileViewModel vm) {
    final list = vm.publicPlaylists;

    if (list.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 20),
          child: Column(
            children: [
              Icon(
                Icons.queue_music_rounded,
                size: 40,
                color: AppColors.textSecondary.withOpacity(0.4),
              ),
              const SizedBox(height: 8),
              Text(
                "Chưa có playlist công khai",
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
      height: 196,
      padding: const EdgeInsets.symmetric(horizontal: 24),
      itemCount: list.length,
      itemBuilder: (context, index) {
        final playlist = list[index];
        final coverUrl = playlist['cover_url']?.toString() ?? '';
        final count = playlist['audios_count'] is num
            ? (playlist['audios_count'] as num).toInt()
            : int.tryParse('${playlist['audios_count']}') ?? 0;

        return PlaylistCoverTile(
          name: playlist['name']?.toString() ?? 'Playlist',
          coverPath: coverUrl,
          trackCount: count,
          onTap: () {
            if (playlist['id'] != null) {
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (context) => PlaylistDetailScreen(
                    playlistId: playlist['id'],
                    playlistName: playlist['name'] ?? 'Playlist',
                    userName: vm.user?['name'] ?? 'Hồ sơ cá nhân',
                    userAvatarUrl: vm.user?['avatar_url'],
                  ),
                ),
              );
            }
          },
        );
      },
    );
  }

  void _showAllList(BuildContext context, String title, Widget child) {
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (context) => Scaffold(
          backgroundColor: AppColors.background,
          appBar: AppBar(
            backgroundColor: Colors.transparent,
            elevation: 0,
            iconTheme: const IconThemeData(color: AppColors.textPrimary),
            title: Text(
              title,
              style: GoogleFonts.inter(
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
          ),
          body: Padding(
            padding: const EdgeInsets.all(16.0),
            child: child,
          ),
        ),
      ),
    );
  }

  Widget _buildFullRecentList(BuildContext context, PublicProfileViewModel vm) {
    return AudioGridView(
      audios: vm.recentAudios,
      padding: EdgeInsets.zero,
      onOpen: (audio) => AudioActions.openDetail(context, audio),
      onPlay: (audio) => AudioActions.play(context, audio),
    );
  }

  Widget _buildFullPlaylistList(BuildContext context, PublicProfileViewModel vm) {
    return ExploreHorizontalShelf(
      height: 196,
      padding: EdgeInsets.zero,
      itemCount: vm.publicPlaylists.length,
      itemBuilder: (context, index) {
        final playlist = vm.publicPlaylists[index];
        final coverUrl = playlist['cover_url']?.toString() ?? '';
        final count = playlist['audios_count'] is num
            ? (playlist['audios_count'] as num).toInt()
            : int.tryParse('${playlist['audios_count']}') ?? 0;

        return PlaylistCoverTile(
          name: playlist['name']?.toString() ?? 'Playlist',
          coverPath: coverUrl,
          trackCount: count,
          onTap: () {
            if (playlist['id'] != null) {
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (context) => PlaylistDetailScreen(
                    playlistId: playlist['id'],
                    playlistName: playlist['name'] ?? 'Playlist',
                    userName: vm.user?['name'] ?? 'Hồ sơ cá nhân',
                    userAvatarUrl: vm.user?['avatar_url'],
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

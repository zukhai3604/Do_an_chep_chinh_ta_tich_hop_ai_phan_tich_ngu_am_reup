import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../viewmodels/playlist_detail_viewmodel.dart';
import '../../widgets/report_bottom_sheet.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../widgets/audio_card.dart';
import '../../utils/notification_helper.dart';
import '../audio_detail/audio_detail_screen.dart';
import '../player/player_screen.dart';

class PlaylistDetailScreen extends StatefulWidget {
  final String playlistId;
  final String playlistName;
  final String userName;
  final String? userAvatarUrl;

  const PlaylistDetailScreen({
    super.key,
    required this.playlistId,
    required this.playlistName,
    required this.userName,
    this.userAvatarUrl,
  });

  @override
  State<PlaylistDetailScreen> createState() => _PlaylistDetailScreenState();
}

class _PlaylistDetailScreenState extends State<PlaylistDetailScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<PlaylistDetailViewModel>().fetchPlaylistDetails(widget.playlistId);
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back, color: AppColors.textPrimary),
          onPressed: () => Navigator.pop(context),
        ),
        actions: [
          IconButton(
            tooltip: 'Báo cáo playlist',
            icon: const Icon(Icons.flag_outlined, color: AppColors.textPrimary),
            onPressed: () => _showReportPlaylistSheet(context),
          ),
        ],
      ),
      body: Consumer<PlaylistDetailViewModel>(
        builder: (context, vm, child) {
          if (vm.isLoading) {
            return const Center(
              child: CircularProgressIndicator(color: AppColors.primary),
            );
          }

          if (vm.errorMessage != null) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24.0),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    const Icon(Icons.error_outline, size: 64, color: AppColors.error),
                    const SizedBox(height: 16),
                    Text(
                      vm.errorMessage!,
                      textAlign: TextAlign.center,
                      style: GoogleFonts.inter(color: AppColors.textSecondary),
                    ),
                    const SizedBox(height: 16),
                    ElevatedButton(
                      onPressed: () => vm.fetchPlaylistDetails(widget.playlistId),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.primary,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                        ),
                      ),
                      child: const Text("Thử lại"),
                    ),
                  ],
                ),
              ),
            );
          }

          final playlist = vm.playlist;
          final audios = vm.audios;

          if (playlist == null) {
            return const Center(child: Text("Không tìm thấy Playlist"));
          }

          final String? coverUrl = playlist['cover_url'];

          return Padding(
            padding: const EdgeInsets.symmetric(horizontal: 24),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const SizedBox(height: 8),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [

                    Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Container(
                          width: 100,
                          height: 100,
                          decoration: BoxDecoration(
                            gradient: coverUrl != null && coverUrl.isNotEmpty
                                ? null
                                : const LinearGradient(
                                    begin: Alignment.topLeft,
                                    end: Alignment.bottomRight,
                                    colors: [
                                      Color(0xFFC5B4E3),
                                      Color(0xFF7B52AB),
                                    ],
                                  ),
                            borderRadius: BorderRadius.circular(20),
                            boxShadow: [
                              BoxShadow(
                                color: const Color(0xFF7B52AB).withOpacity(0.2),
                                blurRadius: 10,
                                offset: const Offset(0, 4),
                              ),
                            ],
                          ),
                          child: ClipRRect(
                            borderRadius: BorderRadius.circular(20),
                            child: coverUrl != null && coverUrl.isNotEmpty
                                ? Image.network(
                                    coverUrl,
                                    fit: BoxFit.cover,
                                    errorBuilder: (c, o, s) => const Center(
                                      child: Icon(
                                        Icons.playlist_play_rounded,
                                        color: Colors.white,
                                        size: 48,
                                      ),
                                    ),
                                  )
                                : const Center(
                                    child: Icon(
                                      Icons.playlist_play_rounded,
                                      color: Colors.white,
                                      size: 48,
                                    ),
                                  ),
                          ),
                        ),
                        const SizedBox(height: 8),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            const Icon(
                              Icons.public_rounded,
                              size: 16,
                              color: AppColors.textSecondary,
                            ),
                            if (audios.isNotEmpty) ...[
                              const SizedBox(width: 8),
                              GestureDetector(
                                onTap: () async {
                                  NotificationHelper.showInfo(context, 'Đang lưu playlist...');
                                  final success = await context.read<PlaylistDetailViewModel>().clonePlaylist(widget.userName);
                                  if (!context.mounted) return;
                                  if (success) {
                                    NotificationHelper.showSuccess(
                                      context,
                                      'Lưu playlist thành công! Bạn có thể xem trong Thư viện.',
                                    );
                                  } else {
                                    NotificationHelper.showError(context, 'Lưu playlist thất bại.');
                                  }
                                },
                                child: const Icon(
                                  Icons.save_alt_rounded,
                                  size: 20,
                                  color: AppColors.primary,
                                ),
                              ),
                            ],
                          ],
                        ),
                      ],
                    ),
                    const SizedBox(width: 16),

                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            playlist['name'] ?? widget.playlistName,
                            style: GoogleFonts.inter(
                              fontSize: 20,
                              fontWeight: FontWeight.bold,
                              color: AppColors.textPrimary,
                            ),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                          ),
                          const SizedBox(height: 6),
                          Row(
                            children: [
                              Container(
                                decoration: BoxDecoration(
                                  shape: BoxShape.circle,
                                  border: Border.all(
                                    color: AppColors.primary.withOpacity(0.2),
                                    width: 1,
                                  ),
                                ),
                                child: CircleAvatar(
                                  radius: 11,
                                  backgroundColor: Colors.grey[200],
                                  backgroundImage: widget.userAvatarUrl != null && widget.userAvatarUrl!.isNotEmpty
                                      ? NetworkImage(widget.userAvatarUrl!)
                                      : null,
                                  child: widget.userAvatarUrl == null || widget.userAvatarUrl!.isEmpty
                                      ? const Icon(Icons.person, size: 12, color: Colors.grey)
                                      : null,
                                ),
                              ),
                              const SizedBox(width: 8),
                              Flexible(
                                child: Text(
                                  widget.userName,
                                  style: GoogleFonts.inter(
                                    fontSize: 14,
                                    color: AppColors.textSecondary,
                                    fontWeight: FontWeight.w500,
                                  ),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ),
                              const SizedBox(width: 8),
                              if (audios.isNotEmpty)
                                GestureDetector(
                                  onTap: () {
                                    final audioVM = context.read<PlaybackViewModel>();
                                    audioVM.setPlaylistQueue(audios, playlistId: widget.playlistId);
                                    audioVM.selectAudio(audios.first, autoPlay: true, keepQueue: true);
                                    Navigator.push(
                                      context,
                                      MaterialPageRoute(builder: (context) => const PlayerScreen()),
                                    );
                                  },
                                  child: Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                    decoration: BoxDecoration(
                                      color: AppColors.primary.withOpacity(0.1),
                                      borderRadius: BorderRadius.circular(12),
                                    ),
                                    child: Row(
                                      mainAxisSize: MainAxisSize.min,
                                      children: [
                                        const Icon(
                                          Icons.play_arrow_rounded,
                                          color: AppColors.primary,
                                          size: 14,
                                        ),
                                        const SizedBox(width: 2),
                                        Text(
                                          "Phát",
                                          style: GoogleFonts.inter(
                                            fontSize: 11,
                                            fontWeight: FontWeight.bold,
                                            color: AppColors.primary,
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 24),
                Expanded(
                  child: audios.isEmpty
                      ? Center(
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Icon(Icons.library_music_rounded, size: 48, color: Colors.grey[300]),
                              const SizedBox(height: 16),
                              Text(
                                'Playlist trống',
                                style: GoogleFonts.inter(
                                  fontSize: 16,
                                  fontWeight: FontWeight.bold,
                                  color: Colors.grey[400],
                                ),
                              ),
                            ],
                          ),
                        )
                      : ListView.builder(
                          padding: EdgeInsets.zero,
                          itemCount: audios.length,
                          itemBuilder: (context, index) {
                            final audio = audios[index];
                            return AudioCard(
                              audio: audio,
                              onTap: () {
                                final audioVM = context.read<PlaybackViewModel>();
                                audioVM.setPlaylistQueue(audios, playlistId: widget.playlistId);
                                audioVM.selectAudio(audio, autoPlay: false, keepQueue: true);
                                Navigator.push(
                                  context,
                                  MaterialPageRoute(builder: (context) => AudioDetailScreen(audio: audio)),
                                );
                              },
                              onPlayTap: () {
                                final audioVM = context.read<PlaybackViewModel>();
                                audioVM.setPlaylistQueue(audios, playlistId: widget.playlistId);
                                audioVM.selectAudio(audio, autoPlay: true, keepQueue: true);
                                Navigator.push(
                                  context,
                                  MaterialPageRoute(builder: (context) => const PlayerScreen()),
                                );
                              },
                            );
                          },
                        ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  void _showReportPlaylistSheet(BuildContext context) {
    final audioVM = context.read<AudioViewModel>();
    ReportBottomSheet.show(
      context,
      title: 'Báo cáo playlist',
      subtitle: 'Hãy chọn lý do báo cáo playlist này. Ý kiến của bạn giúp cộng đồng học tập lành mạnh hơn.',
      onSubmit: (reason, description) => audioVM.reportPlaylist(
        playlistId: widget.playlistId,
        reason: reason,
        description: description,
      ),
    );
  }
}

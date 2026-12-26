import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../viewmodels/library_viewmodel.dart';
import '../../utils/notification_helper.dart';
import 'dart:io';
import 'package:image_picker/image_picker.dart';
import '../../widgets/audio_actions.dart';
import '../../widgets/audio_grid_view.dart';
import '../../widgets/library_playlist_row.dart';
import '../../widgets/audio_card.dart';
import '../../data/models/audio_model.dart';
import '../../services/api_service.dart';
import '../audio_detail/audio_detail_screen.dart';
import '../player/player_screen.dart';

class PlaylistScreen extends StatelessWidget {
  const PlaylistScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final libraryVM = Provider.of<LibraryViewModel>(context);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        title: Text(
          "Thư viện",
          style: GoogleFonts.inter(
            color: AppColors.textPrimary,
            fontWeight: FontWeight.bold,
          ),
        ),
        actions: [

          IconButton(
            icon: const Icon(Icons.add_rounded, color: AppColors.textPrimary, size: 28),
            tooltip: "Tạo playlist cá nhân",
            onPressed: () => _showCreatePlaylistBottomSheet(context),
          ),
          const SizedBox(width: 8),
        ],
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(24),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _buildFavoritesEntry(context, libraryVM),
            const SizedBox(height: 20),
            _buildRecentEntry(context, libraryVM),
            const SizedBox(height: 24),
            _buildCustomPlaylistsSection(context, libraryVM),
          ],
        ),
      ),
    );
  }

  Widget _buildFavoritesEntry(BuildContext context, LibraryViewModel libraryVM) {
    final count = libraryVM.favoriteAudios.length;

    return GestureDetector(
      onTap: () {
        Navigator.push(
          context,
          MaterialPageRoute(builder: (context) => const FavoritesDetailScreen()),
        );
      },
      child: Row(
        children: [
          Container(
            width: 100,
            height: 100,
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [
                  Color(0xFFE6D5C3),
                  AppColors.primary,
                ],
              ),
              borderRadius: BorderRadius.circular(20),
              boxShadow: [
                BoxShadow(
                  color: AppColors.primary.withOpacity(0.2),
                  blurRadius: 10,
                  offset: const Offset(0, 4),
                ),
              ],
            ),
            child: const Center(
              child: Icon(
                Icons.favorite_rounded,
                color: Colors.white,
                size: 40,
              ),
            ),
          ),
          const SizedBox(width: 16),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  "Audio đã thích",
                  style: GoogleFonts.inter(
                    fontSize: 18,
                    fontWeight: FontWeight.bold,
                    color: AppColors.textPrimary,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  "$count audio",
                  style: GoogleFonts.inter(
                    fontSize: 14,
                    color: AppColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
          const Icon(
            Icons.arrow_forward_ios,
            size: 16,
            color: AppColors.textSecondary,
          ),
        ],
      ),
    );
  }

  Widget _buildRecentEntry(BuildContext context, LibraryViewModel libraryVM) {
    final count = libraryVM.recentAudios.length;

    return GestureDetector(
      onTap: () {
        Navigator.push(
          context,
          MaterialPageRoute(builder: (context) => const RecentDetailScreen()),
        );
      },
      child: Row(
        children: [
          Container(
            width: 100,
            height: 100,
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [
                  Color(0xFFDCD2C6),
                  AppColors.accent,
                ],
              ),
              borderRadius: BorderRadius.circular(20),
              boxShadow: [
                BoxShadow(
                  color: AppColors.accent.withOpacity(0.3),
                  blurRadius: 10,
                  offset: const Offset(0, 4),
                ),
              ],
            ),
            child: const Center(
              child: Icon(
                Icons.history_rounded,
                color: Colors.white,
                size: 40,
              ),
            ),
          ),
          const SizedBox(width: 16),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  "Audio nghe gần đây",
                  style: GoogleFonts.inter(
                    fontSize: 18,
                    fontWeight: FontWeight.bold,
                    color: AppColors.textPrimary,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  "$count audio",
                  style: GoogleFonts.inter(
                    fontSize: 14,
                    color: AppColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
          const Icon(
            Icons.arrow_forward_ios,
            size: 16,
            color: AppColors.textSecondary,
          ),
        ],
      ),
    );
  }

  Widget _buildCustomPlaylistsSection(BuildContext context, LibraryViewModel libraryVM) {
    final playlists = libraryVM.userPlaylists;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              "Playlist của bạn",
              style: GoogleFonts.inter(
                fontSize: 20,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            if (libraryVM.isLoadingPlaylists)
              const SizedBox(
                width: 16,
                height: 16,
                child: CircularProgressIndicator(
                  strokeWidth: 2,
                  color: AppColors.primary,
                ),
              ),
          ],
        ),
        const SizedBox(height: 16),
        playlists.isEmpty
            ? Container(
                padding: const EdgeInsets.symmetric(vertical: 24, horizontal: 16),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(20),
                  border: Border.all(color: Colors.grey[200]!),
                ),
                child: Center(
                  child: Column(
                    children: [
                      Icon(Icons.playlist_add_rounded, size: 48, color: Colors.grey[300]),
                      const SizedBox(height: 12),
                      Text(
                        "Chưa có playlist cá nhân nào",
                        style: GoogleFonts.inter(
                          color: AppColors.textSecondary,
                          fontSize: 14,
                        ),
                      ),
                      const SizedBox(height: 12),
                      GestureDetector(
                        onTap: () => _showCreatePlaylistBottomSheet(context),
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                          decoration: BoxDecoration(
                            color: AppColors.primary,
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Text(
                            "Tạo ngay",
                            style: GoogleFonts.inter(
                              color: Colors.white,
                              fontWeight: FontWeight.bold,
                              fontSize: 13,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              )
            : ListView.separated(
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                itemCount: playlists.length,
                separatorBuilder: (_, __) => const SizedBox(height: 20),
                itemBuilder: (context, index) {
                  final playlist = playlists[index];
                  final name = playlist['name']?.toString() ?? 'Không tên';
                  final count = playlist['total_audios'] is num
                      ? (playlist['total_audios'] as num).toInt()
                      : int.tryParse('${playlist['total_audios']}') ?? 0;
                  final coverUrl = playlist['cover_url']?.toString() ?? '';

                  return LibraryPlaylistRow(
                    name: name,
                    trackCount: count,
                    coverPath: coverUrl,
                    onTap: () {
                      Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (context) => CustomPlaylistDetailScreen(
                            playlistId: playlist['id'],
                            playlistName: name,
                          ),
                        ),
                      );
                    },
                  );
                },
              ),
      ],
    );
  }

  void _showCreatePlaylistBottomSheet(BuildContext context) {
    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      builder: (context) {
        return Padding(
          padding: const EdgeInsets.symmetric(vertical: 24, horizontal: 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Center(
                child: Container(
                  width: 48,
                  height: 6,
                  decoration: BoxDecoration(
                    color: Colors.grey[300],
                    borderRadius: BorderRadius.circular(3),
                  ),
                ),
              ),
              const SizedBox(height: 24),
              ListTile(
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: AppColors.primary.withOpacity(0.1),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(
                    Icons.playlist_add_rounded,
                    color: AppColors.primary,
                    size: 28,
                  ),
                ),
                title: Text(
                  "Tạo playlist",
                  style: GoogleFonts.inter(
                    fontWeight: FontWeight.bold,
                    fontSize: 16,
                    color: AppColors.textPrimary,
                  ),
                ),
                onTap: () {
                  Navigator.pop(context);
                  _showNamePlaylistBottomSheet(context);
                },
              ),
              const SizedBox(height: 12),
            ],
          ),
        );
      },
    );
  }

  void _showNamePlaylistBottomSheet(BuildContext context) {
    final libraryVM = Provider.of<LibraryViewModel>(context, listen: false);
    final int playlistIndex = libraryVM.userPlaylists.length + 1;
    final defaultName = "playlist thứ $playlistIndex của tôi";

    final nameController = TextEditingController(text: defaultName);

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      builder: (context) {
        return Padding(
          padding: EdgeInsets.only(
            bottom: MediaQuery.of(context).viewInsets.bottom + 24,
            top: 24,
            left: 24,
            right: 24,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 48,
                  height: 6,
                  decoration: BoxDecoration(
                    color: Colors.grey[300],
                    borderRadius: BorderRadius.circular(3),
                  ),
                ),
              ),
              const SizedBox(height: 24),
              Text(
                "Đặt tên cho playlist",
                style: GoogleFonts.inter(
                  fontSize: 22,
                  fontWeight: FontWeight.bold,
                  color: AppColors.textPrimary,
                ),
              ),
              const SizedBox(height: 20),
              TextField(
                controller: nameController,
                autofocus: true,
                style: GoogleFonts.inter(fontSize: 16),
                decoration: InputDecoration(
                  labelText: "Tên playlist *",
                  labelStyle: GoogleFonts.inter(color: AppColors.textSecondary),
                  focusedBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(16),
                    borderSide: const BorderSide(color: AppColors.primary, width: 2),
                  ),
                  enabledBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(16),
                    borderSide: BorderSide(color: Colors.grey[300]!, width: 1.5),
                  ),
                  filled: true,
                  fillColor: Colors.grey[50],
                ),
              ),
              const SizedBox(height: 24),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: () => Navigator.pop(context),
                      style: OutlinedButton.styleFrom(
                        padding: const EdgeInsets.symmetric(vertical: 16),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(16),
                        ),
                        side: BorderSide(color: Colors.grey[300]!),
                      ),
                      child: Text(
                        "Hủy",
                        style: GoogleFonts.inter(
                          fontSize: 16,
                          fontWeight: FontWeight.bold,
                          color: AppColors.textSecondary,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 16),
                  Expanded(
                    child: ElevatedButton(
                      onPressed: () async {
                        final name = nameController.text.trim();
                        if (name.isEmpty) {
                          NotificationHelper.showWarning(context, 'Vui lòng nhập tên playlist');
                          return;
                        }

                        try {
                          await libraryVM.createUserPlaylist(name, "");
                          if (context.mounted) {
                            Navigator.pop(context);
                            NotificationHelper.showSuccess(
                              context,
                              "Tạo playlist thành công!",
                            );
                          }
                        } catch (e) {
                          if (context.mounted) {
                            NotificationHelper.showError(
                              context,
                              "Có lỗi xảy ra khi tạo playlist.",
                            );
                          }
                        }
                      },
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.primary,
                        padding: const EdgeInsets.symmetric(vertical: 16),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(16),
                        ),
                        elevation: 0,
                      ),
                      child: Text(
                        "Tạo",
                        style: GoogleFonts.inter(
                          fontSize: 16,
                          fontWeight: FontWeight.bold,
                          color: Colors.white,
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        );
      },
    );
  }

  void _showSearchDialog(BuildContext context) {
    final searchController = TextEditingController();
    final libraryVM = Provider.of<LibraryViewModel>(context, listen: false);
    List<AudioModel> searchResults = List.from(libraryVM.audios);

    showGeneralDialog(
      context: context,
      barrierDismissible: true,
      barrierLabel: "Tìm kiếm",
      barrierColor: Colors.black.withOpacity(0.5),
      transitionDuration: const Duration(milliseconds: 300),
      pageBuilder: (context, anim1, anim2) {
        return StatefulBuilder(
          builder: (context, setState) {
            return Scaffold(
              backgroundColor: AppColors.background,
              appBar: AppBar(
                backgroundColor: Colors.white,
                elevation: 1,
                leading: IconButton(
                  icon: const Icon(Icons.arrow_back, color: AppColors.textPrimary),
                  onPressed: () => Navigator.pop(context),
                ),
                title: TextField(
                  controller: searchController,
                  autofocus: true,
                  style: GoogleFonts.inter(color: AppColors.textPrimary, fontSize: 16),
                  decoration: const InputDecoration(
                    hintText: "Tìm kiếm bài nghe...",
                    border: InputBorder.none,
                  ),
                  onChanged: (val) {
                    final query = val.toLowerCase().trim();
                    setState(() {
                      searchResults = libraryVM.audios.where((a) {
                        return a.title.toLowerCase().contains(query) ||
                            (a.description?.toLowerCase().contains(query) ?? false);
                      }).toList();
                    });
                  },
                ),
                actions: [
                  if (searchController.text.isNotEmpty)
                    IconButton(
                      icon: const Icon(Icons.clear, color: AppColors.textSecondary),
                      onPressed: () {
                        searchController.clear();
                        setState(() {
                          searchResults = List.from(libraryVM.audios);
                        });
                      },
                    ),
                ],
              ),
              body: searchResults.isEmpty
                  ? Center(
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Icon(Icons.search_off_rounded, size: 82, color: Colors.grey[300]),
                          const SizedBox(height: 16),
                          Text(
                            "Không tìm thấy bài nghe",
                            style: GoogleFonts.inter(
                              color: AppColors.textSecondary,
                              fontSize: 16,
                            ),
                          ),
                        ],
                      ),
                    )
                  : AudioGridView(
                      audios: searchResults,
                      onOpen: (audio) {
                        Navigator.pop(context);
                        AudioActions.openDetail(context, audio);
                      },
                      onPlay: (audio) {
                        Navigator.pop(context);
                        AudioActions.play(context, audio);
                      },
                    ),
            );
          },
        );
      },
    );
  }
}

class FavoritesDetailScreen extends StatelessWidget {
  const FavoritesDetailScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final libraryVM = Provider.of<LibraryViewModel>(context);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back, color: AppColors.textPrimary),
          onPressed: () => Navigator.pop(context),
        ),
        title: Text(
          "Audio đã thích",
          style: GoogleFonts.inter(
            color: AppColors.textPrimary,
            fontWeight: FontWeight.bold,
          ),
        ),
      ),
      body: libraryVM.favoriteAudios.isEmpty
          ? _buildEmptyState(
              icon: Icons.favorite_border_rounded,
              title: "Chưa có bài hát nào",
            )
          : AudioGridView(
              audios: libraryVM.favoriteAudios,
              onOpen: (audio) => AudioActions.openDetail(context, audio),
              onPlay: (audio) => AudioActions.play(context, audio),
            ),
    );
  }
}

class RecentDetailScreen extends StatelessWidget {
  const RecentDetailScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final libraryVM = Provider.of<LibraryViewModel>(context);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back, color: AppColors.textPrimary),
          onPressed: () => Navigator.pop(context),
        ),
        title: Text(
          "Nghe gần đây",
          style: GoogleFonts.inter(
            color: AppColors.textPrimary,
            fontWeight: FontWeight.bold,
          ),
        ),
      ),
      body: libraryVM.recentAudios.isEmpty
          ? _buildEmptyState(
              icon: Icons.history_rounded,
              title: "Chưa có lịch sử nghe",
            )
          : AudioGridView(
              audios: libraryVM.recentAudios,
              onOpen: (audio) => AudioActions.openDetail(context, audio),
              onPlay: (audio) => AudioActions.play(context, audio),
            ),
    );
  }
}

class CustomPlaylistDetailScreen extends StatefulWidget {
  final String playlistId;
  final String playlistName;

  const CustomPlaylistDetailScreen({
    super.key,
    required this.playlistId,
    required this.playlistName,
  });

  @override
  State<CustomPlaylistDetailScreen> createState() => _CustomPlaylistDetailScreenState();
}

class _CustomPlaylistDetailScreenState extends State<CustomPlaylistDetailScreen> {
  final ApiService _apiService = ApiService();
  bool _isLoading = true;
  List<AudioModel> _playlistAudios = [];
  String? _description;
  String? _currentPlaylistName;
  bool _isPublic = false;
  String? _playlistCoverUrl;

  @override
  void initState() {
    super.initState();
    _currentPlaylistName = widget.playlistName;
    _fetchDetails();
  }

  Future<void> _fetchDetails({bool showSpinner = true}) async {
    if (!mounted) return;
    if (showSpinner) {
      setState(() => _isLoading = true);
    }
    try {
      final response = await _apiService.get('/playlists/${widget.playlistId}');
      if (response != null && response['data'] != null) {
        final pData = response['data'];
        _description = pData['description'];
        _isPublic = pData['is_public'] ?? false;
        _playlistCoverUrl = pData['cover_url'];
        final String? serverName = pData['name'];
        if (serverName != null && serverName.isNotEmpty) {
          _currentPlaylistName = serverName;
        }
        final audList = pData['audios'] as List? ?? [];
        _playlistAudios = audList.map((a) => AudioModel.fromJson(Map<String, dynamic>.from(a as Map))).toList();
      }
    } catch (e) {
      debugPrint('[PlaylistDetail] Error: $e');
    } finally {
      if (mounted) {
        if (showSpinner) {
          setState(() => _isLoading = false);
        } else {
          setState(() {});
        }
      }
    }
  }

  Future<void> _deletePlaylist() async {
    final confirm = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: AppColors.background,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
        title: Text("Xóa Playlist", style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: AppColors.textPrimary)),
        content: Text("Bạn có chắc chắn muốn xóa playlist này không?", style: GoogleFonts.inter(color: AppColors.textSecondary)),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: Text("Hủy", style: GoogleFonts.inter(color: AppColors.textSecondary, fontWeight: FontWeight.w600)),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            style: FilledButton.styleFrom(
              backgroundColor: Colors.red.shade600,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
            ),
            child: const Text("Xóa", style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
          ),
        ],
      ),
    );

    if (confirm == true) {
      try {
        await _apiService.delete('/playlists/${widget.playlistId}');
        if (mounted) {
          Provider.of<LibraryViewModel>(context, listen: false).fetchUserPlaylists();
          Navigator.pop(context);
          NotificationHelper.showSuccess(context, 'Đã xóa playlist thành công');
        }
      } catch (e) {
        debugPrint('[PlaylistDetail] Delete error: $e');
      }
    }
  }

  void _showPlaylistOptionsMenu() {
    final libraryVM = Provider.of<LibraryViewModel>(context, listen: false);

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      builder: (context) {
        return Padding(
          padding: EdgeInsets.only(
            bottom: MediaQuery.of(context).viewInsets.bottom + 24,
            top: 24,
            left: 24,
            right: 24,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 48,
                  height: 6,
                  decoration: BoxDecoration(
                    color: Colors.grey[300],
                    borderRadius: BorderRadius.circular(3),
                  ),
                ),
              ),
              const SizedBox(height: 24),
              Row(
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  Container(
                    width: 70,
                    height: 70,
                    decoration: BoxDecoration(
                      gradient: _playlistCoverUrl != null && _playlistCoverUrl!.isNotEmpty
                          ? null
                          : const LinearGradient(
                              begin: Alignment.topLeft,
                              end: Alignment.bottomRight,
                              colors: [
                                Color(0xFFC5B4E3),
                                Color(0xFF7B52AB),
                              ],
                            ),
                      borderRadius: BorderRadius.circular(16),
                      boxShadow: [
                        BoxShadow(
                          color: const Color(0xFF7B52AB).withOpacity(0.15),
                          blurRadius: 8,
                          offset: const Offset(0, 3),
                        ),
                      ],
                    ),
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(16),
                      child: _playlistCoverUrl != null && _playlistCoverUrl!.isNotEmpty
                          ? Image.network(
                              _playlistCoverUrl!,
                              fit: BoxFit.cover,
                              errorBuilder: (c, o, s) => const Center(
                                child: Icon(
                                  Icons.playlist_play_rounded,
                                  color: Colors.white,
                                  size: 32,
                                ),
                              ),
                            )
                          : const Center(
                              child: Icon(
                                Icons.playlist_play_rounded,
                                color: Colors.white,
                                size: 32,
                              ),
                            ),
                    ),
                  ),
                  const SizedBox(width: 16),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          _currentPlaylistName ?? widget.playlistName,
                          style: GoogleFonts.inter(
                            fontSize: 18,
                            fontWeight: FontWeight.bold,
                            color: AppColors.textPrimary,
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                        const SizedBox(height: 4),
                        Text(
                          "Trạng thái: ${_isPublic ? 'Công khai' : 'Riêng tư'}",
                          style: GoogleFonts.inter(
                            fontSize: 13,
                            color: AppColors.textSecondary,
                            fontWeight: FontWeight.w500,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              if (_description != null && _description!.isNotEmpty) ...[
                const SizedBox(height: 12),
                Text(
                  _description!,
                  style: GoogleFonts.inter(
                    fontSize: 14,
                    color: AppColors.textSecondary,
                    fontStyle: FontStyle.italic,
                  ),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
              const SizedBox(height: 24),
              const Divider(height: 1),
              const SizedBox(height: 8),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: AppColors.primary.withOpacity(0.1),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(Icons.add_rounded, color: AppColors.primary, size: 22),
                ),
                title: Text(
                  "Thêm vào playlist này",
                  style: GoogleFonts.inter(fontWeight: FontWeight.bold, fontSize: 15, color: AppColors.textPrimary),
                ),
                onTap: () {
                  Navigator.pop(context);
                  _showAddAudiosBottomSheet(context);
                },
              ),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: AppColors.accent.withOpacity(0.1),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(Icons.edit_rounded, color: AppColors.accent, size: 22),
                ),
                title: Text(
                  "Chỉnh sửa playlist",
                  style: GoogleFonts.inter(fontWeight: FontWeight.bold, fontSize: 15, color: AppColors.textPrimary),
                ),
                onTap: () {
                  Navigator.pop(context);
                  _showEditPlaylistBottomSheet();
                },
              ),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: (_isPublic ? Colors.orange : Colors.green).withOpacity(0.1),
                    shape: BoxShape.circle,
                  ),
                  child: Icon(
                    _isPublic ? Icons.lock_outline_rounded : Icons.public_rounded,
                    color: _isPublic ? Colors.orange : Colors.green,
                    size: 22,
                  ),
                ),
                title: Text(
                  _isPublic ? "Đặt thành riêng tư" : "Đặt thành công khai",
                  style: GoogleFonts.inter(fontWeight: FontWeight.bold, fontSize: 15, color: AppColors.textPrimary),
                ),
                onTap: () async {
                  Navigator.pop(context);
                  final success = await libraryVM.updateUserPlaylist(
                    widget.playlistId,
                    _currentPlaylistName ?? widget.playlistName,
                    _description,
                    isPublic: !_isPublic,
                  );
                  if (success && mounted) {
                    await _fetchDetails();
                    NotificationHelper.showSuccess(
                      context,
                      !_isPublic ? 'Đã đặt danh sách thành Công khai' : 'Đã đặt danh sách thành Riêng tư',
                    );
                  }
                },
              ),
              const Divider(height: 16),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: Colors.red.withOpacity(0.1),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(Icons.delete_outline_rounded, color: Colors.red, size: 22),
                ),
                title: Text(
                  "Xóa danh sách",
                  style: GoogleFonts.inter(fontWeight: FontWeight.bold, fontSize: 15, color: Colors.red),
                ),
                onTap: () {
                  Navigator.pop(context);
                  _deletePlaylist();
                },
              ),
              const SizedBox(height: 12),
            ],
          ),
        );
      },
    );
  }

  void _showEditPlaylistBottomSheet() {
    final libraryVM = Provider.of<LibraryViewModel>(context, listen: false);
    final nameController = TextEditingController(text: _currentPlaylistName);
    final descriptionController = TextEditingController(text: _description);
    File? selectedCoverFile;

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setSheetState) {
            return Padding(
              padding: EdgeInsets.only(
                bottom: MediaQuery.of(context).viewInsets.bottom + 24,
                top: 24,
                left: 24,
                right: 24,
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Center(
                    child: Container(
                      width: 48,
                      height: 6,
                      decoration: BoxDecoration(
                        color: Colors.grey[300],
                        borderRadius: BorderRadius.circular(3),
                      ),
                    ),
                  ),
                  const SizedBox(height: 24),
                  Text(
                    "Chỉnh sửa playlist",
                    style: GoogleFonts.inter(
                      fontSize: 22,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 20),
                  

                  Center(
                    child: GestureDetector(
                      onTap: () async {
                        final picker = ImagePicker();
                        final picked = await picker.pickImage(
                          source: ImageSource.gallery,
                          maxWidth: 800,
                          maxHeight: 800,
                          imageQuality: 85,
                        );
                        if (picked != null) {
                          setSheetState(() {
                            selectedCoverFile = File(picked.path);
                          });
                        }
                      },
                      child: Stack(
                        children: [
                          Container(
                            width: 120,
                            height: 120,
                            decoration: BoxDecoration(
                              color: Colors.grey[200],
                              borderRadius: BorderRadius.circular(24),
                              border: Border.all(
                                color: AppColors.primary.withOpacity(0.3),
                                width: 2,
                              ),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withOpacity(0.05),
                                  blurRadius: 8,
                                  offset: const Offset(0, 4),
                                )
                              ]
                            ),
                            child: ClipRRect(
                              borderRadius: BorderRadius.circular(22),
                              child: selectedCoverFile != null
                                  ? Image.file(selectedCoverFile!, fit: BoxFit.cover)
                                  : (_playlistCoverUrl != null && _playlistCoverUrl!.isNotEmpty
                                      ? Image.network(
                                          _playlistCoverUrl!,
                                          fit: BoxFit.cover,
                                          errorBuilder: (c, o, s) => const Icon(
                                            Icons.music_note_rounded,
                                            size: 48,
                                            color: Colors.grey,
                                          ),
                                        )
                                      : const Icon(
                                          Icons.music_note_rounded,
                                          size: 48,
                                          color: Colors.grey,
                                        )),
                            ),
                          ),
                          Positioned(
                            bottom: 0,
                            right: 0,
                            child: Container(
                              padding: const EdgeInsets.all(8),
                              decoration: const BoxDecoration(
                                color: AppColors.primary,
                                shape: BoxShape.circle,
                              ),
                              child: const Icon(
                                Icons.camera_alt_rounded,
                                color: Colors.white,
                                size: 18,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 24),

                  TextField(
                    controller: nameController,
                    style: GoogleFonts.inter(fontSize: 16),
                    decoration: InputDecoration(
                      labelText: "Tên playlist *",
                      labelStyle: GoogleFonts.inter(color: AppColors.textSecondary),
                      focusedBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(16),
                        borderSide: const BorderSide(color: AppColors.primary, width: 2),
                      ),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(16),
                        borderSide: BorderSide(color: Colors.grey[300]!, width: 1.5),
                      ),
                      filled: true,
                      fillColor: Colors.grey[50],
                    ),
                  ),
                  const SizedBox(height: 16),
                  TextField(
                    controller: descriptionController,
                    maxLines: 3,
                    style: GoogleFonts.inter(fontSize: 16),
                    decoration: InputDecoration(
                      labelText: "Mô tả playlist",
                      labelStyle: GoogleFonts.inter(color: AppColors.textSecondary),
                      focusedBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(16),
                        borderSide: const BorderSide(color: AppColors.primary, width: 2),
                      ),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(16),
                        borderSide: BorderSide(color: Colors.grey[300]!, width: 1.5),
                      ),
                      filled: true,
                      fillColor: Colors.grey[50],
                    ),
                  ),
                  const SizedBox(height: 24),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton(
                          onPressed: () => Navigator.pop(context),
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(vertical: 16),
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(16),
                            ),
                            side: BorderSide(color: Colors.grey[300]!),
                          ),
                          child: Text(
                            "Hủy",
                            style: GoogleFonts.inter(
                              fontSize: 16,
                              fontWeight: FontWeight.bold,
                              color: AppColors.textSecondary,
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(width: 16),
                      Expanded(
                        child: ElevatedButton(
                          onPressed: () async {
                            final newName = nameController.text.trim();
                            final newDesc = descriptionController.text.trim();
                            if (newName.isEmpty) return;
                            Navigator.pop(context);
                            final success = await libraryVM.updateUserPlaylist(
                              widget.playlistId,
                              newName,
                              newDesc,
                              isPublic: _isPublic,
                              coverFile: selectedCoverFile,
                            );
                            if (success && mounted) {
                              setState(() {
                                _currentPlaylistName = newName;
                                _description = newDesc;
                              });
                              await _fetchDetails();
                              NotificationHelper.showSuccess(context, 'Đã lưu thay đổi thành công!');
                            }
                          },
                          style: ElevatedButton.styleFrom(
                            backgroundColor: AppColors.primary,
                            padding: const EdgeInsets.symmetric(vertical: 16),
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(16),
                            ),
                            elevation: 0,
                          ),
                          child: Text(
                            "Lưu",
                            style: GoogleFonts.inter(
                              fontSize: 16,
                              fontWeight: FontWeight.bold,
                              color: Colors.white,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            );
          }
        );
      },
    );
  }

  void _showAddAudiosBottomSheet(BuildContext context) {
    final libraryVM = Provider.of<LibraryViewModel>(context, listen: false);
    String activeTab = 'Đề xuất';

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setSheetState) {
            List<AudioModel> currentList = [];
            if (activeTab == 'Đề xuất') {
              currentList = libraryVM.audios;
            } else if (activeTab == 'Gần đây') {
              currentList = libraryVM.recentAudios;
            } else {
              currentList = libraryVM.favoriteAudios;
            }

            return Container(
              height: MediaQuery.of(context).size.height * 0.75,
              padding: const EdgeInsets.fromLTRB(24, 24, 24, 0),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Center(
                    child: Container(
                      width: 48,
                      height: 6,
                      decoration: BoxDecoration(
                        color: Colors.grey[300],
                        borderRadius: BorderRadius.circular(3),
                      ),
                    ),
                  ),
                  const SizedBox(height: 24),
                  Text(
                    "Thêm bài nghe",
                    style: GoogleFonts.inter(
                      fontSize: 22,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 16),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      children: ['Đề xuất', 'Gần đây', 'Đã thích'].map((tab) {
                        final isSelected = activeTab == tab;
                        return GestureDetector(
                          onTap: () {
                            setSheetState(() {
                              activeTab = tab;
                            });
                          },
                          child: Container(
                            margin: const EdgeInsets.only(right: 12),
                            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                            decoration: BoxDecoration(
                              color: isSelected ? AppColors.primary : Colors.grey[100],
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Text(
                              tab == 'Gần đây' ? 'Mới phát gần đây' : (tab == 'Đã thích' ? 'Bài hát đã thích' : 'Đề xuất'),
                              style: GoogleFonts.inter(
                                fontSize: 13,
                                fontWeight: FontWeight.bold,
                                color: isSelected ? Colors.white : AppColors.textSecondary,
                              ),
                            ),
                          ),
                        );
                      }).toList(),
                    ),
                  ),
                  const SizedBox(height: 24),
                  Expanded(
                    child: currentList.isEmpty
                        ? Center(
                            child: Column(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                Icon(Icons.music_off_rounded, size: 64, color: Colors.grey[300]),
                                const SizedBox(height: 16),
                                Text(
                                  "Chưa có bài nghe nào trong mục này",
                                  style: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 14),
                                ),
                              ],
                            ),
                          )
                        : ListView.separated(
                            itemCount: currentList.length,
                            separatorBuilder: (context, index) => const Divider(height: 20, thickness: 0.5),
                            itemBuilder: (context, index) {
                              final audio = currentList[index];
                              final bool isAlreadyAdded = _playlistAudios.any((a) => a.id == audio.id);

                              return Row(
                                children: [
                                  ClipRRect(
                                    borderRadius: BorderRadius.circular(12),
                                    child: Container(
                                      width: 50,
                                      height: 50,
                                      color: Colors.grey[200],
                                      child: audio.thumbnail.isNotEmpty
                                          ? Image.network(
                                              audio.thumbnail,
                                              fit: BoxFit.cover,
                                              errorBuilder: (c, o, s) => const Icon(Icons.music_note, color: Colors.grey),
                                            )
                                          : const Icon(Icons.music_note, color: Colors.grey),
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          audio.title,
                                          style: GoogleFonts.inter(
                                            fontWeight: FontWeight.bold,
                                            fontSize: 14,
                                            color: AppColors.textPrimary,
                                          ),
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                        const SizedBox(height: 2),
                                        Text(
                                          audio.description ?? 'Bài nghe',
                                          style: GoogleFonts.inter(
                                            fontSize: 12,
                                            color: AppColors.textSecondary,
                                          ),
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  IconButton(
                                    icon: isAlreadyAdded
                                        ? const Icon(Icons.check_circle_rounded, color: Colors.green, size: 28)
                                        : const Icon(Icons.add_circle_outline_rounded, color: AppColors.primary, size: 28),
                                    onPressed: isAlreadyAdded
                                        ? null
                                        : () async {
                                            final success = await libraryVM.addAudioToPlaylist(widget.playlistId, audio.id);
                                            if (success) {
                                              await _fetchDetails(showSpinner: false);
                                              setSheetState(() {});
                                              if (mounted) {
                                                NotificationHelper.showSuccess(
                                                  context,
                                                  'Đã thêm "${audio.title}" vào playlist',
                                                  duration: const Duration(seconds: 2),
                                                );
                                              }
                                            }
                                          },
                                  ),
                                ],
                              );
                            },
                          ),
                  ),
                ],
              ),
            );
          },
        );
      },
    );
  }

  Future<void> _removeAudioFromPlaylist(String audioId) async {

    setState(() {
      _playlistAudios.removeWhere((a) => a.id == audioId);
    });

    try {
      await _apiService.post('/playlists/${widget.playlistId}/audios/remove', {'audio_id': audioId});
      if (mounted) {
        Provider.of<LibraryViewModel>(context, listen: false).fetchUserPlaylists();
      }
    } catch (e) {
      debugPrint('[PlaylistDetail] Remove audio error: $e');

      if (mounted) {
        _fetchDetails(showSpinner: false);
      }
    }
  }

  Future<void> _reorderAudios(int oldIndex, int newIndex) async {
    if (newIndex > oldIndex) newIndex -= 1;
    setState(() {
      final item = _playlistAudios.removeAt(oldIndex);
      _playlistAudios.insert(newIndex, item);
    });

    try {
      final ordered = _playlistAudios.map((a) => a.id).toList();
      await _apiService.post('/playlists/${widget.playlistId}/audios/reorder', {'audio_ids': ordered});
    } catch (e) {
      debugPrint('[PlaylistDetail] Reorder error (non-critical): $e');
    }
  }

  @override
  Widget build(BuildContext context) {
    final playbackVM = Provider.of<PlaybackViewModel>(context);
    final authVM = Provider.of<AuthViewModel>(context);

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
            icon: const Icon(Icons.more_vert_rounded, color: AppColors.textPrimary),
            onPressed: _showPlaylistOptionsMenu,
          ),
        ],
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator(color: AppColors.primary))
          : Column(
              children: [

                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 24),
                  child: Column(
                    children: [

                      Center(
                        child: Container(
                          width: 160,
                          height: 160,
                          decoration: BoxDecoration(
                            gradient: (_playlistCoverUrl == null || _playlistCoverUrl!.isEmpty)
                                ? const LinearGradient(
                                    begin: Alignment.topLeft,
                                    end: Alignment.bottomRight,
                                    colors: [Color(0xFFC5B4E3), Color(0xFF7B52AB)],
                                  )
                                : null,
                            borderRadius: BorderRadius.circular(28),
                            boxShadow: [
                              BoxShadow(
                                color: const Color(0xFF7B52AB).withOpacity(0.25),
                                blurRadius: 20,
                                offset: const Offset(0, 8),
                              ),
                            ],
                          ),
                          child: ClipRRect(
                            borderRadius: BorderRadius.circular(28),
                            child: (_playlistCoverUrl != null && _playlistCoverUrl!.isNotEmpty)
                                ? Image.network(_playlistCoverUrl!, fit: BoxFit.cover,
                                    errorBuilder: (c, o, s) => const Center(child: Icon(Icons.playlist_play_rounded, color: Colors.white, size: 64)))
                                : const Center(child: Icon(Icons.playlist_play_rounded, color: Colors.white, size: 64)),
                          ),
                        ),
                      ),
                      const SizedBox(height: 16),


                      Text(
                        _currentPlaylistName ?? widget.playlistName,
                        style: GoogleFonts.inter(fontSize: 22, fontWeight: FontWeight.bold, color: AppColors.textPrimary),
                        textAlign: TextAlign.center,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),


                      if (_description != null && _description!.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        Text(
                          _description!,
                          style: GoogleFonts.inter(fontSize: 14, color: AppColors.textSecondary, fontStyle: FontStyle.italic),
                          textAlign: TextAlign.center,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ],
                      const SizedBox(height: 10),


                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          CircleAvatar(
                            radius: 12,
                            backgroundColor: Colors.grey[200],
                            backgroundImage: authVM.avatarUrl != null && authVM.avatarUrl!.isNotEmpty
                                ? NetworkImage(authVM.avatarUrl!)
                                : null,
                            child: authVM.avatarUrl == null || authVM.avatarUrl!.isEmpty
                                ? const Icon(Icons.person, size: 14, color: Colors.grey)
                                : null,
                          ),
                          const SizedBox(width: 8),
                          Text(
                            authVM.userName,
                            style: GoogleFonts.inter(fontSize: 14, fontWeight: FontWeight.w600, color: AppColors.textPrimary),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),


                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                            decoration: BoxDecoration(
                              color: _isPublic ? Colors.green.withOpacity(0.1) : Colors.grey.withOpacity(0.12),
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(
                                  _isPublic ? Icons.public_rounded : Icons.lock_outline_rounded,
                                  size: 14,
                                  color: _isPublic ? Colors.green : AppColors.textSecondary,
                                ),
                                const SizedBox(width: 5),
                                Text(
                                  _isPublic ? 'Công khai' : 'Riêng tư',
                                  style: GoogleFonts.inter(
                                    fontSize: 13,
                                    fontWeight: FontWeight.w600,
                                    color: _isPublic ? Colors.green : AppColors.textSecondary,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 12),
                          Text(
                            '${_playlistAudios.length} audio',
                            style: GoogleFonts.inter(fontSize: 13, color: AppColors.textSecondary),
                          ),
                          if (_playlistAudios.isNotEmpty) ...[
                            const SizedBox(width: 12),
                            GestureDetector(
                              onTap: () {
                                playbackVM.setPlaylistQueue(_playlistAudios, playlistId: widget.playlistId);
                                playbackVM.selectAudio(_playlistAudios.first, autoPlay: true, keepQueue: true);
                                Navigator.push(context, MaterialPageRoute(builder: (context) => const PlayerScreen()));
                              },
                              child: Container(
                                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 7),
                                decoration: BoxDecoration(
                                  color: AppColors.primary,
                                  borderRadius: BorderRadius.circular(20),
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    const Icon(Icons.play_arrow_rounded, color: Colors.white, size: 16),
                                    const SizedBox(width: 4),
                                    Text('Phát tất cả', style: GoogleFonts.inter(fontSize: 13, fontWeight: FontWeight.bold, color: Colors.white)),
                                  ],
                                ),
                              ),
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: 16),
                      const Divider(height: 1),
                    ],
                  ),
                ),


                Expanded(
                  child: _playlistAudios.isEmpty
                      ? _buildEmptyPlaylistState()
                      : ReorderableListView.builder(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 8),
                          itemCount: _playlistAudios.length,
                          onReorder: _reorderAudios,
                          proxyDecorator: (child, index, animation) => Material(
                            elevation: 6,
                            color: Colors.transparent,
                            shadowColor: Colors.black26,
                            borderRadius: BorderRadius.circular(16),
                            child: child,
                          ),
                          itemBuilder: (context, index) {
                            final audio = _playlistAudios[index];
                            return Dismissible(
                              key: ValueKey(audio.id),
                              direction: DismissDirection.endToStart,
                              background: Container(
                                alignment: Alignment.centerRight,
                                padding: const EdgeInsets.only(right: 24),
                                margin: const EdgeInsets.only(bottom: 16),
                                decoration: BoxDecoration(
                                  color: Colors.red.shade400,
                                  borderRadius: BorderRadius.circular(24),
                                ),
                                child: const Icon(Icons.delete_outline_rounded, color: Colors.white, size: 28),
                              ),
                              confirmDismiss: (direction) async {
                                return await showDialog<bool>(
                                  context: context,
                                  builder: (ctx) => AlertDialog(
                                    backgroundColor: AppColors.background,
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
                                    title: Text('Xóa khỏi playlist', style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: AppColors.textPrimary)),
                                    content: Text('Bỏ "${audio.title}" khỏi playlist này?', style: GoogleFonts.inter(color: AppColors.textSecondary)),
                                    actions: [
                                      TextButton(
                                        onPressed: () => Navigator.pop(ctx, false),
                                        child: Text('Hủy', style: GoogleFonts.inter(color: AppColors.textSecondary, fontWeight: FontWeight.w600)),
                                      ),
                                      FilledButton(
                                        onPressed: () => Navigator.pop(ctx, true),
                                        style: FilledButton.styleFrom(
                                          backgroundColor: Colors.red.shade600,
                                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                                          padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
                                        ),
                                        child: Text('Xóa', style: GoogleFonts.inter(color: Colors.white, fontWeight: FontWeight.bold)),
                                      ),
                                    ],
                                  ),
                                ) ?? false;
                              },
                              onDismissed: (_) => _removeAudioFromPlaylist(audio.id),
                              child: AudioCard(
                                key: ValueKey('card_${audio.id}'),
                                audio: audio,
                                onTap: () {
                                  playbackVM.selectAudio(audio, autoPlay: false);
                                  Navigator.push(context, MaterialPageRoute(builder: (context) => AudioDetailScreen(audio: audio)));
                                },
                                onPlayTap: () {
                                  playbackVM.setPlaylistQueue(_playlistAudios, playlistId: widget.playlistId);
                                  playbackVM.selectAudio(audio, autoPlay: true, keepQueue: true);
                                  Navigator.push(context, MaterialPageRoute(builder: (context) => const PlayerScreen()));
                                },
                              ),
                            );
                          },
                        ),
                ),
              ],
            ),
    );
  }

  Widget _buildEmptyPlaylistState() {
    return Center(
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(Icons.queue_music_rounded, size: 72, color: Colors.grey[300]),
          const SizedBox(height: 16),
          Text('Chưa có audio nào', style: GoogleFonts.inter(fontSize: 16, color: AppColors.textSecondary)),
          const SizedBox(height: 20),
          ElevatedButton.icon(
            onPressed: () => _showAddAudiosBottomSheet(context),
            icon: const Icon(Icons.add_rounded, color: Colors.white),
            label: Text('Thêm audio vào playlist', style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: Colors.white)),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.primary,
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 14),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              elevation: 0,
            ),
          ),
        ],
      ),
    );
  }
}

Widget _buildEmptyState({required IconData icon, required String title}) {
  return Center(
    child: Column(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Icon(icon, size: 80, color: AppColors.textSecondary.withOpacity(0.3)),
        const SizedBox(height: 24),
        Text(title, style: GoogleFonts.inter(fontSize: 18, fontWeight: FontWeight.bold, color: AppColors.textPrimary)),
      ],
    ),
  );
}

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../widgets/thumbnail_widget.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_images.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/library_viewmodel.dart';
import '../../data/models/audio_model.dart';
import '../../utils/notification_helper.dart';
import 'package:flutter/rendering.dart' show ScrollDirection;

class PlayerScreen extends StatefulWidget {
  const PlayerScreen({super.key});

  @override
  State<PlayerScreen> createState() => _PlayerScreenState();
}

class _PlayerScreenState extends State<PlayerScreen> {
  final ScrollController _scrollController = ScrollController();
  int _lastLineIndex = -1;
  bool _showScrollToActive = false;

  bool _wasShowingScript = false;
  
  late final PlaybackViewModel _playbackVM;
  VoidCallback? _playbackLineListener;

  @override
  void initState() {
    super.initState();
    _playbackVM = context.read<PlaybackViewModel>();
    _playbackVM.setFullPlayerActive(true);
    _playbackLineListener = _onPlaybackLineChanged;
    _playbackVM.addListener(_playbackLineListener!);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      context.read<LibraryViewModel>().fetchUserPlaylists();
    });

    _scrollController.addListener(_scrollListener);
  }

  void _onPlaybackLineChanged() {
    if (!mounted) return;
    final currentLine = _playbackVM.currentLineIndex;
    if (currentLine != _lastLineIndex) {
      _scrollToActiveLine(currentLine);
    }
  }

  @override
  void dispose() {
    if (_playbackLineListener != null) {
      _playbackVM.removeListener(_playbackLineListener!);
    }
    if (_playbackVM.isFullPlayerActive) {
      _playbackVM.setFullPlayerActive(false);
      if (_playbackVM.selectedAudio != null && _playbackVM.isPlaying) {
        _playbackVM.enableMiniPlayer();
      }
    }
    _scrollController.removeListener(_scrollListener);
    _scrollController.dispose();
    super.dispose();
  }

  bool _isActiveLineAbove = false;

  bool _isAutoScrollEnabled = true;

  void _scrollListener() {
    if (_scrollController.hasClients) {
      final vm = context.read<PlaybackViewModel>();
      final activeIndex = vm.currentLineIndex;
      if (activeIndex == -1) return;

      final currentOffset = _scrollController.offset;
      final viewportHeight = _scrollController.position.viewportDimension;
      
      final estimatedActiveOffset = 200.0 + (activeIndex * 85.0);

      bool isAbove = false;
      bool isBelow = false;

      final key = _itemKeys[activeIndex];
      if (key != null && key.currentContext != null) {
        try {
          final RenderBox box = key.currentContext!.findRenderObject() as RenderBox;
          final position = box.localToGlobal(Offset.zero, ancestor: context.findRenderObject());
          if (position.dy < 0) isAbove = true;
          if (position.dy > viewportHeight - 100) isBelow = true;
        } catch (_) {
          isAbove = estimatedActiveOffset < currentOffset - 50;
          isBelow = estimatedActiveOffset > currentOffset + viewportHeight - 50;
        }
      } else {
        isAbove = estimatedActiveOffset < currentOffset - 50;
        isBelow = estimatedActiveOffset > currentOffset + viewportHeight - 50;
      }


      if (_scrollController.position.userScrollDirection != ScrollDirection.idle) {
        if (_isAutoScrollEnabled) {
          setState(() => _isAutoScrollEnabled = false);
        }

        if (isAbove || isBelow) {
          if (!_showScrollToActive || _isActiveLineAbove != isAbove) {
            setState(() {
              _showScrollToActive = true;
              _isActiveLineAbove = isAbove;
            });
          }
        } else {
          if (_showScrollToActive) {
            setState(() => _showScrollToActive = false);
          }
        }
      }
    }
  }

  final Map<int, GlobalKey> _itemKeys = {};

  void _scrollToActiveLine(int index, {bool force = false}) {
    if (index == -1 || (!force && index == _lastLineIndex) || !_scrollController.hasClients) return;
    

    if (force) {
      setState(() {
        _isAutoScrollEnabled = true;
        _showScrollToActive = false;
      });
    }

    if (!_isAutoScrollEnabled && !force) return;

    _lastLineIndex = index;
    final key = _itemKeys[index];
    
    if (key != null && key.currentContext != null) {
      Scrollable.ensureVisible(
        key.currentContext!,
        duration: const Duration(milliseconds: 800),
        alignment: 0.5,
        curve: Curves.easeInOutQuart,
      );
    } else {
      final viewportHeight = _scrollController.position.viewportDimension;
      final estimatedOffset = 200.0 + (index * 80.0) - (viewportHeight / 2);
      
      _scrollController.jumpTo(estimatedOffset.clamp(0.0, _scrollController.position.maxScrollExtent));
      
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          final preciseKey = _itemKeys[index];
          if (preciseKey != null && preciseKey.currentContext != null) {
            Scrollable.ensureVisible(
              preciseKey.currentContext!,
              duration: const Duration(milliseconds: 400),
              alignment: 0.5,
              curve: Curves.easeOutCubic,
            );
          }
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final playbackVM = Provider.of<PlaybackViewModel>(context);
    final libraryVM = Provider.of<LibraryViewModel>(context);
    final audio = playbackVM.selectedAudio;

    if (audio == null) {
      return Scaffold(
        backgroundColor: Colors.black,
        body: Center(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(Icons.error_outline, color: Colors.white54, size: 48),
              const SizedBox(height: 16),
              const Text("Không có âm thanh đang phát", style: TextStyle(color: Colors.white70)),
              TextButton(
                onPressed: () => Navigator.of(context).pop(),
                child: const Text("Quay lại", style: TextStyle(color: AppColors.primary)),
              ),
            ],
          ),
        ),
      );
    }




    return PopScope(
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) {
          playbackVM.setFullPlayerActive(false);
          playbackVM.enableMiniPlayer();
        }
      },
      child: Scaffold(
        backgroundColor: AppColors.background,
        appBar: AppBar(
          backgroundColor: Colors.transparent,
          elevation: 0,
          leading: IconButton(
            icon: const Icon(Icons.keyboard_arrow_down,
                size: 32, color: AppColors.textPrimary),
            onPressed: () => Navigator.pop(context),
          ),
          title: Text(
            "Đang phát",
            style: GoogleFonts.inter(
              fontSize: 16,
              fontWeight: FontWeight.bold,
              color: AppColors.textPrimary,
            ),
          ),
          centerTitle: true,
          actions: [
            if (audio.tokens.isNotEmpty)
              IconButton(
                icon: Icon(
                  playbackVM.showScriptInPlayer
                      ? Icons.image_outlined
                      : Icons.description_outlined,
                  color: AppColors.primary,
                ),
                onPressed: () => playbackVM.togglePlayerView(),
              ),
            PopupMenuButton<String>(
              icon: const Icon(Icons.more_vert, color: AppColors.textPrimary, size: 26),
              tooltip: 'Tùy chọn',
              offset: const Offset(0, 48),
              color: AppColors.background,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
              onSelected: (value) {
                if (value == 'playlist') {
                  _showAddToPlaylistBottomSheet(context, audio);
                } else if (value == 'favorite') {
                  libraryVM.toggleFavorite(audio.id, fallbackAudio: audio);
                } else if (value == 'report') {
                  _showReportBottomSheet(context, audio);
                }
              },
              itemBuilder: (BuildContext context) {
                final isFav = libraryVM.isFavorite(audio.id);
                return [
                  PopupMenuItem<String>(
                    value: 'favorite',
                    child: Row(
                      children: [
                        Icon(
                          isFav ? Icons.favorite_rounded : Icons.favorite_border_rounded,
                          color: isFav ? Colors.red : AppColors.textPrimary,
                          size: 20,
                        ),
                        const SizedBox(width: 12),
                        Text(
                          isFav ? 'Bỏ yêu thích' : 'Thêm vào yêu thích',
                          style: GoogleFonts.inter(
                            fontSize: 14,
                            fontWeight: FontWeight.w500,
                            color: AppColors.textPrimary,
                          ),
                        ),
                      ],
                    ),
                  ),
                  PopupMenuItem<String>(
                    value: 'playlist',
                    child: Row(
                      children: [
                        const Icon(Icons.playlist_add_rounded, color: AppColors.textPrimary, size: 20),
                        const SizedBox(width: 12),
                        Text(
                          'Thêm vào playlist',
                          style: GoogleFonts.inter(
                            fontSize: 14,
                            fontWeight: FontWeight.w500,
                            color: AppColors.textPrimary,
                          ),
                        ),
                      ],
                    ),
                  ),
                  PopupMenuItem<String>(
                    value: 'report',
                    child: Row(
                      children: [
                        const Icon(Icons.flag_outlined, color: Colors.red, size: 20),
                        const SizedBox(width: 12),
                        Text(
                          'Báo cáo audio',
                          style: GoogleFonts.inter(
                            fontSize: 14,
                            fontWeight: FontWeight.w500,
                            color: Colors.red,
                          ),
                        ),
                      ],
                    ),
                  ),
                ];
              },
            ),
            const SizedBox(width: 8),
          ],
        ),
        body: SafeArea(
          child: Column(
            children: [
                const SizedBox(height: 10),
                

                if (playbackVM.errorMessage != null)
                  Container(
                    margin: const EdgeInsets.symmetric(horizontal: 24, vertical: 10),
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: Colors.red.withOpacity(0.1),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Text(
                      playbackVM.errorMessage!,
                      style: const TextStyle(color: Colors.red, fontSize: 13),
                      textAlign: TextAlign.center,
                    ),
                  ),


                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 24),
                    child: AnimatedSwitcher(
                      duration: const Duration(milliseconds: 300),
                      child: (playbackVM.showScriptInPlayer && audio.tokens.isNotEmpty)
                          ? _buildScriptView(audio, playbackVM)
                          : _buildCoverView(audio),
                    ),
                  ),
                ),


                Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const SizedBox(height: 10),
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 24),
                      child: _buildProgressBar(playbackVM),
                    ),
                    const SizedBox(height: 10),
                    _buildControls(context, playbackVM),
                    const SizedBox(height: 40),
                  ],
                ),
              ],
            ),
          ),
        ),
      );
  }


  Widget _buildCoverView(dynamic audio) {
    return Column(
      key: const ValueKey("cover"),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: Center(
            child: AspectRatio(
              aspectRatio: 1.0,
              child: ClipRRect(
                borderRadius: BorderRadius.circular(24),
                child: ThumbnailWidget(
                  path: audio.thumbnail,
                  width: double.infinity,
                  height: double.infinity,
                  borderRadius: 24,
                ),
              ),
            ),
          ),
        ),
        const SizedBox(height: 16),
        Text(
          audio.title,
          style: GoogleFonts.inter(
            fontSize: 20,
            fontWeight: FontWeight.w800,
            color: AppColors.textPrimary,
          ),
          textAlign: TextAlign.center,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
        ),
        const SizedBox(height: 4),
        Text(
          audio.source,
          style: GoogleFonts.inter(
            fontSize: 14,
            fontWeight: FontWeight.w500,
            color: AppColors.textPrimary.withOpacity(0.5),
          ),
          textAlign: TextAlign.center,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      ],
    );
  }


  Widget _buildScriptView(dynamic audio, PlaybackViewModel vm) {
    final lines = audio.lines;
    if (lines.isEmpty) return const SizedBox();

    return Stack(
      children: [
        ListView.builder(
          controller: _scrollController,
          itemCount: lines.length,
          cacheExtent: 1000,
          padding: const EdgeInsets.symmetric(vertical: 200),
          itemBuilder: (context, lineIndex) {
            final line = lines[lineIndex];
            final key = _itemKeys.putIfAbsent(lineIndex, () => GlobalKey());
            if (line.text.trim().isEmpty) return const SizedBox.shrink();


            final currentMs = vm.currentPosition.inMilliseconds;
            final nextLineStart = lineIndex + 1 < lines.length ? lines[lineIndex + 1].startTimeMs : 999999999;
            final isLineActive = currentMs >= line.startTimeMs && currentMs < nextLineStart;
                
            return GestureDetector(
              onTap: () => vm.seekTo(line.startTimeMs),
              child: AnimatedScale(
                scale: isLineActive ? 1.08 : 1.0,
                duration: const Duration(milliseconds: 600),
                curve: Curves.easeInOutCubic,
                child: AnimatedContainer(
                  key: key,
                  duration: const Duration(milliseconds: 600),
                  margin: const EdgeInsets.only(bottom: 16),
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(vertical: 4, horizontal: 16),
                  child: Text(
                    line.text,
                    textAlign: TextAlign.center,
                    style: GoogleFonts.inter(
                      fontSize: isLineActive ? 21 : 18,
                      height: 1.4,
                      fontWeight: isLineActive ? FontWeight.w700 : FontWeight.w400,
                      color: isLineActive ? AppColors.primary : AppColors.textPrimary.withOpacity(0.3),
                    ),
                  ),
                ),
              ),
            );
          },
        ),

        AnimatedPositioned(
          duration: const Duration(milliseconds: 300),
          top: (_showScrollToActive && _isActiveLineAbove) ? 10 : -50,
          left: 0,
          right: 0,
          child: AnimatedOpacity(
            duration: const Duration(milliseconds: 300),
            opacity: (_showScrollToActive && _isActiveLineAbove) ? 1.0 : 0.0,
            child: Center(
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () {
                  _scrollToActiveLine(vm.currentLineIndex, force: true);
                },
                child: Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: AppColors.primary.withOpacity(0.9),
                    shape: BoxShape.circle,
                    boxShadow: [
                      BoxShadow(color: Colors.black.withOpacity(0.3), blurRadius: 10)
                    ],
                  ),
                  child: const Icon(Icons.arrow_upward, color: Colors.white, size: 22),
                ),
              ),
            ),
          ),
        ),


        AnimatedPositioned(
          duration: const Duration(milliseconds: 300),
          bottom: (_showScrollToActive && !_isActiveLineAbove) ? 10 : -50,
          left: 0,
          right: 0,
          child: AnimatedOpacity(
            duration: const Duration(milliseconds: 300),
            opacity: (_showScrollToActive && !_isActiveLineAbove) ? 1.0 : 0.0,
            child: Center(
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () {
                  _scrollToActiveLine(vm.currentLineIndex, force: true);
                },
                child: Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: AppColors.primary.withOpacity(0.9),
                    shape: BoxShape.circle,
                    boxShadow: [
                      BoxShadow(color: Colors.black.withOpacity(0.3), blurRadius: 10)
                    ],
                  ),
                  child: const Icon(Icons.arrow_downward, color: Colors.white, size: 22),
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildProgressBar(PlaybackViewModel vm) {
    return Column(
      children: [
        Slider(
          value: vm.progress,
          onChanged: (v) => vm.updateProgress(v),
        ),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              vm.currentTimeFormatted,
              style: GoogleFonts.inter(
                fontSize: 12,
                color: AppColors.textSecondary,
              ),
            ),
            Text(
              vm.durationFormatted,
              style: GoogleFonts.inter(
                fontSize: 12,
                color: AppColors.textSecondary,
              ),
            ),
          ],
        ),
      ],
    );
  }

  Widget _buildControls(BuildContext context, PlaybackViewModel vm) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          if (vm.hasPlaylistQueue) ...[
            IconButton(
              icon: Icon(
                Icons.skip_previous_rounded,
                size: 36,
                color: vm.hasPreviousAudio ? AppColors.textPrimary : AppColors.textSecondary.withOpacity(0.3),
              ),
              tooltip: "Bài trước",
              onPressed: vm.hasPreviousAudio ? () => vm.skipToPrevious() : null,
            ),
            const SizedBox(width: 8),
          ],
          IconButton(
            icon: const Icon(Icons.fast_rewind_rounded, size: 32),
            tooltip: "Lùi 5s",
            onPressed: () => vm.seekBackward(),
          ),

          const SizedBox(width: 16),
          IconButton(
            icon: Icon(
              vm.isPlaying ? Icons.pause_circle_filled : Icons.play_circle_filled,
              size: 72,
              color: AppColors.primary,
            ),
            onPressed: () => vm.togglePlay(),
          ),
          const SizedBox(width: 16),

          IconButton(
            icon: const Icon(Icons.fast_forward_rounded, size: 32),
            tooltip: "Tiến 5s",
            onPressed: () => vm.seekForward(),
          ),

          if (vm.hasPlaylistQueue) ...[
            const SizedBox(width: 8),
            IconButton(
              icon: Icon(
                Icons.skip_next_rounded,
                size: 36,
                color: vm.hasNextAudio ? AppColors.textPrimary : AppColors.textSecondary.withOpacity(0.3),
              ),
              tooltip: "Bài tiếp theo",
              onPressed: vm.hasNextAudio ? () => vm.skipToNext() : null,
            ),
          ],
        ],
      ),
    );
  }

  void _showAddToPlaylistBottomSheet(BuildContext context, AudioModel audio) {
    final libraryVM = Provider.of<LibraryViewModel>(context, listen: false);
    
    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setState) {
            final playlists = libraryVM.userPlaylists;
            
            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 24, horizontal: 20),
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
                    "Thêm vào playlist",
                    style: GoogleFonts.inter(
                      fontSize: 20,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 20),

                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: Container(
                      width: 60,
                      height: 60,
                      decoration: BoxDecoration(
                        color: AppColors.primary.withOpacity(0.1),
                        borderRadius: BorderRadius.circular(16),
                      ),
                      child: const Icon(
                        Icons.playlist_add_rounded,
                        color: AppColors.primary,
                        size: 32,
                      ),
                    ),
                    title: Text(
                      "Tạo playlist mới",
                      style: GoogleFonts.inter(
                        fontWeight: FontWeight.bold,
                        fontSize: 16,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    onTap: () {
                      Navigator.pop(context);
                      _showCreatePlaylistFromPlayer(context, audio);
                    },
                  ),
                  const SizedBox(height: 12),
                  const Divider(height: 1),
                  const SizedBox(height: 12),
                  if (libraryVM.isLoadingPlaylists)
                    const Center(
                      child: Padding(
                        padding: EdgeInsets.all(24.0),
                        child: CircularProgressIndicator(color: AppColors.primary),
                      ),
                    )
                  else if (playlists.isEmpty)
                    Center(
                      child: Padding(
                        padding: const EdgeInsets.symmetric(vertical: 24.0),
                        child: Text(
                          "Bạn chưa có playlist nào",
                          style: GoogleFonts.inter(
                            color: AppColors.textSecondary,
                            fontSize: 14,
                          ),
                        ),
                      ),
                    )
                  else
                    Flexible(
                      child: ListView.separated(
                        shrinkWrap: true,
                        itemCount: playlists.length,
                        separatorBuilder: (context, index) => const SizedBox(height: 12),
                        itemBuilder: (context, index) {
                          final playlist = playlists[index];
                          final name = playlist['name'] ?? 'Không tên';
                          final count = playlist['total_audios'] ?? 0;
                          
                          return ListTile(
                            contentPadding: EdgeInsets.zero,
                            leading: Container(
                              width: 60,
                              height: 60,
                              decoration: BoxDecoration(
                                gradient: const LinearGradient(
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
                                    color: const Color(0xFF7B52AB).withOpacity(0.2),
                                    blurRadius: 6,
                                    offset: const Offset(0, 3),
                                  ),
                                ],
                              ),
                              child: const Center(
                                child: Icon(
                                  Icons.playlist_play_rounded,
                                  color: Colors.white,
                                  size: 28,
                                ),
                              ),
                            ),
                            title: Text(
                              name,
                              style: GoogleFonts.inter(
                                fontWeight: FontWeight.bold,
                                fontSize: 16,
                                color: AppColors.textPrimary,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                            subtitle: Text(
                              "$count audio",
                              style: GoogleFonts.inter(
                                fontSize: 13,
                                color: AppColors.textSecondary,
                              ),
                            ),
                            onTap: () async {
                              Navigator.pop(context);
                              final success = await libraryVM.addAudioToPlaylist(playlist['id'], audio.id);
                              if (success && context.mounted) {
                                  NotificationHelper.showSuccess(
                                    context,
                                    "Đã thêm vào playlist '$name'",
                                  );
                              } else if (context.mounted) {
                                  NotificationHelper.showWarning(
                                    context,
                                    "Bài nghe đã tồn tại trong playlist này hoặc có lỗi xảy ra",
                                  );
                              }
                            },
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

  void _showCreatePlaylistFromPlayer(BuildContext context, AudioModel audio) {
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
                          NotificationHelper.showWarning(
                            context,
                            "Vui lòng nhập tên playlist",
                          );
                          return;
                        }
                        Navigator.pop(context);
                        
                        final success = await libraryVM.createUserPlaylist(name, "");
                        if (success) {
                          String? newPlaylistId;
                          for (var playlist in libraryVM.userPlaylists) {
                            if (playlist['name'] == name) {
                              newPlaylistId = playlist['id'];
                              break;
                            }
                          }
                          
                          if (newPlaylistId != null) {
                            final addSuccess = await libraryVM.addAudioToPlaylist(newPlaylistId, audio.id);
                            if (addSuccess && context.mounted) {
                              NotificationHelper.showSuccess(
                                context,
                                "Đã tạo playlist '$name' và thêm bài nghe thành công!",
                              );
                              return;
                            }
                          }
                          
                          if (context.mounted) {
                            NotificationHelper.showSuccess(
                              context,
                              "Đã tạo playlist '$name'",
                            );
                          }
                        } else if (context.mounted) {
                          NotificationHelper.showError(
                            context,
                            "Có lỗi xảy ra khi tạo playlist.",
                          );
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

  void _showReportBottomSheet(BuildContext context, dynamic audio) {
    String selectedReason = 'spam';
    final descriptionController = TextEditingController();

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setState) {
            final bottomPadding = MediaQuery.of(context).viewInsets.bottom;
            return Container(
              margin: EdgeInsets.only(bottom: bottomPadding),
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 32),
              decoration: BoxDecoration(
                color: AppColors.background,
                borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withOpacity(0.12),
                    blurRadius: 20,
                    offset: const Offset(0, -4),
                  ),
                ],
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [

                    Center(
                      child: Container(
                        width: 40,
                        height: 4,
                        margin: const EdgeInsets.only(bottom: 20),
                        decoration: BoxDecoration(
                          color: AppColors.card,
                          borderRadius: BorderRadius.circular(2),
                        ),
                      ),
                    ),


                    Text(
                      "Báo cáo bài nghe",
                      style: GoogleFonts.inter(
                        fontSize: 20,
                        fontWeight: FontWeight.bold,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      "Hãy chọn lý do báo cáo bài nghe này. Ý kiến của bạn giúp cộng đồng học tập lành mạnh hơn.",
                      style: GoogleFonts.inter(
                        fontSize: 13,
                        color: AppColors.textSecondary,
                        height: 1.4,
                      ),
                    ),
                    const SizedBox(height: 24),


                    Text(
                      "Lý do báo cáo",
                      style: GoogleFonts.inter(
                        fontSize: 14,
                        fontWeight: FontWeight.bold,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 8),


                    Row(
                      children: [
                        _buildReasonChip('spam', 'Spam', selectedReason, (val) => setState(() => selectedReason = val)),
                        const SizedBox(width: 8),
                        _buildReasonChip('inappropriate', 'Không phù hợp', selectedReason, (val) => setState(() => selectedReason = val)),
                        const SizedBox(width: 8),
                        _buildReasonChip('other', 'Khác', selectedReason, (val) => setState(() => selectedReason = val)),
                      ],
                    ),
                    const SizedBox(height: 20),


                    Text(
                      "Mô tả thêm (Tùy chọn)",
                      style: GoogleFonts.inter(
                        fontSize: 14,
                        fontWeight: FontWeight.bold,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 8),


                    TextField(
                      controller: descriptionController,
                      style: GoogleFonts.inter(fontSize: 14, color: AppColors.textPrimary),
                      maxLines: 3,
                      decoration: InputDecoration(
                        hintText: "Mô tả chi tiết vấn đề bạn gặp phải...",
                        hintStyle: GoogleFonts.inter(
                          fontSize: 14,
                          color: AppColors.textSecondary.withOpacity(0.5),
                        ),
                        filled: true,
                        fillColor: Colors.white,
                        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                        border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(12),
                          borderSide: BorderSide(color: AppColors.card),
                        ),
                        enabledBorder: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(12),
                          borderSide: BorderSide(color: AppColors.card),
                        ),
                        focusedBorder: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(12),
                          borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
                        ),
                      ),
                    ),
                    const SizedBox(height: 28),


                    SizedBox(
                      width: double.infinity,
                      height: 52,
                      child: ElevatedButton(
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.primary,
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(16),
                          ),
                          elevation: 0,
                        ),
                        onPressed: () async {
                          Navigator.pop(context);
                          final audioVM = Provider.of<AudioViewModel>(context, listen: false);
                          final success = await audioVM.reportAudio(
                            audioId: audio.id,
                            reason: selectedReason,
                            description: descriptionController.text.trim(),
                          );
                          if (context.mounted) {
                            if (success) {
                              NotificationHelper.showSuccess(context, 'Đã gửi báo cáo thành công.');
                            } else {
                              NotificationHelper.showError(context, 'Có lỗi xảy ra khi gửi báo cáo.');
                            }
                          }
                        },
                        child: Text(
                          "Gửi báo cáo",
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
              ),
            );
          },
        );
      },
    );
  }

  Widget _buildReasonChip(String value, String label, String selected, Function(String) onTap) {
    final isSelected = selected == value;
    return Expanded(
      child: GestureDetector(
        onTap: () => onTap(value),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 200),
          alignment: Alignment.center,
          padding: const EdgeInsets.symmetric(vertical: 10),
          decoration: BoxDecoration(
            color: isSelected ? AppColors.primary : Colors.white,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: isSelected ? AppColors.primary : AppColors.card,
              width: 1,
            ),
            boxShadow: isSelected
                ? [
                    BoxShadow(
                      color: AppColors.primary.withOpacity(0.15),
                      blurRadius: 8,
                      offset: const Offset(0, 4),
                    )
                  ]
                : null,
          ),
          child: Text(
            label,
            style: GoogleFonts.inter(
              fontSize: 12,
              fontWeight: FontWeight.bold,
              color: isSelected ? Colors.white : AppColors.textSecondary,
            ),
            textAlign: TextAlign.center,
          ),
        ),
      ),
    );
  }
}

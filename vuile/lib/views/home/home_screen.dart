import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:image_picker/image_picker.dart';
import 'package:image_cropper/image_cropper.dart';
import 'dart:io';
import 'dart:async';
import '../settings/edit_profile_screen.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/content_limits.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/explore_viewmodel.dart';
import '../../viewmodels/library_viewmodel.dart';
import '../../data/models/banner_model.dart';
import '../audio_detail/audio_detail_screen.dart';
import '../player/player_screen.dart';
import '../../widgets/audio_actions.dart';
import '../../widgets/audio_grid_view.dart';
import '../../widgets/audio_horizontal_shelf.dart';
import '../../services/api_service.dart';
import '../../widgets/app_drawer.dart';
import '../../widgets/completion_banner.dart';
import '../history/history_screen.dart';
import '../playlist/playlist_screen.dart';
import '../explore/explore_screen.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../viewmodels/notification_viewmodel.dart';
import '../notifications/notification_screen.dart';
import '../../data/models/audio_model.dart';
import '../../core/routes/app_router.dart';
import '../../widgets/see_more_button.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  int _currentIndex = 0;
  late ValueNotifier<int> _currentBannerPageNotifier;
  final GlobalKey<ScaffoldState> _scaffoldKey = GlobalKey<ScaffoldState>();
  Timer? _bannerTimer;

  @override
  void initState() {
    super.initState();
    _currentBannerPageNotifier = ValueNotifier<int>(0);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final authVM = context.read<AuthViewModel>();
      if (!authVM.isAuthenticated) return;
      _checkOnboarding();
      final audioVM = context.read<AudioViewModel>();
      final libraryVM = context.read<LibraryViewModel>();
      unawaited(audioVM.loadSessionData());
      unawaited(context.read<PlaybackViewModel>().refreshListeningStreakStatus());
      _startBannerTimer(libraryVM.banners);
      context.read<NotificationViewModel>().fetchUnreadCount();
    });
  }

  @override
  void dispose() {
    _currentBannerPageNotifier.dispose();
    _bannerTimer?.cancel();
    super.dispose();
  }

  void _startBannerTimer(List<BannerModel> banners) {
    _bannerTimer?.cancel();

    int seconds = 3;
    if (banners.isNotEmpty) {
      seconds = banners.first.transitionSpeed;
    }

    if (seconds <= 0) return;

    _bannerTimer = Timer.periodic(Duration(seconds: seconds), (timer) {
      if (!mounted) return;
      final totalPages = banners.length + 1;
      if (totalPages <= 1) return;

      int nextPage = _currentBannerPageNotifier.value + 1;
      if (nextPage >= totalPages) {
        nextPage = 0;
      }

      _currentBannerPageNotifier.value = nextPage;
    });
  }

  Future<void> _checkOnboarding() async {
    final authVM = Provider.of<AuthViewModel>(context, listen: false);


    if (authVM.isNewUser) {

      authVM.clearIsNewUser();

      if (mounted) {
        _showOnboardingDialog();
      }
    }
  }

  void _showOnboardingDialog() {
    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (context) => AlertDialog(
        backgroundColor: AppColors.background,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
        title: Text(
          "Hoàn thành tạo tài khoản",
          style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: AppColors.textPrimary),
        ),
        content: Text(
          "Bạn muốn bổ sung thông tin cá nhân (ảnh đại diện, giới tính, ngày sinh, số điện thoại) ngay bây giờ không?",
          style: GoogleFonts.inter(color: AppColors.textSecondary),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: Text("Để sau", style: GoogleFonts.inter(color: AppColors.textSecondary, fontWeight: FontWeight.w600)),
          ),
          FilledButton(
            onPressed: () {
              Navigator.pop(context);
              Navigator.push(
                context,
                MaterialPageRoute(builder: (context) => const EditProfileScreen()),
              );
            },
            style: FilledButton.styleFrom(
              backgroundColor: AppColors.primary,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
            ),
            child: Text("Cập nhật ngay", style: GoogleFonts.inter(color: Colors.white, fontWeight: FontWeight.bold)),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Consumer<AuthViewModel>(
      builder: (context, authVM, _) {
        if (!authVM.isAuthenticated) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (!context.mounted) return;
            AppRouter.resetToLanding(context);
          });
          return const Scaffold(
            body: Center(child: CircularProgressIndicator(color: AppColors.primary)),
          );
        }

        return Scaffold(
          key: _scaffoldKey,
          backgroundColor: AppColors.background,
          drawer: const AppDrawer(),
          body: SafeArea(
            child: Stack(
              children: [
                _buildTabContent(context),
                if (_currentIndex == 0) _buildStickyCompletionBanner(context),
              ],
            ),
          ),
          bottomNavigationBar: _buildBottomNav(),
        );
      },
    );
  }

  Future<bool> _shouldShowBanner() async {
    final prefs = await SharedPreferences.getInstance();
    final dismissed = prefs.getBool('banner_dismissed') ?? false;
    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    bool isIncomplete = authVM.phone == null || authVM.avatarUrl == null;
    return !dismissed && isIncomplete;
  }

  Widget _buildTabContent(BuildContext context) {
    switch (_currentIndex) {
      case 0:
        return _buildBody(context);
      case 1:
        return const ExploreScreen();
      case 2:
        return const PlaylistScreen();
      default:
        return _buildBody(context);
    }
  }

  Widget _buildStickyCompletionBanner(BuildContext context) {
    return FutureBuilder<bool>(
      future: _shouldShowBanner(),
      builder: (context, snapshot) {
        if (snapshot.data == true) {
          return const Positioned(
            bottom: 16,
            left: 0,
            right: 0,
            child: CompletionBanner(),
          );
        }
        return const SizedBox.shrink();
      },
    );
  }

  Widget _buildBody(BuildContext context) {
    final authVM = Provider.of<AuthViewModel>(context);
    final libraryVM = Provider.of<LibraryViewModel>(context);
    final audioVM = Provider.of<AudioViewModel>(context);

    return RefreshIndicator(
      onRefresh: () async {
        await libraryVM.fetchBanners();
        await libraryVM.fetchAudios();
        await libraryVM.fetchRecentAudios();
        await libraryVM.fetchInProgressAudios();
        if (mounted) _startBannerTimer(libraryVM.banners);
      },
      color: AppColors.primary,
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(24.0),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _buildUnifiedHeader(context, authVM),
            const SizedBox(height: 32),
            _buildBannersWidget(context, authVM, libraryVM, audioVM),
            const SizedBox(height: 32),
            _buildAudioSections(context, libraryVM),
            const SizedBox(height: 120),
          ],
        ),
      ),
    );
  }

  Widget _buildAudioSections(BuildContext context, LibraryViewModel libraryVM) {
    if (libraryVM.isLoading && libraryVM.audios.isEmpty) {
      return const SizedBox(
        height: 200,
        child: Center(
          child: CircularProgressIndicator(color: AppColors.primary),
        ),
      );
    }

    if (libraryVM.errorMessage != null && libraryVM.audios.isEmpty) {
      return SizedBox(
        height: 200,
        child: Center(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(Icons.error_outline, size: 48, color: Colors.red),
              const SizedBox(height: 16),
              Text(
                "Lỗi tải dữ liệu: ${libraryVM.errorMessage}",
                style: GoogleFonts.inter(color: Colors.red, fontSize: 14),
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 16),
              ElevatedButton(
                onPressed: () => libraryVM.fetchAudios(),
                style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary),
                child: const Text("Tải lại", style: TextStyle(color: Colors.white)),
              ),
            ],
          ),
        ),
      );
    }

    if (libraryVM.audios.isEmpty) {
      return SizedBox(
        height: 200,
        child: Center(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(Icons.music_off_outlined, size: 48, color: Colors.grey),
              const SizedBox(height: 16),
              Text(
                "Không có bài học nào được tìm thấy.",
                style: GoogleFonts.inter(color: Colors.grey, fontSize: 14),
              ),
              const SizedBox(height: 16),
              ElevatedButton(
                onPressed: () => libraryVM.fetchAudios(),
                style: ElevatedButton.styleFrom(backgroundColor: AppColors.primary),
                child: const Text("Tải lại", style: TextStyle(color: Colors.white)),
              ),
            ],
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (libraryVM.isLoadingRecent || libraryVM.recentAudios.isNotEmpty) ...[
          libraryVM.isLoadingRecent
              ? const SizedBox(
                  height: 188,
                  child: Center(child: CircularProgressIndicator(color: AppColors.primary)),
                )
              : AudioHorizontalShelf(
                  title: 'Gần đây',
                  audios: libraryVM.recentAudios.take(ContentLimits.homeRecent).toList(),
                  headerPadding: EdgeInsets.zero,
                  shelfPadding: EdgeInsets.zero,
                  onOpen: (audio) => AudioActions.openDetail(context, audio),
                  onPlay: (audio) => AudioActions.play(context, audio),
                  onSeeMore: libraryVM.recentAudios.length > ContentLimits.homeRecent
                      ? () {
                          Navigator.push(
                            context,
                            MaterialPageRoute(builder: (context) => const HistoryScreen()),
                          );
                        }
                      : null,
                ),
          const SizedBox(height: 32),
        ],
        if (libraryVM.isLoadingInProgress || libraryVM.inProgressAudios.isNotEmpty) ...[
          libraryVM.isLoadingInProgress
              ? const SizedBox(
                  height: 188,
                  child: Center(child: CircularProgressIndicator(color: AppColors.primary)),
                )
              : AudioHorizontalShelf(
                  title: 'Bài chép chưa hoàn thành',
                  audios: libraryVM.inProgressAudios.take(ContentLimits.homeInProgress).toList(),
                  headerPadding: EdgeInsets.zero,
                  shelfPadding: EdgeInsets.zero,
                  onOpen: (audio) => AudioActions.openDetail(context, audio),
                  onPlay: (audio) => AudioActions.play(context, audio),
                  onSeeMore: libraryVM.inProgressAudios.length > ContentLimits.homeInProgress
                      ? () => setState(() => _currentIndex = 3)
                      : null,
                ),
          const SizedBox(height: 32),
        ],
        AudioHorizontalShelf(
          title: 'Mới phát hành',
          audios: libraryVM.audios.take(ContentLimits.homeNewRelease).toList(),
          headerPadding: EdgeInsets.zero,
          shelfPadding: EdgeInsets.zero,
          onOpen: (audio) => AudioActions.openDetail(context, audio),
          onPlay: (audio) => AudioActions.play(context, audio),
          onSeeMore: libraryVM.audios.length > ContentLimits.homeNewRelease
              ? _navigateToExploreExpanded
              : null,
        ),
        if (_featuredAudios(libraryVM.audios).isNotEmpty) ...[
          const SizedBox(height: 32),
          _buildSectionTitle(
            'Nổi bật',
            onSeeMore: _hasMoreFeatured(libraryVM.audios)
                ? _navigateToExploreExpanded
                : null,
          ),
          const SizedBox(height: 16),
          AudioGridView(
            audios: _featuredAudios(libraryVM.audios),
            padding: EdgeInsets.zero,
            shrinkWrap: true,
            onOpen: (audio) => AudioActions.openDetail(context, audio),
            onPlay: (audio) => AudioActions.play(context, audio),
          ),
        ],
      ],
    );
  }

  Widget _buildUnifiedHeader(BuildContext context, AuthViewModel authVM) {
    return GestureDetector(
      onTap: () => _scaffoldKey.currentState?.openDrawer(),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        decoration: BoxDecoration(
          color: AppColors.card,
          borderRadius: BorderRadius.circular(32),
          boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.05), blurRadius: 10)],
        ),
        child: Row(
          children: [
            CircleAvatar(
              radius: 22,
              backgroundColor: AppColors.accent,
              backgroundImage: authVM.avatarUrl != null
                ? (authVM.avatarUrl!.startsWith('http')
                    ? NetworkImage(authVM.avatarUrl!)
                    : NetworkImage('${ApiService.baseUrl.replaceAll('/api', '')}/storage/${authVM.avatarUrl!}')) as ImageProvider
                : null,
              child: authVM.avatarUrl == null ? const Icon(Icons.person, color: Colors.white) : null,
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    "Chào mừng quay trở lại,",
                    style: GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary),
                  ),
                  Text(
                    authVM.userName,
                    style: GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.bold, color: AppColors.textPrimary),
                  ),
                ],
              ),
            ),
            Row(
              children: [
                const Icon(Icons.local_fire_department, color: Colors.orange, size: 20),
                const SizedBox(width: 4),
                Text(
                  "${authVM.currentStreak}",
                  style: GoogleFonts.inter(fontWeight: FontWeight.bold, fontSize: 16),
                ),
                const SizedBox(width: 12),
                Container(
                  height: 16,
                  width: 1,
                  color: Colors.grey[300],
                ),
                const SizedBox(width: 10),
                Consumer<NotificationViewModel>(
                  builder: (context, notiVM, _) {
                    return GestureDetector(
                      behavior: HitTestBehavior.opaque,
                      onTap: () {
                        Navigator.push(
                          context,
                          MaterialPageRoute(builder: (context) => const NotificationScreen()),
                        );
                      },
                      child: Stack(
                        clipBehavior: Clip.none,
                        children: [
                          const Icon(
                            Icons.notifications_outlined,
                            color: AppColors.primary,
                            size: 22,
                          ),
                          if (notiVM.unreadCount > 0)
                            Positioned(
                              right: -2,
                              top: -2,
                              child: Container(
                                padding: const EdgeInsets.all(1.5),
                                decoration: const BoxDecoration(
                                  color: AppColors.accent,
                                  shape: BoxShape.circle,
                                ),
                                constraints: const BoxConstraints(
                                  minWidth: 13,
                                  minHeight: 13,
                                ),
                                child: Text(
                                  "${notiVM.unreadCount}",
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 8,
                                    fontWeight: FontWeight.bold,
                                  ),
                                  textAlign: TextAlign.center,
                                ),
                              ),
                            ),
                        ],
                      ),
                    );
                  },
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildBottomNav() {
    return BottomNavigationBar(
      currentIndex: _currentIndex,
      onTap: (index) {
        setState(() => _currentIndex = index);
        if (index == 1) {
          final exploreVM = context.read<ExploreViewModel>();
          exploreVM.fetchExploreAudios();
          exploreVM.fetchExploreBanners();
        }
      },
      type: BottomNavigationBarType.fixed,
      backgroundColor: Colors.white,
      selectedItemColor: AppColors.primary,
      unselectedItemColor: AppColors.textSecondary.withOpacity(0.5),
      items: const [
        BottomNavigationBarItem(icon: Icon(Icons.home_filled), label: "Trang chủ"),
        BottomNavigationBarItem(icon: Icon(Icons.explore_outlined), label: "Khám phá"),
        BottomNavigationBarItem(icon: Icon(Icons.library_books_outlined), label: "Thư viện"),
      ],
    );
  }

  void _swipeNext(List<BannerModel> banners, int totalPages) {
    int nextPage = _currentBannerPageNotifier.value + 1;
    if (nextPage >= totalPages) nextPage = 0;
    _currentBannerPageNotifier.value = nextPage;
    _startBannerTimer(banners);
  }

  void _swipePrev(List<BannerModel> banners, int totalPages) {
    int prevPage = _currentBannerPageNotifier.value - 1;
    if (prevPage < 0) prevPage = totalPages - 1;
    _currentBannerPageNotifier.value = prevPage;
    _startBannerTimer(banners);
  }

  Widget _buildBannersWidget(
    BuildContext context,
    AuthViewModel authVM,
    LibraryViewModel libraryVM,
    AudioViewModel audioVM,
  ) {
    final banners = libraryVM.banners;
    final totalPages = banners.length + 1;

    return SizedBox(
      height: 120,
      child: Stack(
        children: [
          ValueListenableBuilder<int>(
            valueListenable: _currentBannerPageNotifier,
            builder: (context, currentPage, child) {
              return AnimatedSwitcher(
                duration: const Duration(milliseconds: 550),
                transitionBuilder: (Widget child, Animation<double> animation) {
                  return FadeTransition(
                    opacity: animation,
                    child: child,
                  );
                },
                child: KeyedSubtree(
                  key: ValueKey<int>(currentPage),
                  child: _buildBannerItem(context, currentPage, banners, authVM, libraryVM, audioVM),
                ),
              );
            },
          ),
          if (totalPages > 1)
            Positioned(
              right: 12,
              bottom: 10,
              child: ValueListenableBuilder<int>(
                valueListenable: _currentBannerPageNotifier,
                builder: (context, currentPage, child) {
                  return _buildBannerPageBadge('${currentPage + 1}/$totalPages');
                },
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildBannerPageBadge(String label) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: Colors.black.withValues(alpha: 0.35),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Text(
        label,
        style: GoogleFonts.inter(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: Colors.white.withValues(alpha: 0.95),
        ),
      ),
    );
  }

  Widget _buildBannerItem(
    BuildContext context,
    int index,
    List<BannerModel> banners,
    AuthViewModel authVM,
    LibraryViewModel libraryVM,
    AudioViewModel audioVM,
  ) {
    final totalPages = banners.length + 1;
    if (index == 0) {

      return GestureDetector(
        behavior: HitTestBehavior.opaque,
        onHorizontalDragEnd: (details) {
          if (totalPages <= 1 || details.primaryVelocity == null) return;
          if (details.primaryVelocity! < 0) {
            _swipeNext(banners, totalPages);
          } else if (details.primaryVelocity! > 0) {
            _swipePrev(banners, totalPages);
          }
        },
        child: ClipRRect(
          borderRadius: BorderRadius.circular(24),
          child: Container(
            decoration: const BoxDecoration(
              color: Color(0xFF4C3024),
            ),
            child: Stack(
              fit: StackFit.expand,
              children: [
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
                  child: Row(
                    children: [
                      const Icon(Icons.whatshot, color: Colors.orange, size: 40),
                      const SizedBox(width: 16),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Text(
                              "Chuỗi ${authVM.currentStreak} ngày học tập!",
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: GoogleFonts.inter(
                                color: Colors.white,
                                fontWeight: FontWeight.bold,
                                fontSize: 18,
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              "Đừng bỏ lỡ bài học hôm nay nhé.",
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: GoogleFonts.inter(
                                color: Colors.white.withOpacity(0.85),
                                fontSize: 14,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      );
    }


    final banner = banners[index - 1];
    final hasNetworkImage = banner.imageUrl.isNotEmpty && banner.imageUrl.startsWith('http');

    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () async {
        if (banner.linkType == 'audio' && banner.linkId != null && banner.linkId!.isNotEmpty) {
          final targetAudio = await libraryVM.fetchAudioDetails(banner.linkId!);
          if (targetAudio != null) {
            context.read<PlaybackViewModel>().selectAudio(targetAudio, autoPlay: false);
            if (context.mounted) {
              Navigator.push(
                context,
                MaterialPageRoute(builder: (context) => AudioDetailScreen(audio: targetAudio)),
              );
            }
          }
        } else if (banner.linkType == 'external' && banner.linkUrl != null && banner.linkUrl!.isNotEmpty) {
          final uri = Uri.parse(banner.linkUrl!);
          try {
            await launchUrl(uri, mode: LaunchMode.externalApplication);
          } catch (e) {
            debugPrint('[Banner] Error launching URL: $e');
          }
        }
      },
      onHorizontalDragEnd: (details) {
        if (totalPages <= 1 || details.primaryVelocity == null) return;
        if (details.primaryVelocity! < 0) {
          _swipeNext(banners, totalPages);
        } else if (details.primaryVelocity! > 0) {
          _swipePrev(banners, totalPages);
        }
      },
      child: ClipRRect(
        borderRadius: BorderRadius.circular(24),
        child: Container(
          decoration: const BoxDecoration(
            color: Color(0xFF4C3024),
          ),
          child: Stack(
            fit: StackFit.expand,
            children: [
              if (hasNetworkImage)
                Image.network(
                  banner.imageUrl,
                  fit: BoxFit.cover,
                  errorBuilder: (context, error, stackTrace) => Container(
                    color: const Color(0xFF4C3024),
                    child: const Icon(Icons.broken_image_outlined, color: Colors.white54, size: 36),
                  ),
                ),
              Container(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.centerLeft,
                    end: Alignment.centerRight,
                    colors: [
                      Colors.black.withOpacity(hasNetworkImage ? 0.75 : 0.0),
                      Colors.black.withOpacity(hasNetworkImage ? 0.15 : 0.0),
                    ],
                  ),
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
                child: Row(
                  children: [
                    if (!hasNetworkImage) ...[
                      const Icon(Icons.whatshot, color: Colors.orange, size: 40),
                      const SizedBox(width: 16),
                    ],
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Text(
                            banner.title,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: GoogleFonts.inter(
                              color: Colors.white,
                              fontWeight: FontWeight.bold,
                              fontSize: 18,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            banner.description,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: GoogleFonts.inter(
                              color: Colors.white.withOpacity(0.85),
                              fontSize: 14,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _navigateToExploreExpanded() {
    context.read<ExploreViewModel>().requestExpandBrowseGrid();
    setState(() => _currentIndex = 2);
  }

  List<AudioModel> _featuredAudios(List<AudioModel> audios) {
    if (audios.length <= ContentLimits.homeNewRelease) {
      return const [];
    }
    return audios
        .skip(ContentLimits.homeNewRelease)
        .take(ContentLimits.homeFeaturedGrid)
        .toList();
  }

  bool _hasMoreFeatured(List<AudioModel> audios) {
    return audios.length > ContentLimits.homeNewRelease + ContentLimits.homeFeaturedGrid;
  }

  Widget _buildSectionTitle(String title, {VoidCallback? onSeeMore}) {
    return Row(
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
        if (onSeeMore != null) SeeMoreButton(onTap: onSeeMore),
      ],
    );
  }
}

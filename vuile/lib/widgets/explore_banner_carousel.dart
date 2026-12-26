import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:url_launcher/url_launcher.dart';
import '../core/constants/app_colors.dart';
import '../data/models/banner_model.dart';
import 'package:provider/provider.dart';
import '../viewmodels/library_viewmodel.dart';
import '../viewmodels/playback_viewmodel.dart';
import '../core/routes/app_router.dart';

class ExploreBannerCarousel extends StatefulWidget {
  final List<BannerModel> banners;
  final PlaybackViewModel playbackVM;

  const ExploreBannerCarousel({
    super.key,
    required this.banners,
    required this.playbackVM,
  });

  @override
  State<ExploreBannerCarousel> createState() => _ExploreBannerCarouselState();
}

class _ExploreBannerCarouselState extends State<ExploreBannerCarousel> {
  late final PageController _pageController;
  int _currentPage = 0;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _pageController = PageController();
    _startTimer();
  }

  @override
  void didUpdateWidget(covariant ExploreBannerCarousel oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.banners.length != widget.banners.length ||
        (widget.banners.isNotEmpty &&
            oldWidget.banners.isNotEmpty &&
            oldWidget.banners.first.transitionSpeed != widget.banners.first.transitionSpeed)) {
      _startTimer();
    }
  }

  void _startTimer() {
    _timer?.cancel();
    if (widget.banners.length <= 1) return;

    final seconds = widget.banners.first.transitionSpeed;
    if (seconds <= 0) return;

    _timer = Timer.periodic(Duration(seconds: seconds), (_) {
      if (!mounted || widget.banners.length <= 1) return;
      final next = (_currentPage + 1) % widget.banners.length;
      _pageController.animateToPage(
        next,
        duration: const Duration(milliseconds: 450),
        curve: Curves.easeInOut,
      );
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _pageController.dispose();
    super.dispose();
  }

  Future<void> _onBannerTap(BannerModel banner) async {
    if (banner.linkType == 'audio' && banner.linkId != null && banner.linkId!.isNotEmpty) {
      final targetAudio = await context.read<LibraryViewModel>().fetchAudioDetails(banner.linkId!);
      if (targetAudio != null && mounted) {
        widget.playbackVM.selectAudio(targetAudio, autoPlay: false);
        AppRouter.toAudioDetail(context, targetAudio);
      }
    } else if (banner.linkType == 'external' &&
        banner.linkUrl != null &&
        banner.linkUrl!.isNotEmpty) {
      final uri = Uri.parse(banner.linkUrl!);
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (widget.banners.isEmpty) return const SizedBox.shrink();

    return SizedBox(
      height: 140,
      child: Stack(
        children: [
          PageView.builder(
            controller: _pageController,
            itemCount: widget.banners.length,
            onPageChanged: (index) {
              setState(() => _currentPage = index);
              _startTimer();
            },
            itemBuilder: (context, index) {
              final banner = widget.banners[index];
              final hasImage = banner.imageUrl.isNotEmpty && banner.imageUrl.startsWith('http');

              return GestureDetector(
                onTap: () => _onBannerTap(banner),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(20),
                  child: Container(
                    color: const Color(0xFF4B2E2B),
                    child: Stack(
                      fit: StackFit.expand,
                      children: [
                        if (hasImage)
                          Image.network(
                            banner.imageUrl,
                            fit: BoxFit.cover,
                            errorBuilder: (_, __, ___) => Container(color: const Color(0xFF4B2E2B)),
                          ),
                        Container(
                          decoration: BoxDecoration(
                            gradient: LinearGradient(
                              begin: Alignment.centerLeft,
                              end: Alignment.centerRight,
                              colors: [
                                Colors.black.withValues(alpha: hasImage ? 0.72 : 0.0),
                                Colors.black.withValues(alpha: hasImage ? 0.12 : 0.0),
                              ],
                            ),
                          ),
                        ),
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 18),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Text(
                                banner.title,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: GoogleFonts.inter(
                                  fontSize: 18,
                                  fontWeight: FontWeight.bold,
                                  color: Colors.white,
                                ),
                              ),
                              if (banner.description.isNotEmpty) ...[
                                const SizedBox(height: 6),
                                Text(
                                  banner.description,
                                  maxLines: 2,
                                  overflow: TextOverflow.ellipsis,
                                  style: GoogleFonts.inter(
                                    fontSize: 13,
                                    color: Colors.white.withValues(alpha: 0.88),
                                    height: 1.35,
                                  ),
                                ),
                              ],
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              );
            },
          ),
          if (widget.banners.length > 1)
            Positioned(
              right: 12,
              bottom: 10,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: Colors.black.withValues(alpha: 0.35),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Text(
                  '${_currentPage + 1}/${widget.banners.length}',
                  style: GoogleFonts.inter(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: Colors.white.withValues(alpha: 0.95),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

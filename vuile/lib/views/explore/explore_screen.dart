import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/content_limits.dart';
import '../../data/models/audio_model.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../viewmodels/explore_viewmodel.dart';
import '../../viewmodels/library_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../widgets/audio_actions.dart';
import '../../widgets/audio_grid_tile.dart';
import '../../widgets/audio_horizontal_shelf.dart';
import '../../widgets/explore_banner_carousel.dart';
import '../../widgets/system_playlist_cover_shelf.dart';
import '../../widgets/see_more_button.dart';
import '../../widgets/thumbnail_widget.dart';

String _exploreDifficultyLabel(String? name) {
  switch (name?.toLowerCase()) {
    case 'easy':
    case 'dễ':
      return 'Dễ';
    case 'hard':
    case 'khó':
      return 'Khó';
    default:
      return name ?? '';
  }
}

class ExploreScreen extends StatefulWidget {
  final bool autoFocusSearch;

  const ExploreScreen({
    super.key,
    this.autoFocusSearch = false,
  });

  @override
  State<ExploreScreen> createState() => _ExploreScreenState();
}

class _ExploreScreenState extends State<ExploreScreen> {
  final TextEditingController _searchController = TextEditingController();
  final FocusNode _searchFocusNode = FocusNode();
  final ScrollController _scrollController = ScrollController();
  Timer? _debounce;
  bool _browseGridExpanded = false;
  ExploreViewModel? _exploreVM;
  bool _exploreListenerAttached = false;

  static const _fallbackTopicColors = [
    AppColors.primary,
    Color(0xFF6B4C41),
    Color(0xFF8B6B52),
    Color(0xFF5C4033),
    Color(0xFF7A5C4F),
    Color(0xFF9A7B62),
  ];

  @override
  void initState() {
    super.initState();
    _searchController.addListener(() {
      if (mounted) setState(() {});
    });
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      final audioVM = context.read<AudioViewModel>();
      final exploreVM = context.read<ExploreViewModel>();
      if (audioVM.categories.isEmpty || audioVM.tags.isEmpty || audioVM.exploreTopics.isEmpty) {
        await audioVM.fetchFilterOptions();
        exploreVM.applyExploreTopics(audioVM.exploreTopics);
      } else if (exploreVM.exploreTopics.isEmpty) {
        exploreVM.applyExploreTopics(audioVM.exploreTopics);
      }
      await Future.wait([
        exploreVM.fetchSystemPlaylists(),
        exploreVM.fetchExploreBanners(),
        exploreVM.fetchExploreAudios(),
      ]);
      if (widget.autoFocusSearch && mounted) {
        _searchFocusNode.requestFocus();
      }
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_exploreListenerAttached) {
      _exploreVM = context.read<ExploreViewModel>();
      _exploreVM!.addListener(_onExploreViewModelChanged);
      _exploreListenerAttached = true;
      _handleExpandGridRequest();
    }
  }

  @override
  void dispose() {
    _exploreVM?.removeListener(_onExploreViewModelChanged);
    _debounce?.cancel();
    _searchController.dispose();
    _searchFocusNode.dispose();
    _scrollController.dispose();
    super.dispose();
  }

  void _onExploreViewModelChanged() {
    _handleExpandGridRequest();
  }

  void _handleExpandGridRequest() {
    if (!mounted) return;
    final exploreVM = _exploreVM ?? context.read<ExploreViewModel>();
    if (!exploreVM.shouldExpandGridOnLoad) return;

    exploreVM.consumeExpandBrowseGridRequest();
    setState(() => _browseGridExpanded = true);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _scrollToResults();
    });
  }

  void _onSearchChanged(String value, ExploreViewModel exploreVM) {
    exploreVM.setExploreSearch(value);
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      exploreVM.fetchExploreAudios();
    });
  }

  Future<void> _applyFilters(ExploreViewModel exploreVM) async {
    setState(() => _browseGridExpanded = false);
    await exploreVM.fetchExploreAudios();
  }

  bool _isBrowseMode(ExploreViewModel exploreVM) =>
      !exploreVM.hasActiveExploreFilters && _searchController.text.trim().isEmpty;

  int _filterBadgeCount(ExploreViewModel exploreVM) {
    var count = exploreVM.exploreTagIds.length;
    if (exploreVM.exploreCategoryId != null) count++;
    if (exploreVM.exploreDifficultyId != null) count++;
    if (exploreVM.exploreTopicId != null) count++;
    return count;
  }

  Map<String, dynamic>? _findOption(List<Map<String, dynamic>> items, String id) {
    for (final item in items) {
      if (item['id'].toString() == id) return item;
    }
    return null;
  }

  List<_ActiveFilterChip> _activeFilterChips(
    AudioViewModel audioVM,
    ExploreViewModel exploreVM,
  ) {
    final chips = <_ActiveFilterChip>[];

    if (exploreVM.exploreDifficultyId != null) {
      final item = _findOption(audioVM.difficulties, exploreVM.exploreDifficultyId!);
      if (item != null) {
        final difficultyLabel = _exploreDifficultyLabel(item['name']?.toString());
        chips.add(_ActiveFilterChip(
          label: difficultyLabel.isEmpty ? 'Độ khó' : difficultyLabel,
          onRemove: () async {
            exploreVM.setExploreDifficulty(null);
            await _applyFilters(exploreVM);
          },
        ));
      }
    }

    if (exploreVM.exploreCategoryId != null) {
      final item = _findOption(audioVM.categories, exploreVM.exploreCategoryId!);
      if (item != null) {
        chips.add(_ActiveFilterChip(
          label: item['name']?.toString() ?? 'Thể loại',
          onRemove: () async {
            exploreVM.setExploreCategory(null);
            await _applyFilters(exploreVM);
          },
        ));
      }
    }

    if (exploreVM.exploreTopicId != null) {
      final item = _findOption(exploreVM.exploreTopics, exploreVM.exploreTopicId!);
      if (item != null) {
        chips.add(_ActiveFilterChip(
          label: item['name']?.toString() ?? 'Chủ đề',
          onRemove: () async {
            exploreVM.setSingleExploreTopic(null);
            await _applyFilters(exploreVM);
          },
        ));
      }
    }

    for (final tagId in exploreVM.exploreTagIds) {
      final item = _findOption(audioVM.tags, tagId);
      if (item != null) {
        chips.add(_ActiveFilterChip(
          label: item['name']?.toString() ?? 'Thẻ',
          onRemove: () async {
            exploreVM.toggleExploreTag(tagId);
            await _applyFilters(exploreVM);
          },
        ));
      }
    }

    return chips;
  }

  Future<void> _openFilterSheet(
    AudioViewModel audioVM,
    ExploreViewModel exploreVM,
  ) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.background,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => _ExploreFilterSheet(
        audioVM: audioVM,
        exploreVM: exploreVM,
        onApply: () => _applyFilters(exploreVM),
      ),
    );
  }

  Future<void> _selectExploreTopic(ExploreViewModel exploreVM, String id) async {
    final isSelected = exploreVM.exploreTopicId == id;
    exploreVM.setSingleExploreTopic(isSelected ? null : id);
    await _applyFilters(exploreVM);
    _scrollToResults();
  }

  void _scrollToResults() {
    if (!_scrollController.hasClients) return;
    _scrollController.animateTo(
      320,
      duration: const Duration(milliseconds: 350),
      curve: Curves.easeOut,
    );
  }

  Color _topicFallbackColor(int index) =>
      _fallbackTopicColors[index % _fallbackTopicColors.length];

  Color? _parseHexColor(String? hex) {
    if (hex == null || hex.isEmpty) return null;
    final normalized = hex.replaceAll('#', '');
    if (normalized.length != 6) return null;
    final value = int.tryParse(normalized, radix: 16);
    if (value == null) return null;
    return Color(0xFF000000 | value);
  }

  @override
  Widget build(BuildContext context) {
    final audioVM = Provider.of<AudioViewModel>(context);
    final exploreVM = Provider.of<ExploreViewModel>(context);
    final playbackVM = Provider.of<PlaybackViewModel>(context);
    final libraryVM = Provider.of<LibraryViewModel>(context);
    final activeChips = _activeFilterChips(audioVM, exploreVM);
    final filterCount = _filterBadgeCount(exploreVM);
    final browseMode = _isBrowseMode(exploreVM);
    final newReleases = browseMode
        ? exploreVM.exploreAudios.take(ContentLimits.exploreNewRelease).toList()
        : const <AudioModel>[];
    final browseGridAudios = browseMode && !_browseGridExpanded
        ? exploreVM.exploreAudios.take(ContentLimits.exploreBrowseGridInitial).toList()
        : exploreVM.exploreAudios;
    final showBrowseGridSeeMore = browseMode &&
        !_browseGridExpanded &&
        exploreVM.exploreAudios.length > ContentLimits.exploreBrowseGridInitial;

    return Scaffold(
      backgroundColor: AppColors.background,
      body: SafeArea(
        child: RefreshIndicator(
          color: AppColors.primary,
          onRefresh: () async {
            await audioVM.fetchFilterOptions();
            exploreVM.applyExploreTopics(audioVM.exploreTopics);
            await Future.wait([
              exploreVM.fetchSystemPlaylists(),
              exploreVM.fetchExploreBanners(),
              exploreVM.fetchExploreAudios(),
            ]);
          },
          child: CustomScrollView(
            controller: _scrollController,
            physics: const AlwaysScrollableScrollPhysics(),
            slivers: [
              SliverPersistentHeader(
                pinned: true,
                delegate: _ExploreSearchHeaderDelegate(
                  title: widget.autoFocusSearch ? 'Tìm kiếm' : 'Khám phá',
                  searchController: _searchController,
                  searchFocusNode: _searchFocusNode,
                  filterCount: filterCount,
                  onSearchChanged: (v) => _onSearchChanged(v, exploreVM),
                  onSearchSubmitted: (_) => _applyFilters(exploreVM),
                  onClearSearch: () {
                    _searchController.clear();
                    _onSearchChanged('', exploreVM);
                  },
                  onOpenFilter: () => _openFilterSheet(audioVM, exploreVM),
                ),
              ),
              if (activeChips.isNotEmpty)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(24, 0, 24, 8),
                    child: SizedBox(
                      height: 36,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        itemCount: activeChips.length,
                        separatorBuilder: (_, __) => const SizedBox(width: 8),
                        itemBuilder: (context, index) {
                          final chip = activeChips[index];
                          return _ActiveFilterTag(
                            label: chip.label,
                            onRemove: chip.onRemove,
                          );
                        },
                      ),
                    ),
                  ),
                ),
              if (browseMode) ...[
                if (exploreVM.exploreBanners.isNotEmpty)
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(24, 16, 24, 0),
                      child: ExploreBannerCarousel(
                        banners: exploreVM.exploreBanners,
                        playbackVM: playbackVM,
                      ),
                    ),
                  ),
                if (exploreVM.exploreTopics.isNotEmpty)
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(24, 24, 24, 0),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Khám phá theo chủ đề',
                            style: GoogleFonts.inter(
                              fontSize: 18,
                              fontWeight: FontWeight.bold,
                              color: AppColors.textPrimary,
                            ),
                          ),
                          const SizedBox(height: 12),
                          GridView.builder(
                            shrinkWrap: true,
                            physics: const NeverScrollableScrollPhysics(),
                            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                              crossAxisCount: 2,
                              mainAxisSpacing: 10,
                              crossAxisSpacing: 10,
                              childAspectRatio: 1.35,
                            ),
                            itemCount: exploreVM.exploreTopics.length,
                            itemBuilder: (context, index) {
                              final topic = exploreVM.exploreTopics[index];
                              final id = topic['id'].toString();
                              final name = topic['name']?.toString() ?? 'Chủ đề';
                              final coverUrl = topic['cover_url']?.toString() ?? '';
                              final fallbackColor = _parseHexColor(topic['color_hex']?.toString()) ??
                                  _topicFallbackColor(index);
                              final selected = exploreVM.exploreTopicId == id;

                              return Material(
                                color: fallbackColor,
                                borderRadius: BorderRadius.circular(14),
                                clipBehavior: Clip.antiAlias,
                                child: InkWell(
                                  onTap: () => _selectExploreTopic(exploreVM, id),
                                  child: Stack(
                                    fit: StackFit.expand,
                                    children: [
                                      if (coverUrl.isNotEmpty)
                                        ThumbnailWidget(
                                          path: coverUrl,
                                          borderRadius: 0,
                                          placeholderIcon: Icons.image_outlined,
                                        )
                                      else
                                        Container(color: fallbackColor),
                                      DecoratedBox(
                                        decoration: BoxDecoration(
                                          gradient: LinearGradient(
                                            begin: Alignment.topCenter,
                                            end: Alignment.bottomCenter,
                                            colors: [
                                              Colors.black.withValues(alpha: 0.05),
                                              Colors.black.withValues(alpha: coverUrl.isNotEmpty ? 0.72 : 0.35),
                                            ],
                                          ),
                                        ),
                                      ),
                                      Padding(
                                        padding: const EdgeInsets.all(12),
                                        child: Align(
                                          alignment: Alignment.bottomLeft,
                                          child: Text(
                                            name,
                                            maxLines: 2,
                                            overflow: TextOverflow.ellipsis,
                                            style: GoogleFonts.inter(
                                              fontSize: 14,
                                              fontWeight: FontWeight.bold,
                                              color: Colors.white,
                                              height: 1.2,
                                            ),
                                          ),
                                        ),
                                      ),
                                      if (selected)
                                        Positioned(
                                          top: 8,
                                          right: 8,
                                          child: Container(
                                            padding: const EdgeInsets.all(4),
                                            decoration: BoxDecoration(
                                              color: AppColors.primary,
                                              shape: BoxShape.circle,
                                              border: Border.all(color: Colors.white, width: 1.5),
                                            ),
                                            child: const Icon(Icons.check, size: 14, color: Colors.white),
                                          ),
                                        ),
                                    ],
                                  ),
                                ),
                              );
                            },
                          ),
                        ],
                      ),
                    ),
                  ),
                if (newReleases.isNotEmpty)
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: const EdgeInsets.only(top: 24),
                      child: AudioHorizontalShelf(
                        title: 'Mới phát hành',
                        audios: newReleases,
                        onOpen: (audio) => AudioActions.openDetail(context, audio),
                        onPlay: (audio) => AudioActions.play(context, audio),
                      ),
                    ),
                  ),
                SliverToBoxAdapter(
                  child: _buildSystemPlaylistsSection(exploreVM),
                ),
              ],
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(24, 24, 24, 8),
                  child: Row(
                    children: [
                      Text(
                        browseMode ? 'Tất cả bài nghe' : 'Kết quả',
                        style: GoogleFonts.inter(
                          fontSize: 18,
                          fontWeight: FontWeight.bold,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Text(
                        '${exploreVM.exploreAudios.length} bài',
                        style: GoogleFonts.inter(
                          fontSize: 13,
                          fontWeight: FontWeight.w600,
                          color: AppColors.textSecondary,
                        ),
                      ),
                      const Spacer(),
                      if (showBrowseGridSeeMore)
                        SeeMoreButton(
                          onTap: () {
                            setState(() => _browseGridExpanded = true);
                            _scrollToResults();
                          },
                        ),
                      if (exploreVM.hasActiveExploreFilters || _searchController.text.isNotEmpty)
                        TextButton(
                          onPressed: () async {
                            _searchController.clear();
                            exploreVM.clearExploreFilters();
                            await _applyFilters(exploreVM);
                          },
                          child: Text(
                            'Xóa bộ lọc',
                            style: GoogleFonts.inter(
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                              color: AppColors.primary,
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
              if (exploreVM.isExploreLoading && exploreVM.exploreAudios.isEmpty)
                const SliverFillRemaining(
                  hasScrollBody: false,
                  child: Center(child: CircularProgressIndicator(color: AppColors.primary)),
                )
              else if (exploreVM.exploreError != null && exploreVM.exploreAudios.isEmpty)
                SliverFillRemaining(
                  hasScrollBody: false,
                  child: Center(
                    child: Padding(
                      padding: const EdgeInsets.all(32),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Text(
                            exploreVM.exploreError!,
                            textAlign: TextAlign.center,
                            style: GoogleFonts.inter(color: AppColors.error),
                          ),
                          const SizedBox(height: 16),
                          ElevatedButton(
                            onPressed: () => exploreVM.fetchExploreAudios(),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: AppColors.primary,
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                            ),
                            child: Text(
                              'Thử lại',
                              style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: Colors.white),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                )
              else if (exploreVM.exploreAudios.isEmpty)
                SliverFillRemaining(
                  hasScrollBody: false,
                  child: Center(
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(Icons.search_off_rounded, size: 64, color: Colors.grey[300]),
                        const SizedBox(height: 16),
                        Text(
                          'Không tìm thấy bài nghe phù hợp',
                          style: GoogleFonts.inter(
                            fontSize: 16,
                            fontWeight: FontWeight.bold,
                            color: AppColors.textPrimary,
                          ),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          'Thử đổi từ khóa hoặc bộ lọc khác nhé',
                          style: GoogleFonts.inter(color: AppColors.textSecondary),
                          textAlign: TextAlign.center,
                        ),
                      ],
                    ),
                  ),
                )
              else
                SliverPadding(
                  padding: const EdgeInsets.fromLTRB(24, 0, 24, 120),
                  sliver: SliverGrid(
                    gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                      crossAxisCount: 2,
                      mainAxisSpacing: 16,
                      crossAxisSpacing: 14,
                      childAspectRatio: 0.72,
                    ),
                    delegate: SliverChildBuilderDelegate(
                      (context, index) {
                        final audio = browseGridAudios[index];
                        return AudioGridTile(
                          audio: audio,
                          onTap: () => AudioActions.openDetail(context, audio),
                          onPlayTap: () => AudioActions.play(context, audio),
                        );
                      },
                      childCount: browseGridAudios.length,
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildSystemPlaylistsSection(ExploreViewModel exploreVM) {
    if (exploreVM.isLoadingSystemPlaylists && exploreVM.systemPlaylists.isEmpty) {
      return const Padding(
        padding: EdgeInsets.fromLTRB(24, 24, 24, 0),
        child: Center(child: CircularProgressIndicator(color: AppColors.primary)),
      );
    }

    if (exploreVM.systemPlaylists.isEmpty) {
      return const SizedBox.shrink();
    }

    return Padding(
      padding: const EdgeInsets.only(top: 24),
      child: SystemPlaylistCoverShelf(playlists: exploreVM.systemPlaylists),
    );
  }
}

class _ExploreSearchHeaderDelegate extends SliverPersistentHeaderDelegate {
  final String title;
  final TextEditingController searchController;
  final FocusNode searchFocusNode;
  final int filterCount;
  final ValueChanged<String> onSearchChanged;
  final ValueChanged<String> onSearchSubmitted;
  final VoidCallback onClearSearch;
  final VoidCallback onOpenFilter;

  _ExploreSearchHeaderDelegate({
    required this.title,
    required this.searchController,
    required this.searchFocusNode,
    required this.filterCount,
    required this.onSearchChanged,
    required this.onSearchSubmitted,
    required this.onClearSearch,
    required this.onOpenFilter,
  });

  @override
  double get minExtent => 118;

  @override
  double get maxExtent => 118;

  @override
  Widget build(BuildContext context, double shrinkOffset, bool overlapsContent) {
    return Container(
      color: AppColors.background,
      padding: const EdgeInsets.fromLTRB(24, 12, 24, 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: GoogleFonts.inter(
              fontSize: 24,
              fontWeight: FontWeight.bold,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 12),
          Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Expanded(
                child: TextField(
                  controller: searchController,
                  focusNode: searchFocusNode,
                  onChanged: onSearchChanged,
                  onSubmitted: onSearchSubmitted,
                  decoration: InputDecoration(
                    hintText: 'Tìm bài nghe, chủ đề...',
                    hintStyle: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 14),
                    prefixIcon: const Icon(Icons.search, color: AppColors.textSecondary),
                    suffixIcon: searchController.text.isNotEmpty
                        ? IconButton(
                            icon: const Icon(Icons.clear, size: 20),
                            onPressed: onClearSearch,
                          )
                        : null,
                    filled: true,
                    fillColor: AppColors.card,
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(16),
                      borderSide: BorderSide.none,
                    ),
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              _FilterButton(activeCount: filterCount, onTap: onOpenFilter),
            ],
          ),
        ],
      ),
    );
  }

  @override
  bool shouldRebuild(covariant _ExploreSearchHeaderDelegate oldDelegate) {
    return oldDelegate.filterCount != filterCount ||
        oldDelegate.title != title ||
        oldDelegate.searchController.text != searchController.text;
  }
}

class _ActiveFilterChip {
  final String label;
  final Future<void> Function() onRemove;

  const _ActiveFilterChip({required this.label, required this.onRemove});
}

class _FilterButton extends StatelessWidget {
  final int activeCount;
  final VoidCallback onTap;

  const _FilterButton({required this.activeCount, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.card,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Icon(Icons.tune_rounded, color: AppColors.textPrimary, size: 20),
                  const SizedBox(width: 4),
                  Text(
                    'Lọc',
                    style: GoogleFonts.inter(
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                      color: AppColors.textPrimary,
                    ),
                  ),
                ],
              ),
              if (activeCount > 0)
                Positioned(
                  top: -6,
                  right: -6,
                  child: Container(
                    padding: const EdgeInsets.all(4),
                    decoration: const BoxDecoration(
                      color: AppColors.primary,
                      shape: BoxShape.circle,
                    ),
                    constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
                    child: Text(
                      activeCount > 9 ? '9+' : '$activeCount',
                      textAlign: TextAlign.center,
                      style: GoogleFonts.inter(
                        fontSize: 9,
                        fontWeight: FontWeight.bold,
                        color: Colors.white,
                        height: 1,
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ActiveFilterTag extends StatelessWidget {
  final String label;
  final Future<void> Function() onRemove;

  const _ActiveFilterTag({required this.label, required this.onRemove});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.primary.withValues(alpha: 0.12),
      borderRadius: BorderRadius.circular(20),
      child: InkWell(
        onTap: onRemove,
        borderRadius: BorderRadius.circular(20),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                label,
                style: GoogleFonts.inter(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: AppColors.primary,
                ),
              ),
              const SizedBox(width: 4),
              const Icon(Icons.close, size: 14, color: AppColors.primary),
            ],
          ),
        ),
      ),
    );
  }
}

class _ExploreFilterSheet extends StatefulWidget {
  final AudioViewModel audioVM;
  final ExploreViewModel exploreVM;
  final VoidCallback onApply;

  const _ExploreFilterSheet({
    required this.audioVM,
    required this.exploreVM,
    required this.onApply,
  });

  @override
  State<_ExploreFilterSheet> createState() => _ExploreFilterSheetState();
}

class _ExploreFilterSheetState extends State<_ExploreFilterSheet> {
  static const _tagTypeOrder = ['accent', 'exam', 'speed', 'duration', 'grammar', 'mood', 'other'];

  late String? _draftDifficultyId;
  late String? _draftCategoryId;
  late Set<String> _draftTagIds;

  @override
  void initState() {
    super.initState();
    _draftDifficultyId = widget.exploreVM.exploreDifficultyId;
    _draftCategoryId = widget.exploreVM.exploreCategoryId;
    _draftTagIds = Set<String>.from(widget.exploreVM.exploreTagIds);
  }

  String _tagTypeLabel(String type) {
    switch (type) {
      case 'accent':
        return 'Giọng';
      case 'speed':
        return 'Tốc độ';
      case 'duration':
        return 'Thời lượng';
      case 'grammar':
        return 'Ngữ pháp';
      case 'exam':
        return 'Kỳ thi';
      case 'mood':
        return 'Tâm trạng';
      default:
        return 'Khác';
    }
  }

  void _syncTagsToViewModel() {
    final vm = widget.exploreVM;
    for (final id in vm.exploreTagIds.toList()) {
      if (!_draftTagIds.contains(id)) vm.toggleExploreTag(id);
    }
    for (final id in _draftTagIds) {
      if (!vm.exploreTagIds.contains(id)) vm.toggleExploreTag(id);
    }
  }

  Future<void> _applyAndClose() async {
    widget.exploreVM.setExploreDifficulty(_draftDifficultyId);
    widget.exploreVM.setExploreCategory(_draftCategoryId);
    _syncTagsToViewModel();
    widget.onApply();
    if (mounted) Navigator.pop(context);
  }

  void _clearDraft() {
    setState(() {
      _draftDifficultyId = null;
      _draftCategoryId = null;
      _draftTagIds.clear();
    });
  }

  @override
  Widget build(BuildContext context) {
    final bottomInset = MediaQuery.viewInsetsOf(context).bottom;
    final maxHeight = MediaQuery.sizeOf(context).height * 0.85;

    return Padding(
      padding: EdgeInsets.only(bottom: bottomInset),
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: maxHeight),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const SizedBox(height: 10),
            Container(
              width: 40,
              height: 4,
              decoration: BoxDecoration(
                color: AppColors.textSecondary.withValues(alpha: 0.3),
                borderRadius: BorderRadius.circular(2),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 12, 8),
              child: Row(
                children: [
                  Text(
                    'Bộ lọc',
                    style: GoogleFonts.inter(
                      fontSize: 18,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const Spacer(),
                  IconButton(
                    icon: const Icon(Icons.close),
                    onPressed: () => Navigator.pop(context),
                  ),
                ],
              ),
            ),
            Flexible(
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (widget.audioVM.difficulties.isNotEmpty) ...[
                      _sectionLabel('Độ khó'),
                      const SizedBox(height: 8),
                      _buildChipRow(
                        items: widget.audioVM.difficulties,
                        selectedId: _draftDifficultyId,
                        labelBuilder: (item) =>
                            _exploreDifficultyLabel(item['name']?.toString()),
                        onSelected: (id) {
                          setState(() {
                            _draftDifficultyId = _draftDifficultyId == id ? null : id;
                          });
                        },
                      ),
                      const SizedBox(height: 16),
                    ],
                    if (widget.audioVM.categories.isNotEmpty) ...[
                      _sectionLabel('Thể loại'),
                      const SizedBox(height: 8),
                      _buildChipRow(
                        items: widget.audioVM.categories,
                        selectedId: _draftCategoryId,
                        onSelected: (id) {
                          setState(() {
                            _draftCategoryId = _draftCategoryId == id ? null : id;
                          });
                        },
                      ),
                      const SizedBox(height: 16),
                    ],
                    if (widget.audioVM.tags.isNotEmpty) ...[
                      _sectionLabel('Thẻ lọc'),
                      const SizedBox(height: 8),
                      ..._buildTagGroups(),
                    ],
                  ],
                ),
              ),
            ),
            Container(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
              decoration: BoxDecoration(
                color: AppColors.background,
                border: Border(
                  top: BorderSide(color: AppColors.card.withValues(alpha: 0.8)),
                ),
              ),
              child: Row(
                children: [
                  TextButton(
                    onPressed: _clearDraft,
                    child: Text(
                      'Xóa',
                      style: GoogleFonts.inter(
                        fontWeight: FontWeight.w600,
                        color: AppColors.textSecondary,
                      ),
                    ),
                  ),
                  const Spacer(),
                  FilledButton(
                    onPressed: _applyAndClose,
                    style: FilledButton.styleFrom(
                      backgroundColor: AppColors.primary,
                      foregroundColor: Colors.white,
                      padding: const EdgeInsets.symmetric(horizontal: 28, vertical: 12),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    child: Text(
                      'Áp dụng',
                      style: GoogleFonts.inter(fontWeight: FontWeight.w600),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _sectionLabel(String text) {
    return Text(
      text,
      style: GoogleFonts.inter(
        fontSize: 13,
        fontWeight: FontWeight.bold,
        color: AppColors.textPrimary,
      ),
    );
  }

  List<Widget> _buildTagGroups() {
    final grouped = <String, List<Map<String, dynamic>>>{};
    for (final tag in widget.audioVM.tags) {
      final type = tag['type']?.toString() ?? 'other';
      grouped.putIfAbsent(type, () => []).add(tag);
    }

    final widgets = <Widget>[];
    for (final type in _tagTypeOrder) {
      final tags = grouped[type];
      if (tags == null || tags.isEmpty) continue;

      widgets.add(Padding(
        padding: const EdgeInsets.only(bottom: 6),
        child: Text(
          _tagTypeLabel(type),
          style: GoogleFonts.inter(fontSize: 11, color: AppColors.textSecondary),
        ),
      ));
      widgets.add(Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Wrap(
          spacing: 8,
          runSpacing: 8,
          children: tags.map((tag) {
            final id = tag['id'].toString();
            final selected = _draftTagIds.contains(id);
            return FilterChip(
              label: Text(tag['name']?.toString() ?? ''),
              selected: selected,
              onSelected: (_) {
                setState(() {
                  if (selected) {
                    _draftTagIds.remove(id);
                  } else {
                    _draftTagIds.add(id);
                  }
                });
              },
              selectedColor: AppColors.primary.withValues(alpha: 0.15),
              checkmarkColor: AppColors.primary,
              labelStyle: GoogleFonts.inter(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: selected ? AppColors.primary : AppColors.textPrimary,
              ),
              backgroundColor: AppColors.card,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
            );
          }).toList(),
        ),
      ));
    }
    return widgets;
  }

  Widget _buildChipRow({
    required List<Map<String, dynamic>> items,
    required String? selectedId,
    required void Function(String id) onSelected,
    String Function(Map<String, dynamic> item)? labelBuilder,
  }) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: items.map((item) {
          final id = item['id'].toString();
          final selected = selectedId == id;
          final label = labelBuilder != null
              ? labelBuilder(item)
              : (item['name']?.toString() ?? '');
          return Padding(
            padding: const EdgeInsets.only(right: 8),
            child: FilterChip(
              label: Text(label),
              selected: selected,
              onSelected: (_) => onSelected(id),
              selectedColor: AppColors.primary.withValues(alpha: 0.15),
              checkmarkColor: AppColors.primary,
              labelStyle: GoogleFonts.inter(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: selected ? AppColors.primary : AppColors.textPrimary,
              ),
              backgroundColor: AppColors.card,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
            ),
          );
        }).toList(),
      ),
    );
  }
}

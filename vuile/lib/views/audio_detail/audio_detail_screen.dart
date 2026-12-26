import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/cloze_level.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/library_viewmodel.dart';
import '../../viewmodels/dictation_viewmodel.dart';
import '../../utils/notification_helper.dart';
import '../../viewmodels/comment_viewmodel.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/comment_reply_thread.dart';
import '../../widgets/comment_input_with_mentions.dart';
import '../../widgets/thumbnail_widget.dart';
import '../../widgets/audio_list_tile.dart';
import '../dictation/dictation_screen.dart';
import '../player/player_screen.dart';
import '../result/result_screen.dart';
import '../../data/models/audio_model.dart';
import '../../data/models/comment_model.dart';
import '../settings/public_profile_screen.dart';

class AudioDetailScreen extends StatefulWidget {
  final AudioModel audio;
  final String? highlightCommentId;

  const AudioDetailScreen({
    super.key,
    required this.audio,
    this.highlightCommentId,
  });

  @override
  State<AudioDetailScreen> createState() => _AudioDetailScreenState();
}

class _AudioDetailScreenState extends State<AudioDetailScreen> {
  final TextEditingController _commentController = TextEditingController();
  final FocusNode _commentFocusNode = FocusNode();
  final ScrollController _scrollController = ScrollController();
  final GlobalKey _commentInputKey = GlobalKey();
  bool _isSubmittingComment = false;


  String? _replyingToId;
  String? _replyingToName;
  String? _editingCommentId;

  AudioModel? _detailedAudio;
  bool _isLoadingDetails = false;
  String? _highlightCommentId;

  AudioModel get _displayAudio => _detailedAudio ?? widget.audio;

  bool get _showDictationLocked {
    if (_isLoadingDetails) return false;
    final audio = _displayAudio;
    if (audio.isDictationLocked) return true;
    return !audio.isDictationReady;
  }

  bool get _canStartDictation {
    if (_isLoadingDetails) return false;
    return _displayAudio.isDictationReady;
  }

  @override
  void initState() {
    super.initState();
    _detailedAudio = widget.audio;
    _highlightCommentId = widget.highlightCommentId;
    _isLoadingDetails = widget.audio.tokens.isEmpty;

    WidgetsBinding.instance.addPostFrameCallback((_) => _loadScreenData());
  }

  Future<void> _loadScreenData() async {
    if (!mounted) return;

    final playbackVM = context.read<PlaybackViewModel>();
    final commentVM = context.read<CommentViewModel>();

    final tasks = <Future<void>>[
      commentVM.fetchComments(widget.audio.id),
    ];

    if (_isLoadingDetails) {
      tasks.add(_fetchAudioDetails(context));
    }

    await Future.wait(tasks);

    if (!mounted) return;

    if (_highlightCommentId != null) {
      NotificationHelper.showInfo(context, 'Cuộn xuống để xem bình luận được trả lời');
    }
  }

  Future<void> _fetchAudioDetails(BuildContext context) async {
    final libraryVM = context.read<LibraryViewModel>();
    final playbackVM = context.read<PlaybackViewModel>();
    final fresh = await libraryVM.fetchAudioDetails(widget.audio.id, trackView: true);
    if (!mounted) return;
    setState(() {
      if (fresh != null) {
        _detailedAudio = fresh;
        if (playbackVM.selectedAudio?.id == fresh.id) {
          playbackVM.refreshSelectedAudioFrom(fresh);
        }
      }
      _isLoadingDetails = false;
    });
  }

  @override
  void dispose() {
    _commentController.dispose();
    _commentFocusNode.dispose();
    _scrollController.dispose();
    super.dispose();
  }

  void _scrollToCommentInput() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final context = _commentInputKey.currentContext;
      if (context != null) {
        Scrollable.ensureVisible(
          context,
          duration: const Duration(milliseconds: 300),
          curve: Curves.easeInOut,
          alignment: 0.1,
        );
      }
    });
  }

  String _audioCountLabel(int count) => '$count audio';

  void _startEditingComment(CommentModel comment) {
    setState(() {
      _editingCommentId = comment.id;
      _replyingToId = null;
      _replyingToName = null;
      _commentController.text = comment.content;
    });
    _commentFocusNode.requestFocus();
  }

  void _confirmDeleteComment(BuildContext context, String commentId) {
    showDialog(
      context: context,
      builder: (dialogCtx) => AlertDialog(
        backgroundColor: AppColors.background,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
        title: Text("Xác nhận xóa", style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: AppColors.textPrimary)),
        content: Text("Bạn có chắc chắn muốn xóa bình luận này không?", style: GoogleFonts.inter(color: AppColors.textSecondary)),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogCtx),
            child: Text("Hủy", style: GoogleFonts.inter(color: AppColors.textSecondary, fontWeight: FontWeight.w600)),
          ),
          FilledButton(
            onPressed: () async {
              Navigator.pop(dialogCtx);
              final success = await context.read<CommentViewModel>().deleteComment(commentId, widget.audio.id);
              if (success && mounted) {
                NotificationHelper.showSuccess(context, "Đã xóa bình luận thành công");
              }
            },
            style: FilledButton.styleFrom(
              backgroundColor: Colors.red.shade600,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
            ),
            child: Text("Xóa", style: GoogleFonts.inter(color: Colors.white, fontWeight: FontWeight.bold)),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final audioVM = Provider.of<AudioViewModel>(context);
    final playbackVM = Provider.of<PlaybackViewModel>(context);
    final commentVM = Provider.of<CommentViewModel>(context);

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
          Consumer<LibraryViewModel>(
            builder: (context, libraryVM, _) {
              final isFavorite = libraryVM.isFavorite(widget.audio.id);
              return PopupMenuButton<String>(
                icon: const Icon(Icons.more_vert, color: AppColors.textPrimary, size: 26),
                tooltip: 'Tùy chọn',
                offset: const Offset(0, 48),
                color: AppColors.background,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                onSelected: (value) => _handleAudioMenuAction(context, value),
                itemBuilder: (context) => [
                  _buildMenuItem('history', Icons.history_rounded, 'Xem lịch sử làm'),
                  _buildMenuItem('playlist', Icons.playlist_add_rounded, 'Thêm vào playlist'),
                  _buildMenuItem(
                    'favorite',
                    isFavorite ? Icons.favorite_rounded : Icons.favorite_border_rounded,
                    isFavorite ? 'Bỏ yêu thích' : 'Thêm yêu thích',
                  ),
                  _buildMenuItem('report', Icons.flag_outlined, 'Báo cáo audio'),
                ],
              );
            },
          ),
          const SizedBox(width: 8),
        ],
      ),
      body: SingleChildScrollView(
        controller: _scrollController,
        padding: const EdgeInsets.symmetric(horizontal: 24.0),
        child: Column(
          children: [
            Container(
              width: double.infinity,
              height: 300,
              decoration: BoxDecoration(
                color: AppColors.card,
                borderRadius: BorderRadius.circular(32),
                boxShadow: [
                  BoxShadow(color: Colors.black.withOpacity(0.05), blurRadius: 15, offset: const Offset(0, 10))
                ],
              ),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(32),
                child: Hero(
                  tag: AudioListTile.heroTagFor(widget.audio.id),
                  child: Material(
                    color: Colors.transparent,
                    child: ThumbnailWidget(
                      path: widget.audio.thumbnail,
                      width: double.infinity,
                      height: 300,
                      borderRadius: 32,
                    ),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 32),
            Text(
              _displayAudio.title,
              textAlign: TextAlign.center,
              style: GoogleFonts.inter(fontSize: 26, fontWeight: FontWeight.bold, color: AppColors.textPrimary),
            ),
            const SizedBox(height: 16),
            _buildCompactMetaSection(playbackVM),
             const SizedBox(height: 30),
            if (_showDictationLocked) ...[
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                decoration: BoxDecoration(
                   color: Colors.amber.withOpacity(0.1),
                   borderRadius: BorderRadius.circular(16),
                   border: Border.all(color: Colors.amber.withOpacity(0.3)),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.lock_outline, color: Colors.amber),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        "Bài học chưa được phát hành",
                        style: GoogleFonts.inter(
                          fontSize: 14,
                          fontWeight: FontWeight.bold,
                          color: Colors.amber[800],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 15),
            ],
            Row(
              children: [
                Expanded(
                  child: CustomButton(
                    text: "Phát",
                    onPressed: () {
                      playbackVM.setFullPlayerActive(true);
                      playbackVM.selectAudio(_detailedAudio ?? widget.audio, autoPlay: true);
                      Navigator.push(
                        context,
                        MaterialPageRoute(builder: (context) => const PlayerScreen()),
                      );
                    },
                  ),
                ),
                const SizedBox(width: 16),
                Expanded(
                  child: CustomButton(
                    text: _isLoadingDetails
                        ? "Đang tải..."
                        : (_showDictationLocked ? "Đã khóa" : "Chép chính tả"),
                    color: _canStartDictation ? AppColors.accent : Colors.grey[400],
                    onPressed: _canStartDictation
                        ? () => _handleDictationClick(context, _detailedAudio!)
                        : () {
                            if (_isLoadingDetails) return;
                            NotificationHelper.showWarning(context, 'Bài học chưa được phát hành');
                          },
                  ),
                ),
              ],
            ),
            const SizedBox(height: 40),
            _buildSectionHeader("Mô tả"),
            const SizedBox(height: 8),
            Text(
              widget.audio.description,
              style: GoogleFonts.inter(fontSize: 15, color: AppColors.textSecondary, height: 1.6),
            ),
            const SizedBox(height: 32),
            _buildSectionHeader("Bình luận (${commentVM.totalComments > 0 ? commentVM.totalComments : commentVM.comments.length})"),
            const SizedBox(height: 16),
            _buildQuickFeedbackChips(),
            KeyedSubtree(
              key: _commentInputKey,
              child: _buildCommentInput(context, widget.audio.id),
            ),
            const SizedBox(height: 24),
            if (commentVM.isLoading)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 40),
                child: Center(child: CircularProgressIndicator(color: AppColors.primary)),
              )
            else if (commentVM.comments.isEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 40.0),
                child: Column(
                  children: [
                    Icon(Icons.chat_bubble_outline, size: 48, color: AppColors.textSecondary.withOpacity(0.4)),
                    const SizedBox(height: 12),
                    Text(
                      "Hãy là người đầu tiên gửi bình luận cho bài học này!",
                      textAlign: TextAlign.center,
                      style: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 14, fontStyle: FontStyle.italic),
                    ),
                  ],
                ),
              )
            else
              Column(
                children: [
                  ListView.builder(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    itemCount: commentVM.comments.length,
                    itemBuilder: (context, index) {
                      final comment = commentVM.comments[index];
                      return _buildCommentNode(comment);
                    },
                  ),
                  if (commentVM.hasMore)
                    Padding(
                      padding: const EdgeInsets.only(top: 16),
                      child: commentVM.isLoadingMore
                          ? const Center(
                              child: Padding(
                                padding: EdgeInsets.all(12),
                                child: CircularProgressIndicator(color: AppColors.primary, strokeWidth: 2),
                              ),
                            )
                          : TextButton.icon(
                              onPressed: () => commentVM.loadMoreComments(widget.audio.id),
                              icon: const Icon(Icons.expand_more_rounded),
                              label: Text(
                                'Xem thêm bình luận',
                                style: GoogleFonts.inter(fontWeight: FontWeight.w600),
                              ),
                            ),
                    ),
                ],
              ),
            const SizedBox(height: 120),
          ],
        ),
      ),
    );
  }

  Widget _buildSectionHeader(String title) {
    return Align(
      alignment: Alignment.centerLeft,
      child: Text(
        title,
        style: GoogleFonts.inter(fontSize: 18, fontWeight: FontWeight.bold, color: AppColors.textPrimary),
      ),
    );
  }

  Widget _buildQuickFeedbackChips() {
    final feedbacks = [
      "Bài nghe rất hay! 👍",
      "Phụ đề rất chuẩn xác! 🎯",
      "Giọng đọc dễ nghe! 🎧",
      "Bổ ích, nhiều từ vựng mới! 📚",
      "Khá thử thách đối với tôi! 💪",
      "Mong admin ra thêm bài như thế này! ❤️",
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          "Gợi ý bình luận nhanh:",
          style: GoogleFonts.inter(fontSize: 13, fontWeight: FontWeight.w600, color: AppColors.textSecondary),
        ),
        const SizedBox(height: 8),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          physics: const BouncingScrollPhysics(),
          child: Row(
            children: feedbacks.map((feedback) {
              return GestureDetector(
                onTap: () {
                  setState(() {
                    final currentText = _commentController.text.trim();
                    if (currentText.isEmpty) {
                      _commentController.text = feedback;
                    } else {
                      _commentController.text = "$currentText $feedback";
                    }
                    _commentController.selection = TextSelection.fromPosition(
                      TextPosition(offset: _commentController.text.length),
                    );
                  });
                  _commentFocusNode.requestFocus();
                },
                child: Container(
                  margin: const EdgeInsets.only(right: 10),
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  decoration: BoxDecoration(
                    color: AppColors.card,
                    borderRadius: BorderRadius.circular(20),
                    border: Border.all(color: AppColors.accent.withOpacity(0.2)),
                  ),
                  child: Text(
                    feedback,
                    style: GoogleFonts.inter(fontSize: 12, fontWeight: FontWeight.w500, color: AppColors.textPrimary),
                  ),
                ),
              );
            }).toList(),
          ),
        ),
        const SizedBox(height: 16),
      ],
    );
  }

  Widget _buildCommentInput(BuildContext context, String audioId) {
    final bool isEditing = _editingCommentId != null;
    final bool isReplying = _replyingToId != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (isEditing || isReplying)
          Padding(
            padding: const EdgeInsets.only(bottom: 8, left: 8),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
              decoration: BoxDecoration(
                color: (isEditing ? Colors.amber : AppColors.primary).withOpacity(0.1),
                borderRadius: BorderRadius.circular(16),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    isEditing ? Icons.edit : Icons.reply,
                    size: 14,
                    color: isEditing ? Colors.amber[800] : AppColors.primary
                  ),
                  const SizedBox(width: 6),
                  Text(
                    isEditing ? "Đang chỉnh sửa bình luận..." : "Đang trả lời @$_replyingToName",
                    style: GoogleFonts.inter(
                      fontSize: 12,
                      color: isEditing ? Colors.amber[800] : AppColors.primary,
                      fontWeight: FontWeight.w600
                    ),
                  ),
                  const SizedBox(width: 8),
                  GestureDetector(
                    onTap: () {
                      setState(() {
                        _replyingToId = null;
                        _replyingToName = null;
                        _editingCommentId = null;
                        _commentController.clear();
                      });
                    },
                    child: Icon(Icons.cancel, size: 16, color: (isEditing ? Colors.amber[800] : AppColors.primary)!.withOpacity(0.6)),
                  ),
                ],
              ),
            ),
          ),
        Row(
          children: [
            Expanded(
              child: CommentInputWithMentions(
                controller: _commentController,
                focusNode: _commentFocusNode,
                decoration: InputDecoration(
                  hintText: isEditing
                      ? "Chỉnh sửa bình luận..."
                      : (isReplying ? "Trả lời @$_replyingToName..." : "Nhập bình luận của bạn..."),
                  hintStyle: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 14),
                  fillColor: AppColors.card,
                  filled: true,
                  contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(30),
                    borderSide: BorderSide.none,
                  ),
                ),
              ),
            ),
            const SizedBox(width: 12),
            GestureDetector(
              onTap: _isSubmittingComment
                ? null
                : () async {
                    final content = _commentController.text.trim();
                    if (content.isEmpty) return;

                    setState(() => _isSubmittingComment = true);

                    bool success = false;
                    if (isEditing) {
                      success = await context.read<CommentViewModel>().updateComment(
                        _editingCommentId!,
                        content,
                        audioId,
                      );
                    } else {
                      success = await context.read<CommentViewModel>().addComment(
                        audioId,
                        content,
                        parentId: _replyingToId,
                      );
                    }

                    if (mounted) {
                      setState(() {
                        _isSubmittingComment = false;
                        if (success) {
                          _commentController.clear();
                          _replyingToId = null;
                          _replyingToName = null;
                          _editingCommentId = null;
                          FocusManager.instance.primaryFocus?.unfocus();
                        }
                      });
                      if (success) {
                        NotificationHelper.showSuccess(
                          context,
                          isEditing ? 'Đã lưu thay đổi thành công!' : 'Đã gửi bình luận thành công!',
                        );
                      }
                    }
                  },
              child: CircleAvatar(
                radius: 24,
                backgroundColor: AppColors.primary,
                child: _isSubmittingComment
                  ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                  : Icon(isEditing ? Icons.check : Icons.send, color: Colors.white, size: 18),
              ),
            ),
          ],
        ),
      ],
    );
  }

  Widget _buildCompactMetaSection(PlaybackViewModel playbackVM) {
    final duration = playbackVM.selectedAudio?.id == widget.audio.id &&
            playbackVM.durationFormatted != '00:00'
        ? playbackVM.durationFormatted
        : _displayAudio.duration;

    final publisher = _displayAudio.source.isNotEmpty &&
            _displayAudio.source != 'Unknown'
        ? _displayAudio.source
        : null;

    return Column(
      children: [
        Wrap(
          alignment: WrapAlignment.center,
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: 8,
          runSpacing: 6,
          children: [
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.timer_outlined, size: 16, color: AppColors.textSecondary),
                const SizedBox(width: 4),
                Text(
                  duration,
                  style: GoogleFonts.inter(
                    color: AppColors.textSecondary,
                    fontWeight: FontWeight.w600,
                    fontSize: 13,
                  ),
                ),
              ],
            ),
            if (publisher != null) ...[
              Text('·', style: GoogleFonts.inter(color: AppColors.textSecondary)),
              Text(
                publisher,
                style: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 13),
              ),
            ],
            Text('·', style: GoogleFonts.inter(color: AppColors.textSecondary)),
            if (_displayAudio.attribution.isCommunity)
              _buildAttributionChip(context)
            else
              Text(
                'được đăng bởi vuile',
                style: GoogleFonts.inter(
                  color: AppColors.textSecondary,
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                ),
              ),
          ],
        ),
        if (_displayAudio.tags.isNotEmpty) ...[
          const SizedBox(height: 12),
          _buildTagsSection(_displayAudio.tags),
        ],
      ],
    );
  }

  Widget _buildAttributionChip(BuildContext context) {
    final attribution = _displayAudio.attribution;
    final contributor = attribution.user;

    if (attribution.isCommunity && contributor != null && contributor.id.isNotEmpty) {
      return InkWell(
        onTap: () {
          Navigator.push(
            context,
            MaterialPageRoute(
              builder: (context) => PublicProfileScreen(userId: contributor.id),
            ),
          );
        },
        borderRadius: BorderRadius.circular(8),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (contributor.avatarUrl.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ThumbnailWidget(
                  path: contributor.avatarUrl,
                  width: 20,
                  height: 20,
                  borderRadius: 10,
                  placeholderIcon: Icons.person_outline,
                ),
              ),
            Flexible(
              child: Text(
                attribution.label,
                style: GoogleFonts.inter(
                  color: AppColors.primary,
                  fontWeight: FontWeight.w600,
                ),
                overflow: TextOverflow.ellipsis,
              ),
            ),
          ],
        ),
      );
    }

    return Text(
      attribution.label,
      style: GoogleFonts.inter(color: AppColors.textSecondary),
      overflow: TextOverflow.ellipsis,
    );
  }

  Widget _buildTagsSection(List<AudioTag> tags) {
    return SizedBox(
      height: 34,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        itemCount: tags.length,
        separatorBuilder: (_, __) => const SizedBox(width: 8),
        itemBuilder: (context, index) => _buildTagChip(tags[index]),
      ),
    );
  }

  Widget _buildTagChip(AudioTag tag) {
    Color chipColor;
    switch (tag.type) {
      case 'topic':
        chipColor = AppColors.primary;
        break;
      case 'accent':
        chipColor = Colors.teal;
        break;
      case 'speed':
        chipColor = Colors.orange;
        break;
      case 'duration':
        chipColor = Colors.blueGrey;
        break;
      case 'grammar':
        chipColor = Colors.indigo;
        break;
      case 'exam':
        chipColor = Colors.redAccent;
        break;
      case 'mood':
        chipColor = Colors.purple;
        break;
      default:
        chipColor = AppColors.accent;
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
      decoration: BoxDecoration(
        color: chipColor.withOpacity(0.1),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: chipColor.withOpacity(0.25)),
      ),
      child: Text(
        tag.name,
        style: GoogleFonts.inter(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: chipColor,
        ),
      ),
    );
  }

  bool _isCommentHighlighted(CommentModel comment) {
    if (_highlightCommentId == null) return false;
    if (comment.id == _highlightCommentId) return true;
    return comment.replies.any(_isCommentHighlighted);
  }

  Widget _buildCommentNode(CommentModel comment) {
    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    final bool isHighlighted = _isCommentHighlighted(comment);
    final replyItems = flattenCommentReplies(comment.replies, comment.mentionHandle);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _buildCommentBubble(
          comment,
          authVM: authVM,
          isRoot: true,
          isHighlighted: isHighlighted,
        ),
        CommentReplyThread(
          items: replyItems,
          itemBuilder: (reply, replyToName) => _buildCommentBubble(
            reply,
            authVM: authVM,
            isRoot: false,
            isHighlighted: _isCommentHighlighted(reply),
            replyToName: replyToName,
          ),
        ),
        const SizedBox(height: 8),
      ],
    );
  }

  Widget _buildCommentBubble(
    CommentModel comment, {
    required AuthViewModel authVM,
    required bool isRoot,
    required bool isHighlighted,
    String? replyToName,
  }) {
    final bool isOwner = comment.userId.isNotEmpty && comment.userId == authVM.userId;
    final bool isReply = !isRoot;
    final avatarSize = isReply ? 28.0 : 40.0;
    final contentIndent = avatarSize + 12;

    return Container(
      margin: EdgeInsets.only(bottom: isReply ? 0 : 8),
      padding: EdgeInsets.all(isReply ? 12 : 16),
      decoration: BoxDecoration(
        color: isHighlighted
            ? AppColors.primary.withOpacity(0.08)
            : (isReply ? AppColors.card.withOpacity(0.85) : AppColors.card),
        borderRadius: BorderRadius.circular(isReply ? 16 : 24),
        border: Border.all(
          color: isHighlighted
              ? AppColors.primary.withOpacity(0.4)
              : (isReply ? AppColors.accent.withOpacity(0.15) : Colors.transparent),
        ),
        boxShadow: isReply
            ? null
            : [BoxShadow(color: Colors.black.withOpacity(0.02), blurRadius: 10)],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          InkWell(
            onTap: () {
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (context) => PublicProfileScreen(userId: comment.userId),
                ),
              );
            },
            borderRadius: BorderRadius.circular(12),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                CircleAvatar(
                  backgroundImage: NetworkImage(comment.userAvatar),
                  radius: isReply ? 14 : 20,
                  backgroundColor: AppColors.accent.withOpacity(0.2),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '@${comment.mentionHandle}',
                        style: GoogleFonts.inter(
                          fontWeight: FontWeight.bold,
                          fontSize: isReply ? 13 : 14,
                          color: AppColors.primary,
                        ),
                      ),
                      if (comment.userUsername != null &&
                          comment.userUsername!.trim().isNotEmpty) ...[
                        const SizedBox(height: 1),
                        Text(
                          comment.userName,
                          style: GoogleFonts.inter(
                            fontSize: isReply ? 10 : 11,
                            color: AppColors.textSecondary,
                          ),
                        ),
                      ],
                      if (isReply && replyToName != null && replyToName.isNotEmpty) ...[
                        const SizedBox(height: 2),
                        RichText(
                          text: TextSpan(
                            style: GoogleFonts.inter(
                              fontSize: 11,
                              color: AppColors.textSecondary,
                            ),
                            children: [
                              const TextSpan(text: 'Trả lời '),
                              TextSpan(
                                text: '@$replyToName',
                                style: GoogleFonts.inter(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w700,
                                  color: AppColors.primary,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                      const SizedBox(height: 2),
                      Text(
                        comment.timeAgo,
                        style: GoogleFonts.inter(
                          fontSize: isReply ? 10 : 11,
                          color: AppColors.textSecondary,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 10),
          Padding(
            padding: EdgeInsets.only(left: contentIndent),
            child: Text(
              comment.content,
              style: GoogleFonts.inter(
                fontSize: isReply ? 13 : 14,
                color: AppColors.textPrimary,
                height: 1.5,
              ),
            ),
          ),
          const SizedBox(height: 8),
          Padding(
            padding: EdgeInsets.only(left: contentIndent),
            child: Wrap(
            alignment: WrapAlignment.start,
            spacing: 8,
            runSpacing: 4,
            children: [
              if (isOwner)
                TextButton.icon(
                  onPressed: () => _startEditingComment(comment),
                  style: TextButton.styleFrom(
                    minimumSize: Size.zero,
                    padding: EdgeInsets.symmetric(horizontal: isReply ? 6 : 8, vertical: isReply ? 4 : 8),
                    tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  ),
                  icon: Icon(Icons.edit, size: isReply ? 12 : 14, color: AppColors.textSecondary),
                  label: Text(
                    "Sửa",
                    style: GoogleFonts.inter(
                      fontSize: isReply ? 11 : 12,
                      color: AppColors.textSecondary,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                ),
              if (isOwner || authVM.isAdmin)
                TextButton.icon(
                  onPressed: () => _confirmDeleteComment(context, comment.id),
                  style: TextButton.styleFrom(
                    minimumSize: Size.zero,
                    padding: EdgeInsets.symmetric(horizontal: isReply ? 6 : 8, vertical: isReply ? 4 : 8),
                    tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  ),
                  icon: Icon(Icons.delete_outline, size: isReply ? 12 : 14, color: Colors.redAccent),
                  label: Text(
                    "Xóa",
                    style: GoogleFonts.inter(
                      fontSize: isReply ? 11 : 12,
                      color: Colors.redAccent,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                ),
              TextButton.icon(
                onPressed: () {
                  setState(() {
                    _replyingToId = comment.id;
                    _replyingToName = comment.mentionHandle;
                    _editingCommentId = null;
                    _commentController.clear();
                  });
                  _commentFocusNode.requestFocus();
                  _scrollToCommentInput();
                },
                style: TextButton.styleFrom(
                  minimumSize: Size.zero,
                  padding: EdgeInsets.symmetric(horizontal: isReply ? 8 : 12, vertical: isReply ? 4 : 8),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                icon: Icon(Icons.reply, size: isReply ? 12 : 14, color: AppColors.accent),
                label: Text(
                  "Trả lời",
                  style: GoogleFonts.inter(
                    fontSize: isReply ? 11 : 12,
                    color: AppColors.accent,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
              TextButton.icon(
                onPressed: () => _showReportCommentBottomSheet(context, comment),
                style: TextButton.styleFrom(
                  minimumSize: Size.zero,
                  padding: EdgeInsets.symmetric(horizontal: isReply ? 8 : 12, vertical: isReply ? 4 : 8),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                icon: Icon(Icons.outlined_flag_rounded, size: isReply ? 12 : 14, color: AppColors.textSecondary),
                label: Text(
                  "Báo cáo",
                  style: GoogleFonts.inter(
                    fontSize: isReply ? 11 : 12,
                    color: AppColors.textSecondary,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
            ],
            ),
          ),
        ],
      ),
    );
  }

  void _showReportCommentBottomSheet(BuildContext context, CommentModel comment) {
    String selectedReason = 'spam';
    final TextEditingController descController = TextEditingController();

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setModalState) {
            return Container(
              padding: EdgeInsets.only(
                left: 24,
                right: 24,
                top: 24,
                bottom: MediaQuery.of(context).viewInsets.bottom + 24,
              ),
              decoration: const BoxDecoration(
                color: AppColors.background,
                borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Center(
                    child: Container(
                      width: 40,
                      height: 4,
                      decoration: BoxDecoration(
                        color: AppColors.textSecondary.withOpacity(0.2),
                        borderRadius: BorderRadius.circular(2),
                      ),
                    ),
                  ),
                  const SizedBox(height: 24),
                  Text(
                    "Báo cáo bình luận",
                    style: GoogleFonts.inter(
                      fontSize: 20,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    "Hãy chọn lý do báo cáo bình luận này. Ý kiến của bạn giúp cộng đồng học tập lành mạnh hơn.",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      color: AppColors.textSecondary,
                    ),
                  ),
                  const SizedBox(height: 20),

                  _buildReasonRadioTile(
                    label: "Spam / Quảng cáo rác",
                    value: "spam",
                    selectedValue: selectedReason,
                    onChanged: (val) => setModalState(() => selectedReason = val!),
                  ),
                  _buildReasonRadioTile(
                    label: "Nội dung không phù hợp",
                    value: "inappropriate",
                    selectedValue: selectedReason,
                    onChanged: (val) => setModalState(() => selectedReason = val!),
                  ),
                  _buildReasonRadioTile(
                    label: "Lý do khác",
                    value: "other",
                    selectedValue: selectedReason,
                    onChanged: (val) => setModalState(() => selectedReason = val!),
                  ),

                   const SizedBox(height: 16),
                   TextField(
                     controller: descController,
                     maxLines: 3,
                     decoration: InputDecoration(
                       hintText: "Mô tả chi tiết vi phạm (không bắt buộc)...",
                       hintStyle: GoogleFonts.inter(color: AppColors.textSecondary.withOpacity(0.5)),
                       filled: true,
                       fillColor: Colors.white,
                       border: OutlineInputBorder(
                         borderRadius: BorderRadius.circular(16),
                         borderSide: BorderSide(color: AppColors.textSecondary.withOpacity(0.2)),
                       ),
                       focusedBorder: OutlineInputBorder(
                         borderRadius: BorderRadius.circular(16),
                         borderSide: const BorderSide(color: AppColors.primary),
                       ),
                     ),
                     style: GoogleFonts.inter(color: AppColors.textPrimary),
                   ),

                  const SizedBox(height: 24),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton(
                          onPressed: () => Navigator.pop(context),
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(vertical: 16),
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                            side: BorderSide(color: AppColors.textSecondary.withOpacity(0.3)),
                          ),
                          child: Text(
                            "Hủy",
                            style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: AppColors.textSecondary),
                          ),
                        ),
                      ),
                      const SizedBox(width: 16),
                      Expanded(
                        child: ElevatedButton(
                          onPressed: () async {
                            final navigator = Navigator.of(context);
                            final success = await context.read<CommentViewModel>().reportComment(
                              commentId: comment.id,
                              reason: selectedReason,
                              description: descController.text.trim().isNotEmpty ? descController.text.trim() : null,
                            );

                            if (mounted) {
                              navigator.pop();
                              if (success) {
                                NotificationHelper.showSuccess(context, 'Báo cáo thành công. Cảm ơn bạn!');
                              } else {
                                NotificationHelper.showError(context, 'Có lỗi xảy ra khi gửi báo cáo.');
                              }
                            }
                          },
                          style: ElevatedButton.styleFrom(
                            backgroundColor: AppColors.primary,
                            padding: const EdgeInsets.symmetric(vertical: 16),
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                          ),
                          child: Text(
                            "Gửi báo cáo",
                            style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: Colors.white),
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
      },
    );
  }

  Widget _buildReasonRadioTile({
    required String label,
    required String value,
    required String selectedValue,
    required ValueChanged<String?> onChanged,
  }) {
    final bool isSelected = value == selectedValue;
    return GestureDetector(
      onTap: () => onChanged(value),
      child: Container(
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        decoration: BoxDecoration(
          color: isSelected ? AppColors.primary.withOpacity(0.05) : Colors.white,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: isSelected ? AppColors.primary : AppColors.textSecondary.withOpacity(0.1),
          ),
        ),
        child: Row(
          children: [
            Expanded(
              child: Text(
                label,
                style: GoogleFonts.inter(
                  fontWeight: isSelected ? FontWeight.bold : FontWeight.normal,
                  color: AppColors.textPrimary,
                ),
              ),
            ),
            Radio<String>(
              value: value,
              groupValue: selectedValue,
              onChanged: onChanged,
              activeColor: AppColors.primary,
            ),
          ],
        ),
      ),
    );
  }

  void _handleDictationClick(BuildContext context, AudioModel audio) async {
    final dictationVM = Provider.of<DictationViewModel>(context, listen: false);
    final playbackVM = Provider.of<PlaybackViewModel>(context, listen: false);
    final libraryVM = Provider.of<LibraryViewModel>(context, listen: false);
    final authVM = Provider.of<AuthViewModel>(context, listen: false);

    var resolvedAudio = audio;
    if (!resolvedAudio.isDictationReady) {
      showDialog(
        context: context,
        barrierDismissible: false,
        builder: (context) => Center(
          child: Container(
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: AppColors.card,
              borderRadius: BorderRadius.circular(28),
            ),
            child: const CircularProgressIndicator(color: AppColors.primary),
          ),
        ),
      );

      final fresh = await libraryVM.fetchAudioDetails(resolvedAudio.id);
      if (context.mounted) {
        Navigator.pop(context);
      }
      if (fresh != null) {
        resolvedAudio = fresh;
        playbackVM.refreshSelectedAudioFrom(fresh);
        if (mounted) {
          setState(() => _detailedAudio = fresh);
        }
      }
    }

    if (authVM.isAuthenticated) {
      final pinned = await libraryVM.fetchAudioDetails(resolvedAudio.id);
      if (pinned != null) {
        resolvedAudio = pinned;
        playbackVM.refreshSelectedAudioFrom(pinned);
        if (mounted) {
          setState(() => _detailedAudio = pinned);
        }
      }
    }

    if (!resolvedAudio.isDictationReady) {
      if (context.mounted) {
        NotificationHelper.showWarning(context, 'Bài học chưa được phát hành');
      }
      return;
    }

    Map<String, dynamic>? draft;
    try {
      draft = await dictationVM
          .checkProgressFromServer(resolvedAudio.id)
          .timeout(const Duration(seconds: 5));
    } catch (_) {
      draft = null;
    }

    if (draft != null && context.mounted) {
      final draftAnswers = draft['draft_answers'];
      Map<String, dynamic> answersMap = {};
      if (draftAnswers is Map) {
        answersMap = Map<String, dynamic>.from(draftAnswers);
      } else if (draftAnswers is List) {
        for (int i = 0; i < draftAnswers.length; i++) {
          if (draftAnswers[i] != null) {
            answersMap[i.toString()] = draftAnswers[i];
          }
        }
      }

      String savedMode = "Khó";
      final savedLevel = draft['level'];

      if (ClozeLevel.isEasy(savedLevel?.toString())) {
        savedMode = "Dễ";
      } else if (savedLevel?.toString() == ClozeLevel.hard) {
        savedMode = "Khó";
      } else {
        final draftKeys = answersMap.keys.map((k) => int.tryParse(k)).whereType<int>().toSet();
        final easyIndexes = resolvedAudio.blankIndexesForLevel(ClozeLevel.easy).toSet();
        final hardIndexes = resolvedAudio.blankIndexesForLevel(ClozeLevel.hard).toSet();

        final easyOverlap = draftKeys.intersection(easyIndexes).length;
        final hardOverlap = draftKeys.intersection(hardIndexes).length;

        if (easyOverlap > hardOverlap) {
          savedMode = "Dễ";
        } else if (hardOverlap > easyOverlap) {
          savedMode = "Khó";
        } else {
          if (easyIndexes.isNotEmpty && draftKeys.every((k) => easyIndexes.contains(k))) {
            savedMode = "Dễ";
          } else {
            savedMode = "Không gợi ý";
          }
        }
      }

      final isHint = savedMode == "Có gợi ý";

      showDialog(
        context: context,
        barrierDismissible: true,
        builder: (dialogCtx) => Dialog(
          backgroundColor: Colors.transparent,
          elevation: 0,
          child: Container(
            margin: EdgeInsets.zero,
            decoration: BoxDecoration(
              color: AppColors.background,
              borderRadius: BorderRadius.circular(32),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(0.15),
                  blurRadius: 20,
                  offset: const Offset(0, 8),
                ),
              ],
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  padding: const EdgeInsets.fromLTRB(24, 20, 20, 8),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.end,
                    children: [
                      GestureDetector(
                        onTap: () => Navigator.pop(dialogCtx),
                        child: Container(
                          padding: const EdgeInsets.all(6),
                          decoration: const BoxDecoration(
                            color: AppColors.card,
                            shape: BoxShape.circle,
                          ),
                          child: const Icon(
                            Icons.close,
                            size: 20,
                            color: AppColors.textSecondary,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 24),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        "Tiếp tục học?",
                        textAlign: TextAlign.center,
                        style: GoogleFonts.inter(
                          fontWeight: FontWeight.bold,
                          color: AppColors.textPrimary,
                          fontSize: 22,
                        ),
                      ),
                      const SizedBox(height: 16),
                      Container(
                        padding: const EdgeInsets.all(16),
                        decoration: BoxDecoration(
                          color: (isHint ? AppColors.primary : AppColors.accent).withOpacity(0.05),
                          borderRadius: BorderRadius.circular(20),
                          border: Border.all(
                            color: (isHint ? AppColors.primary : AppColors.accent).withOpacity(0.15),
                          ),
                        ),
                        child: Column(
                          children: [
                            Text(
                              "Bạn đang làm dở bài tập này ở chế độ:",
                              textAlign: TextAlign.center,
                              style: GoogleFonts.inter(
                                color: AppColors.textSecondary,
                                fontSize: 14,
                              ),
                            ),
                            const SizedBox(height: 8),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                              decoration: BoxDecoration(
                                color: (isHint ? AppColors.primary : AppColors.accent).withOpacity(0.1),
                                borderRadius: BorderRadius.circular(30),
                              ),
                              child: Text(
                                savedMode.toUpperCase(),
                                style: GoogleFonts.inter(
                                  fontWeight: FontWeight.w800,
                                  color: isHint ? AppColors.primary : AppColors.accent,
                                  fontSize: 15,
                                  letterSpacing: 0.5,
                                ),
                              ),
                            ),
                            const SizedBox(height: 12),
                            Text(
                              "Bạn có muốn tiếp tục hoàn thành bài tập này không?",
                              textAlign: TextAlign.center,
                              style: GoogleFonts.inter(
                                color: AppColors.textSecondary,
                                fontSize: 14,
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 24),
                      ElevatedButton(
                        onPressed: () {
                          Navigator.pop(dialogCtx);
                          playbackVM.selectAudio(resolvedAudio, autoPlay: false);
                          dictationVM.initExercise(resolvedAudio, isHint);
                          Navigator.push(context, MaterialPageRoute(builder: (context) => const DictationScreen()));
                        },
                        style: ElevatedButton.styleFrom(
                          backgroundColor: isHint ? AppColors.primary : AppColors.accent,
                          foregroundColor: isHint ? Colors.white : AppColors.textPrimary,
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                          padding: const EdgeInsets.symmetric(vertical: 14),
                          elevation: 2,
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(isHint ? Icons.play_arrow : Icons.edit_note, size: 20),
                            const SizedBox(width: 8),
                            Flexible(
                              child: Text(
                                "Tiếp tục làm bài",
                                style: GoogleFonts.inter(fontWeight: FontWeight.bold, fontSize: 16),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 12),
                      TextButton(
                        onPressed: () async {
                          Navigator.pop(dialogCtx);

                          showDialog(
                            context: context,
                            barrierDismissible: false,
                            builder: (context) => Center(
                              child: Container(
                                padding: const EdgeInsets.all(24),
                                decoration: BoxDecoration(
                                  color: AppColors.card,
                                  borderRadius: BorderRadius.circular(28),
                                ),
                                child: const CircularProgressIndicator(color: AppColors.primary),
                              ),
                            ),
                          );

                          await dictationVM.retryExercise(resolvedAudio.id);

                          if (context.mounted) {
                            Navigator.pop(context);
                            _showDictationMode(context, resolvedAudio);
                          }
                        },
                        style: TextButton.styleFrom(
                          foregroundColor: AppColors.textSecondary,
                          padding: const EdgeInsets.symmetric(vertical: 12),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: const [
                            Icon(Icons.refresh, size: 18, color: AppColors.textSecondary),
                            SizedBox(width: 8),
                            Text(
                              "Làm mới tiến trình",
                              style: TextStyle(
                                fontWeight: FontWeight.w600,
                                fontSize: 14,
                                color: AppColors.textSecondary,
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 20),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      );
    } else if (context.mounted) {
      _showDictationMode(context, resolvedAudio);
    }
  }

  void _showDictationMode(BuildContext context, AudioModel audio) {
    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (context) => Container(
        padding: const EdgeInsets.all(32),
        decoration: const BoxDecoration(
          color: AppColors.background,
          borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
        ),
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 60,
                height: 4,
                decoration: BoxDecoration(
                  color: AppColors.card,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
              const SizedBox(height: 24),
              Text(
                "Chọn chế độ luyện tập",
                style: GoogleFonts.inter(
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                  color: AppColors.textPrimary,
                ),
              ),
              const SizedBox(height: 32),
              _buildModeOption(
                context,
                icon: Icons.lightbulb_outline,
                title: "Dễ",
                desc: "Điền vào các từ key quan trọng",
                isEasyMode: true,
                onTap: () {
                  context.read<PlaybackViewModel>().selectAudio(audio, autoPlay: false);
                  final dictationVM = context.read<DictationViewModel>();
                  dictationVM.initExercise(audio, true);
                  Navigator.pop(context);
                  Navigator.push(context, MaterialPageRoute(builder: (context) => const DictationScreen()));
                },
              ),
              const SizedBox(height: 16),
              _buildModeOption(
                context,
                icon: Icons.edit_note,
                title: "Khó",
                desc: "Chép nhiều ô trống hơn",
                isEasyMode: false,
                onTap: () {
                  context.read<PlaybackViewModel>().selectAudio(audio, autoPlay: false);
                  final dictationVM = context.read<DictationViewModel>();
                  dictationVM.initExercise(audio, false);
                  Navigator.pop(context);
                  Navigator.push(context, MaterialPageRoute(builder: (context) => const DictationScreen()));
                },
              ),
              const SizedBox(height: 32),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildModeOption(BuildContext context, {
    required IconData icon,
    required String title,
    required String desc,
    required bool isEasyMode,
    required VoidCallback onTap,
  }) {
    final color = isEasyMode ? AppColors.primary : AppColors.accent;

    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.all(20),
        decoration: BoxDecoration(
          color: AppColors.card,
          border: Border.all(color: color.withOpacity(0.3)),
          borderRadius: BorderRadius.circular(24),
        ),
        child: Row(
          children: [
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: color.withOpacity(0.1),
                shape: BoxShape.circle,
              ),
              child: Icon(icon, color: color),
            ),
            const SizedBox(width: 16),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: GoogleFonts.inter(
                      fontWeight: FontWeight.bold,
                      fontSize: 16,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  Text(
                    desc,
                    style: GoogleFonts.inter(
                      fontSize: 13,
                      color: AppColors.textSecondary,
                    ),
                  ),
                ],
              ),
            ),
            Icon(Icons.chevron_right, color: color),
          ],
        ),
      ),
    );
  }

  void _handleAudioMenuAction(BuildContext context, String action) {
    switch (action) {
      case 'history':
        _showAttemptHistoryBottomSheet(context);
        break;
      case 'playlist':
        _showAddToPlaylistBottomSheet(context);
        break;
      case 'favorite':
        _toggleFavorite(context);
        break;
      case 'report':
        _showReportAudioBottomSheet(context);
        break;
    }
  }

  PopupMenuItem<String> _buildMenuItem(String value, IconData icon, String label) {
    final isReport = value == 'report';
    return PopupMenuItem<String>(
      value: value,
      child: Row(
        children: [
          Icon(
            icon,
            size: 20,
            color: isReport ? Colors.red.shade600 : AppColors.textPrimary,
          ),
          const SizedBox(width: 12),
          Text(
            label,
            style: GoogleFonts.inter(
              fontSize: 14,
              fontWeight: FontWeight.w500,
              color: isReport ? Colors.red : AppColors.textPrimary,
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _toggleFavorite(BuildContext context) async {
    final libraryVM = context.read<LibraryViewModel>();
    final wasFavorite = libraryVM.isFavorite(widget.audio.id);
    await libraryVM.toggleFavorite(widget.audio.id, fallbackAudio: _displayAudio);
    if (!context.mounted) return;
    NotificationHelper.showInfo(
      context,
      wasFavorite ? 'Đã bỏ khỏi yêu thích' : 'Đã thêm vào yêu thích',
    );
  }

  Future<void> _openAttemptResult(BuildContext context, String attemptId) async {
    if (attemptId.isEmpty) return;

    var audio = _displayAudio;
    final playbackVM = context.read<PlaybackViewModel>();
    final libraryVM = context.read<LibraryViewModel>();
    final dictationVM = context.read<DictationViewModel>();

    if (audio.tokens.isEmpty) {
      final fresh = await libraryVM.fetchAudioDetails(audio.id);
      if (fresh != null) {
        audio = fresh;
        if (mounted) {
          setState(() => _detailedAudio = fresh);
        }
      }
    }

    if (audio.tokens.isEmpty) {
      if (context.mounted) {
        NotificationHelper.showError(context, 'Không thể tải nội dung bài học để xem kết quả.');
      }
      return;
    }

    if (!context.mounted) return;

    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (_) => const Center(
        child: CircularProgressIndicator(color: AppColors.primary),
      ),
    );

    playbackVM.selectAudio(audio);
    final success = await dictationVM.loadAttemptForReview(attemptId, audio);

    if (context.mounted) {
      Navigator.pop(context);
    }

    if (!success) {
      if (context.mounted) {
        NotificationHelper.showError(
          context,
          dictationVM.errorMessage ?? 'Không thể tải kết quả lượt làm bài.',
        );
      }
      return;
    }

    if (context.mounted) {
      Navigator.push(
        context,
        MaterialPageRoute(builder: (_) => const ResultScreen(isHistoryReview: true)),
      );
    }
  }

  void _showAttemptHistoryBottomSheet(BuildContext context) {
    final audioVM = context.read<AudioViewModel>();
    final pageContext = context;

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) {
        return Container(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.of(sheetContext).size.height * 0.7,
          ),
          padding: const EdgeInsets.fromLTRB(24, 24, 24, 32),
          decoration: const BoxDecoration(
            color: AppColors.background,
            borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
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
              const SizedBox(height: 20),
              Text(
                'Lịch sử làm bài',
                style: GoogleFonts.inter(
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                  color: AppColors.textPrimary,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                widget.audio.title,
                style: GoogleFonts.inter(
                  fontSize: 13,
                  color: AppColors.textSecondary,
                ),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
              const SizedBox(height: 20),
              Expanded(
                child: FutureBuilder<List<Map<String, dynamic>>>(
                  future: audioVM.fetchAudioAttempts(widget.audio.id),
                  builder: (context, snapshot) {
                    if (snapshot.connectionState == ConnectionState.waiting) {
                      return const Center(
                        child: CircularProgressIndicator(color: AppColors.primary),
                      );
                    }

                    final attempts = snapshot.data ?? [];
                    if (attempts.isEmpty) {
                      return Center(
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(Icons.history_rounded, size: 56, color: Colors.grey[300]),
                            const SizedBox(height: 16),
                            Text(
                              'Chưa có lượt làm bài nào',
                              style: GoogleFonts.inter(
                                fontSize: 16,
                                fontWeight: FontWeight.bold,
                                color: AppColors.textPrimary,
                              ),
                            ),
                            const SizedBox(height: 8),
                            Text(
                              'Hãy thử làm bài chép chính tả để lưu lịch sử nhé!',
                              textAlign: TextAlign.center,
                              style: GoogleFonts.inter(
                                fontSize: 13,
                                color: AppColors.textSecondary,
                              ),
                            ),
                          ],
                        ),
                      );
                    }

                    return ListView.separated(
                      itemCount: attempts.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 10),
                      itemBuilder: (context, index) {
                        final attempt = attempts[index];
                        final accuracy = (attempt['accuracy_score'] ?? 0).toDouble();
                        final completedAt = attempt['completed_at']?.toString() ?? '';
                        final correct = attempt['correct_words'] ?? 0;
                        final total = attempt['total_words'] ?? 0;

                        return InkWell(
                          onTap: () {
                            final attemptId = attempt['id']?.toString() ?? '';
                            Navigator.pop(sheetContext);
                            _openAttemptResult(pageContext, attemptId);
                          },
                          borderRadius: BorderRadius.circular(16),
                          child: Container(
                          padding: const EdgeInsets.all(16),
                          decoration: BoxDecoration(
                            color: AppColors.card,
                            borderRadius: BorderRadius.circular(16),
                          ),
                          child: Row(
                            children: [
                              Container(
                                width: 48,
                                height: 48,
                                decoration: BoxDecoration(
                                  color: AppColors.primary.withOpacity(0.1),
                                  borderRadius: BorderRadius.circular(12),
                                ),
                                child: Center(
                                  child: Text(
                                    '${accuracy.round()}%',
                                    style: GoogleFonts.inter(
                                      fontSize: 13,
                                      fontWeight: FontWeight.bold,
                                      color: AppColors.primary,
                                    ),
                                  ),
                                ),
                              ),
                              const SizedBox(width: 14),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      'Lượt ${attempts.length - index}',
                                      style: GoogleFonts.inter(
                                        fontSize: 14,
                                        fontWeight: FontWeight.bold,
                                        color: AppColors.textPrimary,
                                      ),
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      '$correct/$total từ đúng${completedAt.isNotEmpty ? ' · $completedAt' : ''}',
                                      style: GoogleFonts.inter(
                                        fontSize: 12,
                                        color: AppColors.textSecondary,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              const Icon(Icons.chevron_right_rounded, color: AppColors.textSecondary),
                            ],
                          ),
                        ),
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
    );
  }

  void _showReportAudioBottomSheet(BuildContext context) {
    String selectedReason = 'spam';
    final descriptionController = TextEditingController();

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setModalState) {
            return Container(
              padding: EdgeInsets.only(
                left: 24,
                right: 24,
                top: 24,
                bottom: MediaQuery.of(context).viewInsets.bottom + 24,
              ),
              decoration: const BoxDecoration(
                color: AppColors.background,
                borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Center(
                    child: Container(
                      width: 40,
                      height: 4,
                      decoration: BoxDecoration(
                        color: AppColors.card,
                        borderRadius: BorderRadius.circular(2),
                      ),
                    ),
                  ),
                  const SizedBox(height: 20),
                  Text(
                    'Báo cáo bài nghe',
                    style: GoogleFonts.inter(
                      fontSize: 20,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    'Hãy chọn lý do báo cáo bài nghe này. Ý kiến của bạn giúp cộng đồng học tập lành mạnh hơn.',
                    style: GoogleFonts.inter(
                      fontSize: 13,
                      color: AppColors.textSecondary,
                      height: 1.4,
                    ),
                  ),
                  const SizedBox(height: 24),
                  Text(
                    'Lý do báo cáo',
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      _buildReportReasonChip('spam', 'Spam', selectedReason, (val) => setModalState(() => selectedReason = val)),
                      _buildReportReasonChip('inappropriate', 'Không phù hợp', selectedReason, (val) => setModalState(() => selectedReason = val)),
                      _buildReportReasonChip('other', 'Khác', selectedReason, (val) => setModalState(() => selectedReason = val)),
                    ],
                  ),
                  const SizedBox(height: 20),
                  TextField(
                    controller: descriptionController,
                    maxLines: 3,
                    decoration: InputDecoration(
                      hintText: 'Mô tả chi tiết (tùy chọn)...',
                      hintStyle: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 14),
                      filled: true,
                      fillColor: AppColors.card,
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide.none,
                      ),
                    ),
                  ),
                  const SizedBox(height: 24),
                  SizedBox(
                    width: double.infinity,
                    height: 52,
                    child: ElevatedButton(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.primary,
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                        elevation: 0,
                      ),
                      onPressed: () async {
                        Navigator.pop(context);
                        final audioVM = context.read<AudioViewModel>();
                        final success = await audioVM.reportAudio(
                          audioId: widget.audio.id,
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
                        'Gửi báo cáo',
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
            );
          },
        );
      },
    );
  }

  Widget _buildReportReasonChip(String value, String label, String selected, ValueChanged<String> onTap) {
    final isSelected = selected == value;
    return GestureDetector(
      onTap: () => onTap(value),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
        decoration: BoxDecoration(
          color: isSelected ? AppColors.primary.withOpacity(0.12) : AppColors.card,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(
            color: isSelected ? AppColors.primary : Colors.transparent,
          ),
        ),
        child: Text(
          label,
          style: GoogleFonts.inter(
            fontSize: 13,
            fontWeight: FontWeight.w600,
            color: isSelected ? AppColors.primary : AppColors.textSecondary,
          ),
        ),
      ),
    );
  }

  void _showAddToPlaylistBottomSheet(BuildContext context) {
    final libraryVM = Provider.of<LibraryViewModel>(context, listen: false);

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
      ),
      builder: (context) {
        return StatefulBuilder(
          builder: (context, setModalState) {
            final playlists = libraryVM.userPlaylists;

            return Padding(
              padding: const EdgeInsets.all(24),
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
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        "Lưu vào playlist",
                        style: GoogleFonts.inter(
                          fontSize: 20,
                          fontWeight: FontWeight.bold,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      IconButton(
                        icon: const Icon(Icons.add_circle_outline_rounded, color: AppColors.primary),
                        onPressed: () {
                          Navigator.pop(context);
                          _showCreatePlaylistFromDetail(context);
                        },
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  playlists.isEmpty
                      ? Center(
                          child: Padding(
                            padding: const EdgeInsets.symmetric(vertical: 32),
                            child: Column(
                              children: [
                                Icon(Icons.playlist_add_rounded, size: 48, color: Colors.grey[300]),
                                const SizedBox(height: 12),
                                Text(
                                  "Bạn chưa có playlist cá nhân nào",
                                  style: GoogleFonts.inter(color: AppColors.textSecondary),
                                ),
                              ],
                            ),
                          ),
                        )
                      : Flexible(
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
                                  width: 48,
                                  height: 48,
                                  decoration: BoxDecoration(
                                    gradient: const LinearGradient(
                                      colors: [Color(0xFFC5B4E3), Color(0xFF7B52AB)],
                                    ),
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: const Icon(Icons.playlist_play_rounded, color: Colors.white),
                                ),
                                title: Text(
                                  name,
                                  style: GoogleFonts.inter(
                                    fontWeight: FontWeight.bold,
                                    color: AppColors.textPrimary,
                                  ),
                                ),
                                subtitle: Text(
                                  _audioCountLabel(count),
                                  style: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 12),
                                ),
                                trailing: const Icon(Icons.add_rounded, color: AppColors.primary),
                                onTap: () async {
                                  Navigator.pop(context);
                                  final success = await libraryVM.addAudioToPlaylist(playlist['id'], widget.audio.id);
                                  if (success && context.mounted) {
                                    NotificationHelper.showSuccess(
                                      context,
                                      "Đã lưu vào playlist '$name'",
                                    );
                                  } else if (context.mounted) {
                                    NotificationHelper.showError(
                                      context,
                                      "Không thể thêm vào playlist",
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

  void _showCreatePlaylistFromDetail(BuildContext context) {
    final nameController = TextEditingController();
    final descController = TextEditingController();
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
                child: Container(width: 48, height: 6, decoration: BoxDecoration(color: Colors.grey[300], borderRadius: BorderRadius.circular(3))),
              ),
              const SizedBox(height: 24),
              Text(
                "Tạo playlist mới",
                style: GoogleFonts.inter(fontSize: 22, fontWeight: FontWeight.bold, color: AppColors.textPrimary),
              ),
              const SizedBox(height: 20),
              TextField(
                controller: nameController,
                decoration: InputDecoration(
                  labelText: "Tên playlist *",
                  focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: const BorderSide(color: AppColors.primary, width: 2)),
                  enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: BorderSide(color: Colors.grey[300]!, width: 1.5)),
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
                      style: OutlinedButton.styleFrom(padding: const EdgeInsets.symmetric(vertical: 16), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16))),
                      child: Text("Hủy", style: GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.bold, color: AppColors.textSecondary)),
                    ),
                  ),
                  const SizedBox(width: 16),
                  Expanded(
                    child: ElevatedButton(
                      onPressed: () async {
                        final name = nameController.text.trim();
                        if (name.isEmpty) return;
                        Navigator.pop(context);
                        final success = await libraryVM.createUserPlaylist(name, descController.text.trim());
                        if (success && context.mounted) {
                          _showAddToPlaylistBottomSheet(context);
                        }
                      },
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.primary,
                        padding: const EdgeInsets.symmetric(vertical: 16),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                      ),
                      child: Text("Tạo", style: GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.bold, color: Colors.white)),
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
}
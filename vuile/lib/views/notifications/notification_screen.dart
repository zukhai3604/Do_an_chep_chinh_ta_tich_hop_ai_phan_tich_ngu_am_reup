import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/constants/app_colors.dart';
import '../../data/models/notification_model.dart';
import '../../viewmodels/notification_viewmodel.dart';
import '../audio_detail/audio_detail_screen.dart';
import '../../core/routes/app_router.dart';
import '../../utils/notification_helper.dart';
import '../settings/profile_detail_screen.dart';
import '../settings/public_profile_screen.dart';

class NotificationScreen extends StatefulWidget {
  const NotificationScreen({super.key});

  @override
  State<NotificationScreen> createState() => _NotificationScreenState();
}

class _NotificationScreenState extends State<NotificationScreen> {
  final ScrollController _scrollController = ScrollController();

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      final notiVM = context.read<NotificationViewModel>();
      await notiVM.loadPushSettings();
      await notiVM.fetchNotifications();
    });
  }

  void _onScroll() {
    if (!_scrollController.hasClients) return;
    final maxScroll = _scrollController.position.maxScrollExtent;
    final currentScroll = _scrollController.position.pixels;
    if (currentScroll >= maxScroll - 200) {
      context.read<NotificationViewModel>().loadMoreNotifications();
    }
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  Future<void> _handleNotificationTap(BuildContext context, NotificationModel notification) async {
    final notiVM = Provider.of<NotificationViewModel>(context, listen: false);
    

    if (!notification.isRead) {
      await notiVM.markAsRead(notification.id);
    }


    final targetUrl = notification.targetUrl;
    if (targetUrl == null || targetUrl.isEmpty) return;

    if (targetUrl.startsWith('audio://')) {
      final rawPath = targetUrl.replaceFirst('audio://', '').trim();
      final queryIndex = rawPath.indexOf('?');
      final audioId = queryIndex >= 0 ? rawPath.substring(0, queryIndex) : rawPath;
      String? commentId;
      if (queryIndex >= 0) {
        final query = Uri.splitQueryString(rawPath.substring(queryIndex + 1));
        commentId = query['comment'];
      }
      if (audioId.isEmpty) return;


      if (!context.mounted) return;
      showDialog(
        context: context,
        barrierDismissible: false,
        builder: (context) => Center(
          child: Container(
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(0.15),
                  blurRadius: 15,
                  spreadRadius: 2,
                )
              ]
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const CircularProgressIndicator(color: AppColors.primary),
                const SizedBox(height: 16),
                Text(
                  "Đang tải bài học...",
                  style: GoogleFonts.inter(
                    color: AppColors.textPrimary,
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                    decoration: TextDecoration.none,
                  ),
                ),
              ],
            ),
          ),
        ),
      );

      try {
        final notificationVM = context.read<NotificationViewModel>();
        final audio = await notificationVM.fetchAudioForDeepLink(audioId);
        

        if (context.mounted) {
          Navigator.pop(context);
        }

        if (audio != null) {
          if (context.mounted) {
            Navigator.push(
              context,
              MaterialPageRoute(
                builder: (context) => AudioDetailScreen(
                  audio: audio,
                  highlightCommentId: commentId,
                ),
              ),
            );
          }
        } else {
          throw Exception("Dữ liệu bài nghe không hợp lệ.");
        }
      } catch (e) {

        if (context.mounted) {
          Navigator.pop(context);
          NotificationHelper.showError(
            context,
            'Không thể tải bài học: ${e.toString().replaceAll('Exception: ', '')}',
          );
        }
      }
    } else if (targetUrl.startsWith('app://')) {
      final path = targetUrl.replaceFirst('app://', '').split('?').first.trim();
      if (!context.mounted) return;

      switch (path) {
        case 'home':
          AppRouter.resetToHome(context);
          break;
        case 'profile':
          Navigator.push(
            context,
            MaterialPageRoute(builder: (context) => const ProfileDetailScreen()),
          );
          break;
      }
    } else if (targetUrl.startsWith('http://') || targetUrl.startsWith('https://')) {
      try {
        final uri = Uri.parse(targetUrl);
        if (await canLaunchUrl(uri)) {
          await launchUrl(uri, mode: LaunchMode.externalApplication);
        } else {
          throw Exception("Không thể mở đường dẫn này.");
        }
      } catch (e) {
        if (context.mounted) {
          NotificationHelper.showError(
            context,
            'Lỗi mở liên kết: ${e.toString().replaceAll('Exception: ', '')}',
          );
        }
      }
    }
  }

  IconData _getIconForType(String type) {
    switch (type) {
      case 'comment_reply':
        return Icons.reply_rounded;
      case 'cloze_completed':
        return Icons.emoji_events_outlined;
      case 'report_submitted':
        return Icons.outgoing_mail;
      case 'report_resolved':
        return Icons.verified_outlined;
      case 'audio_approved':
      case 'audio_uploaded':
      case 'suggestion_submitted':
      case 'success':
        return Icons.check_circle_outline_rounded;
      case 'audio_rejected':
      case 'error':
      case 'danger':
        return Icons.error_outline_rounded;
      case 'warning':
        return Icons.warning_amber_rounded;
      case 'info':
      case 'system':
      default:
        return Icons.notifications_active_rounded;
    }
  }

  Color _getColorForType(String type) {
    switch (type) {
      case 'comment_reply':
      case 'cloze_completed':
        return AppColors.primary;
      case 'report_submitted':
      case 'report_resolved':
      case 'audio_approved':
      case 'audio_uploaded':
      case 'suggestion_submitted':
      case 'success':
        return const Color(0xFF2E7D32);
      case 'audio_rejected':
      case 'error':
      case 'danger':
        return const Color(0xFFC62828);
      case 'warning':
        return const Color(0xFFE65100);
      case 'info':
      case 'system':
      default:
        return AppColors.primary;
    }
  }

  void _openProfile(BuildContext context, String userId) {
    if (userId.isEmpty) return;
    Navigator.push(
      context,
      MaterialPageRoute(builder: (context) => PublicProfileScreen(userId: userId)),
    );
  }

  Widget _buildProfileAvatar(NotificationUserProfile profile, {double radius = 22}) {
    final imageUrl = profile.avatarUrl;
    return CircleAvatar(
      radius: radius,
      backgroundColor: AppColors.accent.withOpacity(0.2),
      backgroundImage: imageUrl != null && imageUrl.isNotEmpty ? NetworkImage(imageUrl) : null,
      child: imageUrl == null || imageUrl.isEmpty
          ? Icon(Icons.person, color: AppColors.primary, size: radius)
          : null,
    );
  }

  Widget _buildNameTag(
    BuildContext context,
    NotificationUserProfile profile, {
    bool highlight = false,
  }) {
    return GestureDetector(
      onTap: () => _openProfile(context, profile.id),
      child: Text(
        '@${profile.name}',
        style: GoogleFonts.inter(
          fontWeight: FontWeight.bold,
          fontSize: 13.5,
          color: highlight ? AppColors.primary : AppColors.textPrimary,
        ),
      ),
    );
  }

  Widget _buildCommentReplyCard(BuildContext context, NotificationModel item, Color typeColor, bool isUnread) {
    final actor = item.actor!;
    final recipient = item.recipient;

    return Card(
      margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      elevation: isUnread ? 2 : 0.5,
      color: Colors.white,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(
          color: isUnread ? AppColors.accent.withOpacity(0.3) : Colors.transparent,
          width: 1,
        ),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => _handleNotificationTap(context, item),
        child: Stack(
          children: [
            if (isUnread)
              Positioned(
                left: 0,
                top: 0,
                bottom: 0,
                child: Container(width: 4.5, color: AppColors.accent),
              ),
            Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  GestureDetector(
                    onTap: () => _openProfile(context, actor.id),
                    child: _buildProfileAvatar(actor),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Wrap(
                          crossAxisAlignment: WrapCrossAlignment.center,
                          spacing: 4,
                          runSpacing: 4,
                          children: [
                            _buildNameTag(context, actor, highlight: true),
                            Text(
                              'trả lời',
                              style: GoogleFonts.inter(
                                fontSize: 13.5,
                                color: AppColors.textSecondary,
                              ),
                            ),
                            if (recipient != null && recipient.isValid)
                              _buildNameTag(context, recipient)
                            else
                              Text(
                                'bạn',
                                style: GoogleFonts.inter(
                                  fontWeight: FontWeight.bold,
                                  fontSize: 13.5,
                                  color: AppColors.textPrimary,
                                ),
                              ),
                            if (actor.isStaff) ...[
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                decoration: BoxDecoration(
                                  color: AppColors.primary.withOpacity(0.1),
                                  borderRadius: BorderRadius.circular(999),
                                ),
                                child: Text(
                                  'VuiLe',
                                  style: GoogleFonts.inter(
                                    fontSize: 10,
                                    fontWeight: FontWeight.bold,
                                    color: AppColors.primary,
                                  ),
                                ),
                              ),
                            ],
                            if (isUnread)
                              Container(
                                width: 8,
                                height: 8,
                                decoration: const BoxDecoration(
                                  color: AppColors.accent,
                                  shape: BoxShape.circle,
                                ),
                              ),
                          ],
                        ),
                        if (item.replyPreview != null && item.replyPreview!.isNotEmpty) ...[
                          const SizedBox(height: 8),
                          Text(
                            '“${item.replyPreview}”',
                            style: GoogleFonts.inter(
                              color: isUnread ? AppColors.textPrimary : AppColors.textSecondary,
                              fontSize: 13.5,
                              height: 1.4,
                              fontStyle: FontStyle.italic,
                            ),
                          ),
                        ],
                        if (item.audioTitle != null && item.audioTitle!.isNotEmpty) ...[
                          const SizedBox(height: 6),
                          Text(
                            'Tại bài "${item.audioTitle}"',
                            style: GoogleFonts.inter(
                              color: AppColors.textSecondary,
                              fontSize: 12.5,
                            ),
                          ),
                        ] else if (item.content.isNotEmpty) ...[
                          const SizedBox(height: 6),
                          Text(
                            item.content,
                            style: GoogleFonts.inter(
                              color: AppColors.textSecondary,
                              fontSize: 12.5,
                              height: 1.4,
                            ),
                          ),
                        ],
                        const SizedBox(height: 8),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(
                              item.timeAgo,
                              style: GoogleFonts.inter(
                                color: AppColors.textSecondary.withOpacity(0.8),
                                fontSize: 11,
                                fontWeight: isUnread ? FontWeight.w500 : FontWeight.normal,
                              ),
                            ),
                            if (item.targetUrl != null && item.targetUrl!.isNotEmpty)
                              Row(
                                children: [
                                  Text(
                                    'Xem bài học',
                                    style: GoogleFonts.inter(
                                      color: typeColor,
                                      fontSize: 11,
                                      fontWeight: FontWeight.bold,
                                    ),
                                  ),
                                  const SizedBox(width: 2),
                                  Icon(Icons.arrow_forward_ios_rounded, size: 10, color: typeColor),
                                ],
                              ),
                          ],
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
    );
  }

  @override
  Widget build(BuildContext context) {
    final notiVM = Provider.of<NotificationViewModel>(context);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        centerTitle: true,
        iconTheme: const IconThemeData(color: AppColors.textPrimary),
        leading: IconButton(
          icon: const Icon(Icons.arrow_back_ios_new, color: AppColors.textPrimary, size: 20),
          onPressed: () => Navigator.pop(context),
        ),
        title: Text(
          'Thông báo',
          style: GoogleFonts.inter(
            fontWeight: FontWeight.bold,
            fontSize: 20,
            color: AppColors.textPrimary,
          ),
        ),
        actions: [
          if (notiVM.unreadCount > 0)
            TextButton(
              onPressed: () async {
                final success = await notiVM.markAllAsRead();
                if (success && context.mounted) {
                  NotificationHelper.showSuccess(
                    context,
                    'Đã đánh dấu tất cả là đã đọc.',
                    duration: const Duration(seconds: 2),
                  );
                }
              },
              child: Text(
                'Đọc tất cả',
                style: GoogleFonts.inter(
                  color: AppColors.primary,
                  fontWeight: FontWeight.bold,
                  fontSize: 14,
                ),
              ),
            ),
        ],
      ),
      body: RefreshIndicator(
        color: AppColors.primary,
        backgroundColor: Colors.white,
        onRefresh: () => notiVM.fetchNotifications(),
        child: _buildContent(notiVM),
      ),
    );
  }

  Widget _buildContent(NotificationViewModel notiVM) {
    return CustomScrollView(
      controller: _scrollController,
      physics: const AlwaysScrollableScrollPhysics(),
      slivers: [
        ..._buildNotificationSlivers(notiVM),
      ],
    );
  }

  List<Widget> _buildNotificationSlivers(NotificationViewModel notiVM) {
    if (notiVM.isLoading && notiVM.notifications.isEmpty) {
      return const [
        SliverFillRemaining(
          hasScrollBody: false,
          child: Center(
            child: CircularProgressIndicator(color: AppColors.primary),
          ),
        ),
      ];
    }

    if (notiVM.errorMessage != null && notiVM.notifications.isEmpty) {
      return [
        SliverFillRemaining(
          hasScrollBody: false,
          child: Center(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(Icons.error_outline_rounded, size: 64, color: AppColors.error),
                const SizedBox(height: 16),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 32),
                  child: Text(
                    "Đã xảy ra lỗi: ${notiVM.errorMessage}",
                    style: GoogleFonts.inter(color: Colors.red[800], fontSize: 14),
                    textAlign: TextAlign.center,
                  ),
                ),
                const SizedBox(height: 16),
                ElevatedButton(
                  onPressed: () => notiVM.fetchNotifications(),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.primary,
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                    padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
                  ),
                  child: Text(
                    "Thử lại",
                    style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: Colors.white),
                  ),
                ),
              ],
            ),
          ),
        ),
      ];
    }

    if (notiVM.notifications.isEmpty) {
      return [
        SliverFillRemaining(
          hasScrollBody: false,
          child: Center(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Container(
                  padding: const EdgeInsets.all(24),
                  decoration: BoxDecoration(
                    color: AppColors.card.withOpacity(0.4),
                    shape: BoxShape.circle,
                  ),
                  child: Icon(
                    Icons.notifications_off_rounded,
                    size: 72,
                    color: AppColors.textSecondary.withOpacity(0.5),
                  ),
                ),
                const SizedBox(height: 24),
                Text(
                  "Không có thông báo nào",
                  style: GoogleFonts.inter(
                    color: AppColors.textPrimary,
                    fontSize: 18,
                    fontWeight: FontWeight.bold,
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  "Chúng tôi sẽ cập nhật khi có tin tức mới nhất.",
                  style: GoogleFonts.inter(
                    color: AppColors.textSecondary,
                    fontSize: 14,
                  ),
                  textAlign: TextAlign.center,
                ),
              ],
            ),
          ),
        ),
      ];
    }

    return [
      SliverPadding(
        padding: const EdgeInsets.only(bottom: 12),
        sliver: SliverList(
          delegate: SliverChildBuilderDelegate(
            (context, index) {
              if (index >= notiVM.notifications.length) {
                return const Padding(
                  padding: EdgeInsets.symmetric(vertical: 16),
                  child: Center(child: CircularProgressIndicator(color: AppColors.primary)),
                );
              }

              final item = notiVM.notifications[index];
              final typeColor = _getColorForType(item.type);
              final isUnread = !item.isRead;

              if (item.isCommentReply) {
                return _buildCommentReplyCard(context, item, typeColor, isUnread);
              }

              return _buildDefaultNotificationCard(context, item, typeColor, isUnread);
            },
            childCount: notiVM.notifications.length + (notiVM.isLoadingMore ? 1 : 0),
          ),
        ),
      ),
    ];
  }

  Widget _buildDefaultNotificationCard(
    BuildContext context,
    NotificationModel item,
    Color typeColor,
    bool isUnread,
  ) {
    return Card(
          margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
          elevation: isUnread ? 2 : 0.5,
          color: Colors.white,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(16),
            side: BorderSide(
              color: isUnread ? AppColors.accent.withOpacity(0.3) : Colors.transparent,
              width: 1,
            ),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: () => _handleNotificationTap(context, item),
            child: Stack(
              children: [

                if (isUnread)
                  Positioned(
                    left: 0,
                    top: 0,
                    bottom: 0,
                    child: Container(
                      width: 4.5,
                      color: AppColors.accent,
                    ),
                  ),
                
                Padding(
                  padding: const EdgeInsets.all(16.0),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [

                      Container(
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: typeColor.withOpacity(0.08),
                          shape: BoxShape.circle,
                        ),
                        child: Icon(
                          _getIconForType(item.type),
                          color: typeColor,
                          size: 24,
                        ),
                      ),
                      const SizedBox(width: 14),
                      

                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Expanded(
                                  child: Text(
                                    item.title,
                                    style: GoogleFonts.inter(
                                      fontWeight: isUnread ? FontWeight.bold : FontWeight.w600,
                                      fontSize: 15,
                                      color: AppColors.textPrimary,
                                    ),
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ),

                                if (isUnread) ...[
                                  const SizedBox(width: 8),
                                  Container(
                                    width: 8,
                                    height: 8,
                                    decoration: const BoxDecoration(
                                      color: AppColors.accent,
                                      shape: BoxShape.circle,
                                    ),
                                  ),
                                ],
                              ],
                            ),
                            const SizedBox(height: 6),
                            Text(
                              item.content,
                              style: GoogleFonts.inter(
                                color: isUnread ? AppColors.textPrimary : AppColors.textSecondary,
                                fontSize: 13.5,
                                height: 1.4,
                              ),
                            ),
                            const SizedBox(height: 8),
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(
                                  item.timeAgo,
                                  style: GoogleFonts.inter(
                                    color: AppColors.textSecondary.withOpacity(0.8),
                                    fontSize: 11,
                                    fontWeight: isUnread ? FontWeight.w500 : FontWeight.normal,
                                  ),
                                ),
                                if (item.targetUrl != null && item.targetUrl!.isNotEmpty)
                                  Row(
                                    children: [
                                      Text(
                                        item.targetUrl!.startsWith('audio://') ? "Xem bài học" : "Xem chi tiết",
                                        style: GoogleFonts.inter(
                                          color: AppColors.primary,
                                          fontSize: 11,
                                          fontWeight: FontWeight.bold,
                                        ),
                                      ),
                                      const SizedBox(width: 2),
                                      const Icon(
                                        Icons.arrow_forward_ios_rounded,
                                        size: 10,
                                        color: AppColors.primary,
                                      ),
                                    ],
                                  ),
                              ],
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
        );
  }
}

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../core/constants/app_colors.dart';
import '../viewmodels/auth_viewmodel.dart';
import '../viewmodels/audio_viewmodel.dart';
import '../viewmodels/playback_viewmodel.dart';
import '../viewmodels/explore_viewmodel.dart';
import '../viewmodels/library_viewmodel.dart';
import '../viewmodels/notification_viewmodel.dart';
import '../views/settings/profile_detail_screen.dart';
import '../views/settings/settings_screen.dart';
import '../views/history/attempt_history_screen.dart';
import '../core/routes/app_router.dart';
import '../views/audio_upload/audio_upload_screen.dart';
import '../views/notifications/notification_screen.dart';
import '../views/settings/suggestion_screen.dart';

class AppDrawer extends StatelessWidget {
  const AppDrawer({super.key});

  static final TextStyle _itemTitleStyle = GoogleFonts.inter(
    color: AppColors.textPrimary,
    fontWeight: FontWeight.w500,
  );

  static final TextStyle _headerNameStyle = GoogleFonts.inter(
    color: AppColors.white,
    fontSize: 16,
    fontWeight: FontWeight.bold,
  );

  static final TextStyle _headerSubtitleStyle = GoogleFonts.inter(
    color: AppColors.accent,
    fontSize: 13,
  );

  void _closeAndPush(BuildContext context, Widget screen) {
    Navigator.pop(context);
    Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => screen),
    );
  }

  Future<void> _confirmLogout(BuildContext context) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        backgroundColor: AppColors.background,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
        title: Text(
          'Đăng xuất',
          style: GoogleFonts.inter(
            fontWeight: FontWeight.bold,
            color: AppColors.textPrimary,
          ),
        ),
        content: Text(
          'Bạn có chắc muốn đăng xuất khỏi tài khoản?',
          style: GoogleFonts.inter(color: AppColors.textSecondary),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text(
              'Hủy',
              style: GoogleFonts.inter(color: AppColors.textSecondary, fontWeight: FontWeight.w600),
            ),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            style: FilledButton.styleFrom(backgroundColor: AppColors.primary),
            child: const Text('Đăng xuất'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) return;

    Navigator.pop(context);

    final authVM = context.read<AuthViewModel>();
    final playbackVM = context.read<PlaybackViewModel>();
    playbackVM.stopAndClear();
    playbackVM.clearUserData();
    context.read<AudioViewModel>().clearUserData();
    context.read<ExploreViewModel>().clearUserData();
    context.read<LibraryViewModel>().clearUserData();
    context.read<NotificationViewModel>().clearOnLogout();
    await authVM.logout();
    if (context.mounted) {
      AppRouter.resetToLanding(context);
    }
  }

  @override
  Widget build(BuildContext context) {
    return RepaintBoundary(
      child: Drawer(
        backgroundColor: AppColors.background,
        child: Column(
          children: [
            const _DrawerHeader(),
            Expanded(
              child: ListView(
                padding: EdgeInsets.zero,
                children: [
                  _DrawerItem(
                    icon: Icons.history,
                    title: 'Lịch sử làm bài',
                    onTap: () => _closeAndPush(context, const AttemptHistoryScreen()),
                  ),
                  _NotificationDrawerItem(
                    onTap: () => _closeAndPush(context, const NotificationScreen()),
                  ),
                  _DrawerItem(
                    icon: Icons.settings,
                    title: 'Cài đặt',
                    onTap: () => _closeAndPush(context, const SettingsScreen()),
                  ),
                  const Divider(color: AppColors.card, thickness: 1, indent: 20, endIndent: 20),
                  _DrawerItem(
                    icon: Icons.feedback_outlined,
                    title: 'Đóng góp ý kiến',
                    onTap: () => _closeAndPush(context, const SuggestionScreen()),
                  ),
                  const Divider(color: AppColors.card, thickness: 1, indent: 20, endIndent: 20),
                  _DrawerItem(
                    icon: Icons.cloud_upload_rounded,
                    title: 'Đóng góp bài nghe',
                    onTap: () => _closeAndPush(context, const AudioUploadScreen()),
                  ),
                  const Divider(color: AppColors.card, thickness: 1, indent: 20, endIndent: 20),
                  _DrawerItem(
                    icon: Icons.logout,
                    title: 'Đăng xuất',
                    onTap: () => _confirmLogout(context),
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

class _DrawerHeader extends StatelessWidget {
  const _DrawerHeader();

  @override
  Widget build(BuildContext context) {
    return Selector<AuthViewModel, ({String name, String? avatarUrl})>(
      selector: (_, vm) => (name: vm.userName, avatarUrl: vm.avatarUrl),
      builder: (context, profile, _) {
        return Container(
          padding: const EdgeInsets.only(top: 60, left: 16, right: 16, bottom: 24),
          color: AppColors.primary,
          child: InkWell(
            onTap: () {
              Navigator.pop(context);
              Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => const ProfileDetailScreen()),
              );
            },
            child: Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(2),
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    border: Border.all(color: AppColors.accent, width: 2),
                  ),
                  child: CircleAvatar(
                    radius: 30,
                    backgroundColor: AppColors.accent,
                    backgroundImage: profile.avatarUrl != null
                        ? (profile.avatarUrl!.startsWith('assets/')
                            ? AssetImage(profile.avatarUrl!)
                            : NetworkImage(profile.avatarUrl!)) as ImageProvider
                        : null,
                    child: profile.avatarUrl == null
                        ? const Icon(Icons.person, color: AppColors.white, size: 30)
                        : null,
                  ),
                ),
                const SizedBox(width: 16),
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        profile.name,
                        style: AppDrawer._headerNameStyle,
                        overflow: TextOverflow.ellipsis,
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Xem hồ sơ cá nhân',
                        style: AppDrawer._headerSubtitleStyle,
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

class _NotificationDrawerItem extends StatelessWidget {
  const _NotificationDrawerItem({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Selector<NotificationViewModel, int>(
      selector: (_, vm) => vm.unreadCount,
      builder: (context, unreadCount, _) {
        return _DrawerItem(
          icon: Icons.notifications,
          title: 'Thông báo',
          trailing: unreadCount > 0
              ? Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  decoration: BoxDecoration(
                    color: AppColors.accent,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(
                    '$unreadCount',
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 11,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                )
              : null,
          onTap: onTap,
        );
      },
    );
  }
}

class _DrawerItem extends StatelessWidget {
  const _DrawerItem({
    required this.icon,
    required this.title,
    required this.onTap,
    this.trailing,
  });

  final IconData icon;
  final String title;
  final VoidCallback onTap;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      leading: Icon(icon, color: AppColors.primary),
      title: Text(title, style: AppDrawer._itemTitleStyle),
      trailing: trailing,
      onTap: onTap,
      hoverColor: AppColors.accent.withValues(alpha: 0.1),
    );
  }
}

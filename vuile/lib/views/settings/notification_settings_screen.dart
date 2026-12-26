import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../viewmodels/notification_viewmodel.dart';
import '../../utils/notification_helper.dart';
import '../../widgets/app_subpage_scaffold.dart';

class NotificationSettingsScreen extends StatefulWidget {
  const NotificationSettingsScreen({super.key});

  @override
  State<NotificationSettingsScreen> createState() => _NotificationSettingsScreenState();
}

class _NotificationSettingsScreenState extends State<NotificationSettingsScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<NotificationViewModel>().loadPushSettings();
    });
  }

  @override
  Widget build(BuildContext context) {
    final notiVM = context.watch<NotificationViewModel>();
    final enabled = notiVM.pushNotificationsEnabled;

    return AppSubpageScaffold(
      title: 'Cài đặt thông báo',
      body: ListView(
        children: [
          Container(
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(0.04),
                  blurRadius: 8,
                  offset: const Offset(0, 2),
                ),
              ],
            ),
            child: SwitchListTile(
              secondary: Icon(
                enabled ? Icons.notifications_active_outlined : Icons.notifications_off_outlined,
                color: AppColors.primary,
              ),
              title: Text(
                'Thông báo đẩy',
                style: GoogleFonts.inter(
                  fontWeight: FontWeight.w600,
                  color: AppColors.textPrimary,
                ),
              ),
              subtitle: Text(
                enabled
                    ? 'Đang bật — nhận thông báo trên điện thoại bình thường.'
                    : 'Đang tắt — không làm phiền bạn bằng thông báo đẩy.',
                style: GoogleFonts.inter(
                  fontSize: 13,
                  color: AppColors.textSecondary,
                  height: 1.35,
                ),
              ),
              value: enabled,
              activeThumbColor: AppColors.primary,
              onChanged: notiVM.isUpdatingPushSetting
                  ? null
                  : (value) async {
                      final success = await notiVM.setPushNotificationsEnabled(value);
                      if (!context.mounted) return;
                      if (!success) {
                        NotificationHelper.showError(
                          context,
                          'Không thể cập nhật cài đặt. Vui lòng thử lại.',
                        );
                      }
                    },
            ),
          ),
        ],
      ),
    );
  }
}

import 'package:flutter/material.dart';
import '../../widgets/app_subpage_scaffold.dart';
import 'account_settings_screen.dart';
import 'notification_settings_screen.dart';

class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return AppSubpageScaffold(
      title: 'Cài đặt',
      body: ListView(
        children: [
          const AppSectionHeader(title: 'Tài khoản'),
          AppSettingsTile(
            icon: Icons.manage_accounts_outlined,
            title: 'Cài đặt tài khoản',
            subtitle: 'Đổi mật khẩu, xóa tài khoản',
            onTap: () {
              Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => const AccountSettingsScreen()),
              );
            },
          ),
          const SizedBox(height: 20),
          const AppSectionHeader(title: 'Khác'),
          AppSettingsTile(
            icon: Icons.notifications_none,
            title: 'Cài đặt thông báo',
            subtitle: 'Bật/tắt nhận thông báo trên điện thoại',
            onTap: () {
              Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => const NotificationSettingsScreen()),
              );
            },
          ),
        ],
      ),
    );
  }
}

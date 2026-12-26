import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../utils/notification_helper.dart';
import '../../utils/form_validators.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/explore_viewmodel.dart';
import '../../viewmodels/library_viewmodel.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../widgets/app_subpage_scaffold.dart';
import '../../core/routes/app_router.dart';

class AccountSettingsScreen extends StatelessWidget {
  const AccountSettingsScreen({super.key});

  Future<void> _showChangePasswordDialog(BuildContext context) async {
    final authVM = context.read<AuthViewModel>();

    await showDialog<void>(
      context: context,
      builder: (dialogContext) => _ChangePasswordDialog(
        authVM: authVM,
        parentContext: context,
      ),
    );
  }

  Future<void> _confirmDeleteAccount(BuildContext context) async {
    final authVM = context.read<AuthViewModel>();

    if (authVM.usesGoogleAuth) {
      await _confirmDeleteGoogleAccount(context, authVM);
      return;
    }

    await _confirmDeletePasswordAccount(context, authVM);
  }

  Future<void> _confirmDeleteGoogleAccount(
    BuildContext context,
    AuthViewModel authVM,
  ) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        backgroundColor: AppColors.background,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
        actionsPadding: const EdgeInsets.only(left: 24, right: 24, bottom: 24, top: 8),
        contentPadding: const EdgeInsets.symmetric(horizontal: 24, vertical: 8),
        titlePadding: const EdgeInsets.only(left: 24, right: 24, top: 28, bottom: 12),
        title: Text(
          'Xóa tài khoản?',
          textAlign: TextAlign.center,
          style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: AppColors.error, fontSize: 20),
        ),
        content: Text(
          'Hành động này không thể hoàn tác. Bạn sẽ xác nhận bằng tài khoản Google.',
          textAlign: TextAlign.center,
          style: GoogleFonts.inter(color: AppColors.textSecondary, height: 1.4),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text('Hủy', style: GoogleFonts.inter(color: AppColors.textSecondary, fontWeight: FontWeight.w600)),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            style: FilledButton.styleFrom(
              backgroundColor: AppColors.error,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
            ),
            child: const Text('Xác nhận bằng Google'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) return;

    try {
      final idToken = await authVM.obtainGoogleIdTokenForReauth();
      if (idToken == null) return;

      await _performDeleteAccount(context, authVM, googleIdToken: idToken);
    } catch (e) {
      if (context.mounted) {
        NotificationHelper.showError(context, e.toString().replaceAll('Exception: ', ''));
      }
    }
  }

  Future<void> _confirmDeletePasswordAccount(
    BuildContext context,
    AuthViewModel authVM,
  ) async {
    final password = await showDialog<String>(
      context: context,
      builder: (dialogContext) => _DeleteAccountDialog(parentContext: context),
    );

    if (password == null || !context.mounted) return;

    await _performDeleteAccount(
      context,
      authVM,
      currentPassword: password,
    );
  }

  Future<void> _performDeleteAccount(
    BuildContext context,
    AuthViewModel authVM, {
    String? currentPassword,
    String? googleIdToken,
  }) async {
    final audioVM = context.read<AudioViewModel>();

    try {
      await authVM.deleteAccount(
        currentPassword: currentPassword,
        googleIdToken: googleIdToken,
      );
      final playbackVM = context.read<PlaybackViewModel>();
      playbackVM.stopAndClear();
      playbackVM.clearUserData();
      audioVM.clearUserData();
      context.read<ExploreViewModel>().clearUserData();
      context.read<LibraryViewModel>().clearUserData();
      if (!context.mounted) return;
      AppRouter.resetToLanding(context);
    } catch (e) {
      if (context.mounted) {
        NotificationHelper.showError(context, e.toString().replaceAll('Exception: ', ''));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final authVM = context.watch<AuthViewModel>();

    return AppSubpageScaffold(
      title: 'Cài đặt tài khoản',
      body: ListView(
        children: [
          if (authVM.email != null)
            AppSettingsTile(
              icon: Icons.mail_outline,
              title: 'Email',
              subtitle: authVM.email,
            ),
          if (!authVM.usesGoogleAuth)
            AppSettingsTile(
              icon: Icons.lock_outline,
              title: 'Đổi mật khẩu',
              onTap: () => _showChangePasswordDialog(context),
            ),
          AppSettingsTile(
            icon: Icons.delete_outline,
            title: 'Xóa tài khoản',
            titleColor: AppColors.error,
            iconColor: AppColors.error,
            onTap: () => _confirmDeleteAccount(context),
          ),
        ],
      ),
    );
  }
}

class _ChangePasswordDialog extends StatefulWidget {
  final AuthViewModel authVM;
  final BuildContext parentContext;

  const _ChangePasswordDialog({
    required this.authVM,
    required this.parentContext,
  });

  @override
  State<_ChangePasswordDialog> createState() => _ChangePasswordDialogState();
}

class _ChangePasswordDialogState extends State<_ChangePasswordDialog> {
  late final TextEditingController _currentController;
  late final TextEditingController _newController;
  late final TextEditingController _confirmController;

  @override
  void initState() {
    super.initState();
    _currentController = TextEditingController();
    _newController = TextEditingController();
    _confirmController = TextEditingController();
  }

  @override
  void dispose() {
    _currentController.dispose();
    _newController.dispose();
    _confirmController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      backgroundColor: AppColors.background,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
      actionsPadding: const EdgeInsets.only(left: 24, right: 24, bottom: 24, top: 8),
      contentPadding: const EdgeInsets.symmetric(horizontal: 24, vertical: 8),
      titlePadding: const EdgeInsets.only(left: 24, right: 24, top: 28, bottom: 12),
      title: Text(
        'Đổi mật khẩu',
        textAlign: TextAlign.center,
        style: GoogleFonts.inter(
          fontWeight: FontWeight.bold,
          color: AppColors.textPrimary,
          fontSize: 20,
        ),
      ),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            _passwordField(_currentController, 'Mật khẩu hiện tại'),
            const SizedBox(height: 16),
            _passwordField(_newController, 'Mật khẩu mới'),
            const SizedBox(height: 16),
            _passwordField(_confirmController, 'Xác nhận mật khẩu mới'),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: Text('Hủy', style: GoogleFonts.inter(color: AppColors.textSecondary, fontWeight: FontWeight.w600)),
        ),
        FilledButton(
          onPressed: () async {
            if (_currentController.text.isEmpty) {
              NotificationHelper.showWarning(context, 'Vui lòng nhập mật khẩu hiện tại.');
              return;
            }

            final passwordError = FormValidators.validatePassword(_newController.text);
            if (passwordError != null) {
              NotificationHelper.showWarning(context, passwordError);
              return;
            }

            final confirmError = FormValidators.validatePasswordConfirmation(
              _newController.text,
              _confirmController.text,
            );
            if (confirmError != null) {
              NotificationHelper.showWarning(context, confirmError);
              return;
            }

            try {
              await widget.authVM.changePassword(
                currentPassword: _currentController.text,
                newPassword: _newController.text,
                newPasswordConfirmation: _confirmController.text,
              );
              if (mounted) Navigator.pop(context);
              if (widget.parentContext.mounted) {
                NotificationHelper.showSuccess(widget.parentContext, 'Đổi mật khẩu thành công.');
              }
            } catch (e) {
              if (mounted) {
                NotificationHelper.showError(context, e.toString().replaceAll('Exception: ', ''));
              }
            }
          },
          style: FilledButton.styleFrom(
            backgroundColor: AppColors.primary,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
          ),
          child: const Text('Lưu'),
        ),
      ],
    );
  }

  Widget _passwordField(TextEditingController controller, String label) {
    return TextField(
      controller: controller,
      obscureText: true,
      style: GoogleFonts.inter(color: AppColors.textPrimary),
      decoration: InputDecoration(
        labelText: label,
        labelStyle: GoogleFonts.inter(color: AppColors.textSecondary.withOpacity(0.8), fontSize: 14),
        filled: true,
        fillColor: Colors.white,
        contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: BorderSide.none,
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: BorderSide.none,
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: const BorderSide(color: AppColors.accent, width: 1.5),
        ),
      ),
    );
  }
}

class _DeleteAccountDialog extends StatefulWidget {
  final BuildContext parentContext;

  const _DeleteAccountDialog({required this.parentContext});

  @override
  State<_DeleteAccountDialog> createState() => _DeleteAccountDialogState();
}

class _DeleteAccountDialogState extends State<_DeleteAccountDialog> {
  late final TextEditingController _passwordController;

  @override
  void initState() {
    super.initState();
    _passwordController = TextEditingController();
  }

  @override
  void dispose() {
    _passwordController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      backgroundColor: AppColors.background,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
      actionsPadding: const EdgeInsets.only(left: 24, right: 24, bottom: 24, top: 8),
      contentPadding: const EdgeInsets.symmetric(horizontal: 24, vertical: 8),
      titlePadding: const EdgeInsets.only(left: 24, right: 24, top: 28, bottom: 12),
      title: Text(
        'Xóa tài khoản?',
        textAlign: TextAlign.center,
        style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: AppColors.error, fontSize: 20),
      ),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            'Hành động này không thể hoàn tác. Nhập mật khẩu hiện tại để xác nhận.',
            textAlign: TextAlign.center,
            style: GoogleFonts.inter(color: AppColors.textSecondary, height: 1.4),
          ),
          const SizedBox(height: 20),
          _passwordField(_passwordController, 'Mật khẩu hiện tại'),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context, null),
          child: Text('Hủy', style: GoogleFonts.inter(color: AppColors.textSecondary, fontWeight: FontWeight.w600)),
        ),
        FilledButton(
          onPressed: () {
            if (_passwordController.text.trim().isEmpty) {
              NotificationHelper.showWarning(context, 'Vui lòng nhập mật khẩu.');
              return;
            }
            Navigator.pop(context, _passwordController.text);
          },
          style: FilledButton.styleFrom(
            backgroundColor: AppColors.error,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
          ),
          child: const Text('Xóa tài khoản'),
        ),
      ],
    );
  }

  Widget _passwordField(TextEditingController controller, String label) {
    return TextField(
      controller: controller,
      obscureText: true,
      style: GoogleFonts.inter(color: AppColors.textPrimary),
      decoration: InputDecoration(
        labelText: label,
        labelStyle: GoogleFonts.inter(color: AppColors.textSecondary.withOpacity(0.8), fontSize: 14),
        filled: true,
        fillColor: Colors.white,
        contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: BorderSide.none,
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: BorderSide.none,
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: const BorderSide(color: AppColors.accent, width: 1.5),
        ),
      ),
    );
  }
}

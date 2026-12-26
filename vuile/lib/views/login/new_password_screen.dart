import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_images.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/input_field.dart';
import '../../utils/notification_helper.dart';
import '../../utils/form_validators.dart';

class NewPasswordScreen extends StatefulWidget {
  final String email;
  final String resetToken;
  const NewPasswordScreen({super.key, required this.email, required this.resetToken});

  @override
  State<NewPasswordScreen> createState() => _NewPasswordScreenState();
}

class _NewPasswordScreenState extends State<NewPasswordScreen> {
  final TextEditingController _passwordController = TextEditingController();
  final TextEditingController _confirmPasswordController = TextEditingController();

  @override
  void dispose() {
    _passwordController.dispose();
    _confirmPasswordController.dispose();
    super.dispose();
  }

  void _showError(String message) {
    if (!mounted) return;
    NotificationHelper.showError(context, message);
  }

  void _showSuccess(String message) {
    if (!mounted) return;
    NotificationHelper.showSuccess(context, message);
  }

  void _handleResetPassword() async {
    final password = _passwordController.text;
    final confirmPassword = _confirmPasswordController.text;

    if (password.isEmpty || confirmPassword.isEmpty) {
      _showError('Vui lòng nhập mật khẩu mới');
      return;
    }

    final passwordError = FormValidators.validatePassword(password);
    if (passwordError != null) {
      _showError(passwordError);
      return;
    }

    final confirmError = FormValidators.validatePasswordConfirmation(password, confirmPassword);
    if (confirmError != null) {
      _showError(confirmError);
      return;
    }

    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    try {
      await authVM.resetPassword(widget.email, widget.resetToken, password, confirmPassword);
      if (mounted) {
        _showSuccess('Mật khẩu đã được đặt lại thành công!');

        Navigator.popUntil(context, (route) => route.isFirst);
      }
    } catch (e) {
      _showError(e.toString().replaceAll('Exception: ', ''));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back, color: AppColors.textPrimary),
          onPressed: () => Navigator.pop(context),
        ),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.symmetric(horizontal: 24.0, vertical: 16.0),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Center(
              child: Container(
                width: 80,
                height: 80,
                decoration: BoxDecoration(
                  color: AppColors.card,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(20),
                  child: Image.asset(
                    AppImages.logo,
                    fit: BoxFit.contain,
                    errorBuilder: (context, error, stackTrace) => const Icon(Icons.auto_awesome, color: AppColors.primary, size: 30),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 32),
            Text(
              "Mật khẩu mới",
              style: GoogleFonts.inter(
                fontSize: 32,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              "Vui lòng nhập mật khẩu mới cho tài khoản của bạn",
              style: GoogleFonts.inter(fontSize: 16, color: AppColors.textSecondary),
            ),
            const SizedBox(height: 32),
            InputField(
              label: "Mật khẩu mới",
              hint: "••••••••",
              isPassword: true,
              controller: _passwordController,
            ),
            const SizedBox(height: 16),
            InputField(
              label: "Xác nhận mật khẩu mới",
              hint: "••••••••",
              isPassword: true,
              controller: _confirmPasswordController,
            ),
            const SizedBox(height: 32),
            Consumer<AuthViewModel>(
              builder: (context, authVM, child) {
                return CustomButton(
                  text: authVM.isLoading ? "Đang xử lý..." : "Cập nhật mật khẩu",
                  onPressed: authVM.isLoading ? () {} : _handleResetPassword,
                );
              },
            ),
          ],
        ),
      ),
    );
  }
}

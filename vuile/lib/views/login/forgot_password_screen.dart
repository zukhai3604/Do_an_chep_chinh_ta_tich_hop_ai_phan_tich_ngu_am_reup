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
import '../../core/routes/app_router.dart';

class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key});

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final TextEditingController _emailController = TextEditingController();

  @override
  void dispose() {
    _emailController.dispose();
    super.dispose();
  }

  void _showError(String message) {
    if (!mounted) return;
    NotificationHelper.showError(context, message);
  }

  void _handleSendOtp() async {
    final email = _emailController.text.trim();

    if (email.isEmpty) {
      _showError('Vui lòng nhập email');
      return;
    }

    final emailError = FormValidators.validateEmail(email);
    if (emailError != null) {
      _showError(emailError);
      return;
    }

    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    try {
      await authVM.sendOtpForgot(email);
      if (mounted) {
        AppRouter.toOtpVerification(context, email: email);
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
              "Quên mật khẩu",
              style: GoogleFonts.inter(
                fontSize: 32,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              "Nhập email để nhận mã xác thực",
              style: GoogleFonts.inter(fontSize: 16, color: AppColors.textSecondary),
            ),
            const SizedBox(height: 32),
            InputField(
              label: "Email",
              hint: "example@gmail.com",
              controller: _emailController,
            ),
            const SizedBox(height: 32),
            Consumer<AuthViewModel>(
              builder: (context, authVM, child) {
                return CustomButton(
                  text: authVM.isLoading ? "Đang xử lý..." : "Gửi mã OTP",
                  onPressed: authVM.isLoading ? () {} : _handleSendOtp,
                );
              },
            ),
          ],
        ),
      ),
    );
  }
}

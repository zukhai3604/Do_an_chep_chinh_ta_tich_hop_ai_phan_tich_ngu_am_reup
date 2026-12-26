import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_images.dart';
import '../../services/api_service.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/input_field.dart';
import '../../utils/notification_helper.dart';
import '../../utils/form_validators.dart';
import '../../core/routes/app_router.dart';

void _navigateAfterAuth(BuildContext context) {
  final authVM = context.read<AuthViewModel>();
  if (!authVM.isAuthenticated) {
    AppRouter.resetToLanding(context);
    return;
  }
  if (authVM.needsUsernameSetup) {
    AppRouter.resetToSetUsername(context);
  } else {
    AppRouter.resetToHome(context);
  }
}

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final TextEditingController _emailController = TextEditingController();
  final TextEditingController _passwordController = TextEditingController();

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  void _showError(String message) {
    if (!mounted) return;
    NotificationHelper.showError(context, message);
  }

  void _handleLogin() async {
    final email = _emailController.text.trim();
    final password = _passwordController.text;

    if (email.isEmpty || password.isEmpty) {
      _showError('Vui lòng nhập đầy đủ email và mật khẩu');
      return;
    }

    final emailError = FormValidators.validateEmail(email);
    if (emailError != null) {
      _showError(emailError);
      return;
    }

    final passwordError = FormValidators.validatePassword(password);
    if (passwordError != null) {
      _showError(passwordError);
      return;
    }

    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    if (authVM.isLoading) return;

    try {
      await authVM.login(email, password);
      if (!mounted) return;
      _navigateAfterAuth(context);
      unawaited(context.read<AudioViewModel>().loadSessionData(force: true));
    } catch (e) {
      _showError(e.toString().replaceAll('Exception: ', ''));
    }
  }

  void _handleGoogleLogin() async {
    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    if (authVM.isLoading) return;

    try {
      await authVM.googleLogin();
      if (!mounted) return;
      _navigateAfterAuth(context);
      unawaited(context.read<AudioViewModel>().loadSessionData(force: true));
    } catch (e) {
      _showError(e.toString().replaceAll('Exception: ', ''));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(24.0),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SizedBox(height: 60),
            Center(
              child: Container(
                width: 100,
                height: 100,
                decoration: BoxDecoration(
                  color: AppColors.card,
                  borderRadius: BorderRadius.circular(24),
                ),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(24),
                  child: Image.asset(
                    AppImages.logo,
                    fit: BoxFit.contain,
                    errorBuilder: (context, error, stackTrace) => const Icon(Icons.auto_awesome, color: AppColors.primary, size: 40),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 40),
            Text(
              "Chào mừng!",
              style: GoogleFonts.inter(
                fontSize: 32,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              "Đăng nhập để bắt đầu luyện tập",
              style: GoogleFonts.inter(fontSize: 16, color: AppColors.textSecondary),
            ),
            const SizedBox(height: 40),
            InputField(
              label: "Email", 
              hint: "example@gmail.com",
              controller: _emailController,
            ),
            const SizedBox(height: 20),
            InputField(
              label: "Mật khẩu", 
              hint: "••••••••", 
              isPassword: true,
              controller: _passwordController,
            ),
            Align(
              alignment: Alignment.centerRight,
              child: TextButton(
                onPressed: () => AppRouter.toForgotPassword(context),
                child: Text(
                  "Quên mật khẩu?",
                  style: GoogleFonts.inter(
                    color: AppColors.primary,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            ),
            const SizedBox(height: 16),
            Consumer<AuthViewModel>(
              builder: (context, authVM, child) {
                return CustomButton(
                  text: authVM.isLoading ? "Đang xử lý..." : "Đăng nhập",
                  onPressed: authVM.isLoading
                      ? () {}
                      : _handleLogin,
                );
              },
            ),
            const SizedBox(height: 16),
            Consumer<AuthViewModel>(
              builder: (context, authVM, child) {
                return SizedBox(
                  width: double.infinity,
                  height: 56,
                  child: OutlinedButton(
                    onPressed: authVM.isLoading ? null : _handleGoogleLogin,
                    style: OutlinedButton.styleFrom(
                      backgroundColor: Colors.white,
                      side: const BorderSide(color: AppColors.card, width: 1),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Image.network(
                          "https://www.gstatic.com/images/branding/product/2x/googleg_48dp.png",
                          height: 24,
                          width: 24,
                          errorBuilder: (context, error, stackTrace) => const Icon(Icons.account_circle, color: Colors.blue, size: 24),
                        ),
                        const SizedBox(width: 12),
                        Flexible(
                          child: Text(
                            "Đăng nhập bằng Google",
                            style: GoogleFonts.inter(
                              color: AppColors.textPrimary,
                              fontSize: 16,
                              fontWeight: FontWeight.w600,
                            ),
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
            const SizedBox(height: 24),
            Center(
              child: TextButton(
                onPressed: () => AppRouter.toRegister(context),
                child: RichText(
                  text: TextSpan(
                    text: "Chưa có tài khoản? ",
                    style: GoogleFonts.inter(color: AppColors.textSecondary),
                    children: const [
                      TextSpan(
                        text: "Đăng ký",
                        style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold),
                      ),
                    ],
                  ),
                ),
              ),
            ),
            const SizedBox(height: 16),
            Center(
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    ApiService.isHealthy ? Icons.cloud_done_outlined : Icons.cloud_off_outlined,
                    size: 14,
                    color: ApiService.isHealthy ? Colors.green : AppColors.textSecondary,
                  ),
                  const SizedBox(width: 6),
                  Text(
                    'Máy chủ: ${ApiService.apiHostLabel}',
                    style: GoogleFonts.inter(
                      fontSize: 12,
                      color: AppColors.textSecondary,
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

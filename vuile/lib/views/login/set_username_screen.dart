import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_images.dart';
import '../../core/routes/app_router.dart';
import '../../utils/notification_helper.dart';
import '../../utils/username_availability_checker.dart';
import '../../utils/username_validator.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/input_field.dart';
import '../../widgets/username_availability_indicator.dart';

class SetUsernameScreen extends StatefulWidget {
  const SetUsernameScreen({super.key});

  @override
  State<SetUsernameScreen> createState() => _SetUsernameScreenState();
}

class _SetUsernameScreenState extends State<SetUsernameScreen> {
  final TextEditingController _usernameController = TextEditingController();
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();
  final UsernameAvailabilityChecker _availabilityChecker = UsernameAvailabilityChecker();
  UsernameAvailabilityStatus _availabilityStatus = UsernameAvailabilityStatus.idle;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _guardAccess());
  }

  void _guardAccess() {
    if (!mounted) return;
    final authVM = context.read<AuthViewModel>();
    if (!authVM.isAuthenticated) {
      AppRouter.resetToLanding(context);
      return;
    }
    if (!authVM.needsUsernameSetup) {
      AppRouter.resetToHome(context);
    }
  }

  @override
  void dispose() {
    _availabilityChecker.dispose();
    _usernameController.dispose();
    super.dispose();
  }

  void _showError(String message) {
    if (!mounted) return;
    NotificationHelper.showError(context, message);
  }

  void _onUsernameChanged(String value) {
    final authVM = context.read<AuthViewModel>();
    _availabilityChecker.scheduleCheck(
      value: value,
      getCurrentValue: () => _usernameController.text,
      checkAvailable: authVM.checkUsernameAvailable,
      onUpdate: (status, _) {
        if (!mounted) return;
        setState(() => _availabilityStatus = status);
      },
    );
  }

  Future<void> _handleLogout() async {
    final authVM = context.read<AuthViewModel>();
    await authVM.logout();
    if (!mounted) return;
    AppRouter.resetToLanding(context);
  }

  Future<void> _confirmLogout() async {
    final shouldLogout = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Đăng xuất?'),
        content: const Text(
          'Bạn chưa thiết lập username. Đăng xuất để đăng nhập bằng tài khoản khác?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Ở lại'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Đăng xuất'),
          ),
        ],
      ),
    );
    if (shouldLogout == true && mounted) {
      await _handleLogout();
    }
  }

  Future<void> _handleSubmit() async {
    final username = _usernameController.text.trim();
    final validationError = UsernameValidator.validate(username);
    if (validationError != null) {
      _showError(validationError);
      return;
    }

    final authVM = context.read<AuthViewModel>();

    if (_availabilityStatus == UsernameAvailabilityStatus.available) {

    } else {
      final status = await _availabilityChecker.checkNow(
        value: username,
        getCurrentValue: () => _usernameController.text,
        checkAvailable: authVM.checkUsernameAvailable,
        onUpdate: (s, _) {
          if (!mounted) return;
          setState(() => _availabilityStatus = s);
        },
      );

      if (!mounted) return;

      switch (status) {
        case UsernameAvailabilityStatus.available:
          break;
        case UsernameAvailabilityStatus.taken:
          _showError('Username đã được sử dụng. Vui lòng chọn tên khác.');
          return;
        case UsernameAvailabilityStatus.error:
          _showError('Không kiểm tra được username. Vui lòng thử lại.');
          return;
        default:
          _showError('Vui lòng nhập username hợp lệ và đợi kiểm tra xong.');
          return;
      }
    }

    try {
      await authVM.setUsername(username);
      if (!mounted) return;
      await context.read<AudioViewModel>().loadSessionData();
      if (!mounted) return;
      NotificationHelper.showSuccess(context, 'Thiết lập username thành công!');
      AppRouter.resetToHome(context);
    } catch (e) {
      _showError(e.toString().replaceAll('Exception: ', ''));
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) {
        if (!didPop) _confirmLogout();
      },
      child: Scaffold(
        backgroundColor: AppColors.background,
        body: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const SizedBox(height: 24),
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
                          errorBuilder: (context, error, stackTrace) =>
                              const Icon(Icons.alternate_email, color: AppColors.primary, size: 36),
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(height: 32),
                  Text(
                    'Chọn username',
                    style: GoogleFonts.inter(
                      fontSize: 28,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    'Username dùng để @mention trong bình luận. Bạn cần thiết lập trước khi vào ứng dụng.',
                    style: GoogleFonts.inter(fontSize: 15, color: AppColors.textSecondary, height: 1.4),
                  ),
                  const SizedBox(height: 32),
                  InputField(
                    label: 'Username',
                    hint: 'ten_cua_ban',
                    controller: _usernameController,
                    prefixText: '@',
                    onChanged: _onUsernameChanged,
                  ),
                  UsernameAvailabilityIndicator(status: _availabilityStatus),
                  const SizedBox(height: 8),
                  Text(
                    '2–50 ký tự. Chữ, số, dấu chấm, gạch dưới hoặc gạch ngang. Không khoảng trắng.',
                    style: GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary),
                  ),
                  const SizedBox(height: 32),
                  Consumer<AuthViewModel>(
                    builder: (context, authVM, _) {
                      return CustomButton(
                        text: authVM.isLoading ? 'Đang xử lý...' : 'Xác nhận',
                        onPressed: authVM.isLoading ? () {} : _handleSubmit,
                      );
                    },
                  ),
                  const SizedBox(height: 16),
                  Center(
                    child: TextButton(
                      onPressed: _confirmLogout,
                      child: Text(
                        'Đăng xuất và dùng tài khoản khác',
                        style: GoogleFonts.inter(
                          color: AppColors.textSecondary,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

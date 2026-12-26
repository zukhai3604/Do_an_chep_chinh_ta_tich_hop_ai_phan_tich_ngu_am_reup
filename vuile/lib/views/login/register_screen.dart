import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import 'dart:async';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_images.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/input_field.dart';
import '../../utils/notification_helper.dart';
import '../../utils/username_availability_checker.dart';
import '../../utils/username_validator.dart';
import '../../utils/form_validators.dart';
import '../../widgets/username_availability_indicator.dart';
import '../../core/routes/app_router.dart';

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  int _step = 1;
  final TextEditingController _fullNameController = TextEditingController();
  final TextEditingController _usernameController = TextEditingController();
  final TextEditingController _emailController = TextEditingController();
  final TextEditingController _passwordController = TextEditingController();
  final TextEditingController _confirmPasswordController = TextEditingController();
  final TextEditingController _otpController = TextEditingController();
  final List<TextEditingController> _otpControllers = List.generate(6, (_) => TextEditingController());
  final List<FocusNode> _otpFocusNodes = List.generate(6, (_) => FocusNode());
  Timer? _timer;
  int _secondsRemaining = 60;
  bool _canResend = false;

  final UsernameAvailabilityChecker _usernameChecker = UsernameAvailabilityChecker();
  UsernameAvailabilityStatus _usernameStatus = UsernameAvailabilityStatus.idle;

  @override
  void dispose() {
    _usernameChecker.dispose();
    _fullNameController.dispose();
    _usernameController.dispose();
    _emailController.dispose();
    _passwordController.dispose();
    _confirmPasswordController.dispose();
    _otpController.dispose();
    for (var controller in _otpControllers) {
      controller.dispose();
    }
    for (var node in _otpFocusNodes) {
      node.dispose();
    }
    _timer?.cancel();
    super.dispose();
  }

  void _startTimer() {
    _timer?.cancel();
    setState(() {
      _secondsRemaining = 60;
      _canResend = false;
    });
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (_secondsRemaining == 0) {
        setState(() {
          _timer?.cancel();
          _canResend = true;
        });
      } else {
        setState(() {
          _secondsRemaining--;
        });
      }
    });
  }

  void _showError(String message) {
    if (!mounted) return;
    NotificationHelper.showError(context, message);
  }

  void _goToLogin() {
    if (Navigator.canPop(context)) {
      Navigator.pop(context);
      return;
    }
    AppRouter.toLogin(context, replace: true);
  }

  void _showSuccess(String message) {
    if (!mounted) return;
    NotificationHelper.showSuccess(context, message);
  }

  void _onUsernameChanged(String value) {
    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    _usernameChecker.scheduleCheck(
      value: value,
      getCurrentValue: () => _usernameController.text,
      checkAvailable: authVM.checkUsernameAvailable,
      onUpdate: (status, _) {
        if (!mounted) return;
        setState(() => _usernameStatus = status);
      },
    );
  }

  void _handleSendOtp() async {
    final fullName = _fullNameController.text.trim();
    final username = _usernameController.text.trim();
    final email = _emailController.text.trim();
    final password = _passwordController.text;
    final confirmPassword = _confirmPasswordController.text;

    if (fullName.isEmpty || username.isEmpty || email.isEmpty || password.isEmpty || confirmPassword.isEmpty) {
      _showError('Vui lòng nhập đầy đủ thông tin');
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

    final confirmError = FormValidators.validatePasswordConfirmation(password, confirmPassword);
    if (confirmError != null) {
      _showError(confirmError);
      return;
    }

    final usernameError = UsernameValidator.validate(username);
    if (usernameError != null) {
      _showError(usernameError);
      return;
    }

    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    final usernameStatus = await _usernameChecker.checkNow(
      value: username,
      getCurrentValue: () => _usernameController.text,
      checkAvailable: authVM.checkUsernameAvailable,
      onUpdate: (status, _) {
        if (!mounted) return;
        setState(() => _usernameStatus = status);
      },
    );

    if (usernameStatus == UsernameAvailabilityStatus.taken) {
      _showError('Username đã được sử dụng. Vui lòng chọn tên khác.');
      return;
    }
    if (usernameStatus == UsernameAvailabilityStatus.error) {
      _showError('Không kiểm tra được username. Vui lòng thử lại.');
      return;
    }
    if (usernameStatus != UsernameAvailabilityStatus.available) {
      _showError('Vui lòng nhập username hợp lệ và đợi kiểm tra xong.');
      return;
    }

    try {
      await authVM.sendOtpRegister(email, fullName, password, confirmPassword, username: username);
      if (mounted) {
        setState(() {
          _step = 2;
          for (var controller in _otpControllers) {
            controller.clear();
          }
          _otpController.clear();
        });
        _startTimer();
        _showSuccess('Mã OTP đã được gửi đến email của bạn');
      }
    } catch (e) {
      _showError(e.toString().replaceAll('Exception: ', ''));
    }
  }

  void _handleVerifyOtp() async {
    final email = _emailController.text.trim();
    final otp = _otpController.text.trim();

    if (otp.isEmpty || otp.length < 6) {
      _showError('Vui lòng nhập đầy đủ mã OTP gồm 6 chữ số');
      return;
    }

    final authVM = Provider.of<AuthViewModel>(context, listen: false);
    try {
      await authVM.verifyRegister(email, otp);
      if (mounted && authVM.isAuthenticated) {
        await context.read<AudioViewModel>().loadSessionData();
        if (!mounted) return;
        _showSuccess('Đăng ký thành công!');
        if (authVM.isAuthenticated && authVM.needsUsernameSetup) {
          AppRouter.resetToSetUsername(context);
        } else if (authVM.isAuthenticated) {
          AppRouter.resetToHome(context);
        }
      }
    } catch (e) {
      _showError(e.toString().replaceAll('Exception: ', ''));
    }
  }

  Widget _buildStep1() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        InputField(
          label: "Họ và tên",
          hint: "Nguyễn Văn A",
          controller: _fullNameController,
        ),
        const SizedBox(height: 16),
        InputField(
          label: "Username",
          hint: "ten_cua_ban",
          prefixText: "@",
          controller: _usernameController,
          onChanged: _onUsernameChanged,
        ),
        UsernameAvailabilityIndicator(status: _usernameStatus),
        const SizedBox(height: 16),
        InputField(
          label: "Email",
          hint: "example@gmail.com",
          controller: _emailController,
        ),
        const SizedBox(height: 16),
        InputField(
          label: "Mật khẩu",
          hint: "••••••••",
          isPassword: true,
          controller: _passwordController,
        ),
        const SizedBox(height: 16),
        InputField(
          label: "Nhập lại mật khẩu",
          hint: "••••••••",
          isPassword: true,
          controller: _confirmPasswordController,
        ),
        const SizedBox(height: 32),
        Consumer<AuthViewModel>(
          builder: (context, authVM, child) {
            return CustomButton(
              text: authVM.isLoading ? "Đang xử lý..." : "Đăng ký",
              onPressed: authVM.isLoading ? () {} : _handleSendOtp,
            );
          },
        ),
      ],
    );
  }

  Widget _buildStep2() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          "Vui lòng nhập mã OTP gồm 6 chữ số đã được gửi đến email ${_emailController.text}.",
          style: GoogleFonts.inter(fontSize: 14, color: AppColors.textSecondary),
        ),
        const SizedBox(height: 24),
        Text(
          "Mã OTP",
          style: GoogleFonts.inter(
            fontSize: 14,
            fontWeight: FontWeight.w600,
            color: AppColors.textPrimary,
          ),
        ),
        const SizedBox(height: 8),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: List.generate(6, (index) {
            return SizedBox(
              width: 48,
              height: 56,
              child: TextField(
                controller: _otpControllers[index],
                focusNode: _otpFocusNodes[index],
                keyboardType: TextInputType.number,
                textAlign: TextAlign.center,
                maxLength: 1,
                style: GoogleFonts.inter(
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                  color: AppColors.textPrimary,
                ),
                decoration: InputDecoration(
                  counterText: "",
                  filled: true,
                  fillColor: Colors.white,
                  contentPadding: EdgeInsets.zero,
                  enabledBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(12),
                    borderSide: const BorderSide(color: AppColors.card, width: 1.5),
                  ),
                  focusedBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(12),
                    borderSide: const BorderSide(color: AppColors.accent, width: 2),
                  ),
                ),
                onChanged: (value) {
                  if (value.isNotEmpty) {
                    if (index < 5) {
                      _otpFocusNodes[index + 1].requestFocus();
                    } else {
                      _otpFocusNodes[index].unfocus();
                    }
                  } else {
                    if (index > 0) {
                      _otpFocusNodes[index - 1].requestFocus();
                    }
                  }
                  _otpController.text = _otpControllers.map((c) => c.text).join();
                },
              ),
            );
          }),
        ),
        const SizedBox(height: 20),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              _canResend ? "Bạn chưa nhận được mã?" : "Gửi lại mã sau:",
              style: GoogleFonts.inter(
                fontSize: 13,
                color: AppColors.textSecondary,
              ),
            ),
            if (_canResend)
              TextButton(
                onPressed: _handleSendOtp,
                style: TextButton.styleFrom(
                  padding: EdgeInsets.zero,
                  minimumSize: Size.zero,
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                child: Text(
                  "Gửi lại mã",
                  style: GoogleFonts.inter(
                    fontSize: 13,
                    fontWeight: FontWeight.bold,
                    color: AppColors.primary,
                  ),
                ),
              )
            else
              Text(
                "${_secondsRemaining}s",
                style: GoogleFonts.inter(
                  fontSize: 13,
                  fontWeight: FontWeight.bold,
                  color: AppColors.primary,
                ),
              ),
          ],
        ),
        const SizedBox(height: 32),
        Consumer<AuthViewModel>(
          builder: (context, authVM, child) {
            return CustomButton(
              text: authVM.isLoading ? "Đang xác thực..." : "Xác nhận và hoàn tất",
              onPressed: authVM.isLoading ? () {} : _handleVerifyOtp,
            );
          },
        ),
        const SizedBox(height: 16),
        Center(
          child: TextButton(
            onPressed: _goToLogin,
            child: Text(
              "Đã có tài khoản? Đăng nhập",
              style: GoogleFonts.inter(
                color: AppColors.primary,
                fontWeight: FontWeight.bold,
              ),
            ),
          ),
        ),
        const SizedBox(height: 8),
        Center(
          child: TextButton(
            onPressed: () {
              setState(() {
                _step = 1;
              });
            },
            child: Text(
              "Quay lại",
              style: GoogleFonts.inter(
                color: AppColors.primary,
                fontWeight: FontWeight.bold,
              ),
            ),
          ),
        )
      ],
    );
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
              _step == 1 ? "Tạo tài khoản mới" : "Xác thực Email",
              style: GoogleFonts.inter(
                fontSize: 32,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              _step == 1 ? "Đăng ký để trải nghiệm ứng dụng" : "Hoàn tất đăng ký",
              style: GoogleFonts.inter(fontSize: 16, color: AppColors.textSecondary),
            ),
            const SizedBox(height: 32),
            _step == 1 ? _buildStep1() : _buildStep2(),

            if (_step == 1) ...[
              const SizedBox(height: 24),
              Center(
                child: TextButton(
                  onPressed: _goToLogin,
                  child: RichText(
                    text: TextSpan(
                      text: "Đã có tài khoản? ",
                      style: GoogleFonts.inter(color: AppColors.textSecondary),
                      children: const [
                        TextSpan(
                          text: "Đăng nhập",
                          style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ]
          ],
        ),
      ),
    );
  }
}

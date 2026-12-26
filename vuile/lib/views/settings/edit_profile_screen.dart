import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../utils/username_availability_checker.dart';
import '../../utils/username_validator.dart';
import '../../widgets/username_availability_indicator.dart';
import '../../utils/notification_helper.dart';
import '../../utils/profile_formatters.dart';
import 'avatar_editor_screen.dart';

class EditProfileScreen extends StatefulWidget {
  const EditProfileScreen({super.key});

  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {

  Future<void> _showEditBottomSheet({
    required BuildContext context,
    required String title,
    required Widget content,
    required Future<void> Function() onSave,
  }) {
    bool isSaving = false;
    final scaffoldContext = context;

    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (bottomSheetContext) {
        return StatefulBuilder(
          builder: (context, setBottomSheetState) {
            return Padding(
              padding: EdgeInsets.only(
                bottom: MediaQuery.of(context).viewInsets.bottom,
              ),
              child: Container(
                decoration: const BoxDecoration(
                  color: AppColors.background,
                  borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
                ),
                padding: const EdgeInsets.fromLTRB(24, 16, 24, 32),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Center(
                      child: Container(
                        width: 48,
                        height: 5,
                        decoration: BoxDecoration(
                          color: AppColors.textSecondary.withOpacity(0.2),
                          borderRadius: BorderRadius.circular(10),
                        ),
                      ),
                    ),
                    const SizedBox(height: 24),
                    Text(
                      title,
                      style: GoogleFonts.inter(
                        fontSize: 20,
                        fontWeight: FontWeight.bold,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 24),
                    content,
                    const SizedBox(height: 32),
                    SizedBox(
                      height: 56,
                      child: ElevatedButton(
                        onPressed: isSaving
                            ? null
                            : () async {
                                setBottomSheetState(() => isSaving = true);
                                try {
                                  await onSave();
                                  if (!bottomSheetContext.mounted) return;
                                  Navigator.pop(bottomSheetContext);
                                  if (scaffoldContext.mounted) {
                                    NotificationHelper.showSuccess(
                                      scaffoldContext,
                                      'Cập nhật thành công',
                                    );
                                  }
                                } catch (e) {
                                  setBottomSheetState(() => isSaving = false);
                                  if (bottomSheetContext.mounted) {
                                    NotificationHelper.showError(
                                      bottomSheetContext,
                                      e.toString().replaceAll('Exception: ', ''),
                                    );
                                  }
                                }
                              },
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.primary,
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(20),
                          ),
                          elevation: 0,
                        ),
                        child: isSaving
                            ? const SizedBox(
                                width: 24,
                                height: 24,
                                child: CircularProgressIndicator(
                                  color: Colors.white,
                                  strokeWidth: 2.5,
                                ),
                              )
                            : Text(
                                "Lưu",
                                style: GoogleFonts.inter(
                                  fontSize: 16,
                                  fontWeight: FontWeight.bold,
                                  color: Colors.white,
                                ),
                              ),
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
  }


  void _showEditNameBottomSheet(BuildContext context, AuthViewModel authVM) {
    final nameController = TextEditingController(text: authVM.userName);
    final formKey = GlobalKey<FormState>();

    _showEditBottomSheet(
      context: context,
      title: "Thay đổi họ và tên",
      content: Form(
        key: formKey,
        child: TextFormField(
          controller: nameController,
          autofocus: true,
          textCapitalization: TextCapitalization.words,
          style: GoogleFonts.inter(color: AppColors.textPrimary),
          decoration: InputDecoration(
            hintText: "Nhập họ và tên mới",
            hintStyle: GoogleFonts.inter(color: AppColors.textSecondary.withOpacity(0.5)),
            contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
            border: OutlineInputBorder(
              borderRadius: BorderRadius.circular(16),
              borderSide: BorderSide(color: AppColors.textSecondary.withOpacity(0.2)),
            ),
          ),
          validator: (v) => v == null || v.trim().isEmpty ? "Vui lòng nhập họ và tên" : null,
        ),
      ),
      onSave: () async {
        if (formKey.currentState!.validate()) {
          await authVM.updateProfile(fullName: nameController.text.trim());
        } else {
          throw Exception("Vui lòng nhập đúng thông tin");
        }
      },
    );
  }


  void _showEditUsernameBottomSheet(BuildContext context, AuthViewModel authVM) {
    final usernameController = TextEditingController(text: authVM.username ?? '');
    final availabilityChecker = UsernameAvailabilityChecker();
    UsernameAvailabilityStatus availabilityStatus = UsernameAvailabilityStatus.idle;

    _showEditBottomSheet(
      context: context,
      title: "Thay đổi username",
      content: StatefulBuilder(
        builder: (context, setSheetState) {
          void onUsernameChanged(String value) {
            availabilityChecker.scheduleCheck(
              value: value,
              getCurrentValue: () => usernameController.text,
              checkAvailable: authVM.checkUsernameAvailable,
              unchangedUsername: authVM.username,
              onUpdate: (status, _) {
                if (!context.mounted) return;
                setSheetState(() => availabilityStatus = status);
              },
            );
          }

          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextFormField(
                controller: usernameController,
                autofocus: true,
                style: GoogleFonts.inter(color: AppColors.textPrimary),
                decoration: InputDecoration(
                  hintText: "ten_cua_ban",
                  prefixText: "@",
                  hintStyle: GoogleFonts.inter(color: AppColors.textSecondary.withOpacity(0.5)),
                  contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(16),
                    borderSide: BorderSide(color: AppColors.textSecondary.withOpacity(0.2)),
                  ),
                ),
                onChanged: onUsernameChanged,
              ),
              UsernameAvailabilityIndicator(status: availabilityStatus),
            ],
          );
        },
      ),
      onSave: () async {
        final username = usernameController.text.trim();
        final error = UsernameValidator.validate(username);
        if (error != null) throw Exception(error);

        final status = await availabilityChecker.checkNow(
          value: username,
          getCurrentValue: () => usernameController.text,
          checkAvailable: authVM.checkUsernameAvailable,
          unchangedUsername: authVM.username,
          onUpdate: (_, __) {},
        );

        switch (status) {
          case UsernameAvailabilityStatus.available:
            break;
          case UsernameAvailabilityStatus.taken:
            throw Exception('Username đã được sử dụng');
          case UsernameAvailabilityStatus.error:
            throw Exception('Không kiểm tra được username. Vui lòng thử lại.');
          default:
            throw Exception('Vui lòng nhập username hợp lệ và đợi kiểm tra xong.');
        }

        await authVM.updateProfile(username: username);
      },
    ).whenComplete(availabilityChecker.dispose);
  }


  void _showEditPhoneBottomSheet(BuildContext context, AuthViewModel authVM) {
    final phoneController = TextEditingController(text: authVM.phone ?? '');
    final formKey = GlobalKey<FormState>();

    _showEditBottomSheet(
      context: context,
      title: "Thay đổi số điện thoại",
      content: Form(
        key: formKey,
        child: TextFormField(
          controller: phoneController,
          autofocus: true,
          keyboardType: TextInputType.phone,
          style: GoogleFonts.inter(color: AppColors.textPrimary),
          decoration: InputDecoration(
            hintText: "Nhập số điện thoại mới",
            hintStyle: GoogleFonts.inter(color: AppColors.textSecondary.withOpacity(0.5)),
            contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
            border: OutlineInputBorder(
              borderRadius: BorderRadius.circular(16),
              borderSide: BorderSide(color: AppColors.textSecondary.withOpacity(0.2)),
            ),
          ),
          validator: (v) {
            if (v == null || v.trim().isEmpty) return null;
            final clean = v.trim();
            if (clean.length < 9 || clean.length > 11) {
              return "Số điện thoại không hợp lệ";
            }
            return null;
          },
        ),
      ),
      onSave: () async {
        if (formKey.currentState!.validate()) {
          await authVM.updateProfile(phone: phoneController.text.trim());
        } else {
          throw Exception("Vui lòng nhập đúng thông tin");
        }
      },
    );
  }


  void _showEditBirthDateBottomSheet(BuildContext context, AuthViewModel authVM) {
    final birthDateController = TextEditingController(
      text: ProfileFormatters.formatBirthDateForDisplay(authVM.birthDate) ?? '',
    );

    _showEditBottomSheet(
      context: context,
      title: "Thay đổi ngày sinh",
      content: StatefulBuilder(
        builder: (context, setPickerState) {
          Future<void> selectDatePicker() async {
            DateTime initialDate = DateTime.now().subtract(const Duration(days: 365 * 20));
            if (birthDateController.text.isNotEmpty) {
              try {
                final parts = birthDateController.text.split('/');
                if (parts.length == 3) {
                  initialDate = DateTime(
                    int.parse(parts[2]),
                    int.parse(parts[1]),
                    int.parse(parts[0]),
                  );
                }
              } catch (_) {}
            }

            final DateTime? picked = await showDatePicker(
              context: context,
              initialDate: initialDate,
              firstDate: DateTime(1900),
              lastDate: DateTime.now(),
              builder: (context, child) {
                return Theme(
                  data: Theme.of(context).copyWith(
                    colorScheme: const ColorScheme.light(
                      primary: AppColors.primary,
                      onPrimary: AppColors.white,
                      onSurface: AppColors.textPrimary,
                    ),
                  ),
                  child: child!,
                );
              },
            );

            if (picked != null) {
              final formatted = "${picked.day.toString().padLeft(2, '0')}/${picked.month.toString().padLeft(2, '0')}/${picked.year}";
              birthDateController.text = formatted;
              setPickerState(() {});
            }
          }

          return GestureDetector(
            onTap: selectDatePicker,
            child: AbsorbPointer(
              child: TextFormField(
                controller: birthDateController,
                readOnly: true,
                style: GoogleFonts.inter(color: AppColors.textPrimary),
                decoration: InputDecoration(
                  hintText: "Chọn ngày sinh",
                  hintStyle: GoogleFonts.inter(color: AppColors.textSecondary.withOpacity(0.5)),
                  suffixIcon: const Icon(Icons.calendar_today, color: AppColors.primary, size: 20),
                  contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(16),
                    borderSide: BorderSide(color: AppColors.textSecondary.withOpacity(0.2)),
                  ),
                ),
              ),
            ),
          );
        },
      ),
      onSave: () async {
        final value = birthDateController.text.trim();
        if (value.isEmpty) {
          throw Exception('Vui lòng chọn ngày sinh');
        }
        await authVM.updateProfile(birthDate: value);
      },
    );
  }


  void _showEditGenderBottomSheet(BuildContext context, AuthViewModel authVM) {
    String? localGender = authVM.gender != null && authVM.gender!.trim().isNotEmpty
        ? ProfileFormatters.normalizeGenderForDisplay(authVM.gender)
        : null;

    _showEditBottomSheet(
      context: context,
      title: "Thay đổi giới tính",
      content: StatefulBuilder(
        builder: (context, setGenderState) {
          Widget buildGenderOption(String value, String label) {
            final isSelected = localGender == value;
            return GestureDetector(
              onTap: () {
                setGenderState(() {
                  localGender = value;
                });
              },
              child: Container(
                margin: const EdgeInsets.only(bottom: 12),
                padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
                decoration: BoxDecoration(
                  color: isSelected ? AppColors.primary.withOpacity(0.05) : AppColors.card,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(
                    color: isSelected ? AppColors.primary : AppColors.textSecondary.withOpacity(0.1),
                    width: isSelected ? 2 : 1,
                  ),
                ),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        label,
                        style: GoogleFonts.inter(
                          fontSize: 16,
                          fontWeight: isSelected ? FontWeight.bold : FontWeight.normal,
                          color: isSelected ? AppColors.primary : AppColors.textPrimary,
                        ),
                      ),
                    ),
                    if (isSelected)
                      const Icon(Icons.check_circle, color: AppColors.primary)
                    else
                      Icon(Icons.radio_button_unchecked, color: AppColors.textSecondary.withOpacity(0.4)),
                  ],
                ),
              ),
            );
          }

          return Column(
            children: [
              buildGenderOption('nam', "Nam"),
              buildGenderOption('nữ', "Nữ"),
            ],
          );
        },
      ),
      onSave: () async {
        if (localGender == null || localGender!.isEmpty) {
          throw Exception('Vui lòng chọn giới tính');
        }
        await authVM.updateProfile(gender: localGender);
      },
    );
  }

  Widget _buildProfileFieldBox({
    required String label,
    required String value,
    required VoidCallback onTap,
  }) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        margin: const EdgeInsets.only(bottom: 16),
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
        decoration: BoxDecoration(
          color: AppColors.card,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: AppColors.textSecondary.withOpacity(0.1)),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withOpacity(0.02),
              blurRadius: 10,
              offset: const Offset(0, 4),
            ),
          ],
        ),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    label,
                    style: GoogleFonts.inter(
                      fontSize: 13,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textSecondary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    value.isEmpty ? "Chưa thiết lập" : value,
                    style: GoogleFonts.inter(
                      fontSize: 16,
                      fontWeight: FontWeight.w600,
                      color: value.isEmpty ? AppColors.textSecondary.withOpacity(0.6) : AppColors.textPrimary,
                      fontStyle: value.isEmpty ? FontStyle.italic : FontStyle.normal,
                    ),
                  ),
                ],
              ),
            ),
            const Icon(
              Icons.chevron_right,
              color: AppColors.textSecondary,
              size: 20,
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final authVM = Provider.of<AuthViewModel>(context);


    String displayGender = ProfileFormatters.genderLabel(authVM.gender);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        iconTheme: const IconThemeData(color: AppColors.textPrimary),
        title: Text(
          "Chỉnh sửa hồ sơ",
          style: GoogleFonts.inter(
            fontWeight: FontWeight.bold,
            color: AppColors.textPrimary,
          ),
        ),
        leading: IconButton(
          icon: const Icon(Icons.arrow_back, color: AppColors.textPrimary),
          onPressed: () => Navigator.pop(context),
        ),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(24),
        child: Column(
          children: [

            Center(
              child: Stack(
                children: [
                  Container(
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      border: Border.all(color: AppColors.accent, width: 4),
                    ),
                    child: CircleAvatar(
                      radius: 50,
                      backgroundColor: AppColors.card,
                      backgroundImage: authVM.avatarUrl != null ? NetworkImage(authVM.avatarUrl!) : null,
                      child: authVM.avatarUrl == null
                          ? const Icon(Icons.person, color: AppColors.textSecondary, size: 50)
                          : null,
                    ),
                  ),
                  Positioned(
                    bottom: 0,
                    right: 0,
                    child: GestureDetector(
                      onTap: () async {
                        await Navigator.push<bool>(
                          context,
                          MaterialPageRoute(builder: (context) => const AvatarEditorScreen()),
                        );
                      },
                      child: const CircleAvatar(
                        radius: 16,
                        backgroundColor: AppColors.accent,
                        child: Icon(Icons.edit, color: AppColors.white, size: 16),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 40),


            _buildProfileFieldBox(
              label: "Họ và tên",
              value: authVM.userName,
              onTap: () => _showEditNameBottomSheet(context, authVM),
            ),
            _buildProfileFieldBox(
              label: "Username",
              value: authVM.username != null ? '@${authVM.username}' : "",
              onTap: () => _showEditUsernameBottomSheet(context, authVM),
            ),
            _buildProfileFieldBox(
              label: "Số điện thoại",
              value: authVM.phone ?? "",
              onTap: () => _showEditPhoneBottomSheet(context, authVM),
            ),
            _buildProfileFieldBox(
              label: "Ngày sinh",
              value: ProfileFormatters.formatBirthDateForDisplay(authVM.birthDate) ?? "",
              onTap: () => _showEditBirthDateBottomSheet(context, authVM),
            ),
            _buildProfileFieldBox(
              label: "Giới tính",
              value: displayGender,
              onTap: () => _showEditGenderBottomSheet(context, authVM),
            ),
            const SizedBox(height: 24),
          ],
        ),
      ),
    );
  }
}

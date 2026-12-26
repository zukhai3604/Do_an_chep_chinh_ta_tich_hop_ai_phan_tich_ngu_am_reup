import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import 'package:image_picker/image_picker.dart';
import 'package:image_cropper/image_cropper.dart';
import 'dart:io';
import 'package:http/http.dart' as http;
import 'package:path_provider/path_provider.dart';
import '../../core/constants/app_colors.dart';
import '../../utils/notification_helper.dart';
import '../../viewmodels/auth_viewmodel.dart';

class AvatarEditorScreen extends StatefulWidget {
  const AvatarEditorScreen({super.key});

  @override
  State<AvatarEditorScreen> createState() => _AvatarEditorScreenState();
}

class _AvatarEditorScreenState extends State<AvatarEditorScreen> {
  bool _isActionLoading = false;

  Future<void> _pickAndCrop() async {
    final picker = ImagePicker();
    final pickedFile = await picker.pickImage(source: ImageSource.gallery);

    if (pickedFile != null && mounted) {
      await _cropAndUpload(File(pickedFile.path));
    }
  }

  Future<void> _editCurrentPhoto(String? avatarUrl) async {
    if (avatarUrl == null) {
      NotificationHelper.showWarning(context, 'Bạn chưa có ảnh đại diện nào để chỉnh sửa');
      return;
    }

    setState(() => _isActionLoading = true);
    try {
      final response = await http.get(Uri.parse(avatarUrl));
      if (response.statusCode == 200) {
        final tempDir = await getTemporaryDirectory();
        final file = File('${tempDir.path}/current_avatar.png');
        await file.writeAsBytes(response.bodyBytes);

        if (mounted) {
          await _cropAndUpload(file);
        }
      } else {
        throw Exception('Không thể tải ảnh hiện tại');
      }
    } catch (e) {
      if (mounted) {
        NotificationHelper.showError(context, 'Lỗi: ${e.toString()}');
      }
    } finally {
      if (mounted) setState(() => _isActionLoading = false);
    }
  }

  Future<void> _cropAndUpload(File file) async {
    final cropped = await ImageCropper().cropImage(
      sourcePath: file.path,
      aspectRatio: const CropAspectRatio(ratioX: 1, ratioY: 1),
      compressFormat: ImageCompressFormat.jpg,
      compressQuality: 90,
      uiSettings: [
        AndroidUiSettings(
          toolbarTitle: 'Căn chỉnh ảnh',
          toolbarColor: AppColors.primary,
          toolbarWidgetColor: Colors.white,
          initAspectRatio: CropAspectRatioPreset.square,
          lockAspectRatio: true,
          activeControlsWidgetColor: AppColors.accent,
        ),
        IOSUiSettings(
          title: 'Căn chỉnh ảnh',
          aspectRatioLockEnabled: true,
          resetAspectRatioEnabled: false,
        ),
      ],
    );

    if (cropped == null || !mounted) return;

    await _uploadAvatar(File(cropped.path));
  }

  Future<void> _uploadAvatar(File file) async {
    setState(() => _isActionLoading = true);
    try {
      final authVM = context.read<AuthViewModel>();
      await authVM.updateProfile(avatarFile: file);

      if (mounted) {
        NotificationHelper.showSuccess(context, 'Cập nhật ảnh thành công');
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        NotificationHelper.showError(
          context,
          e.toString().replaceAll('Exception: ', ''),
        );
      }
    } finally {
      if (mounted) setState(() => _isActionLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final authVM = context.watch<AuthViewModel>();

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(
          'Ảnh đại diện',
          style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: AppColors.white),
        ),
        backgroundColor: AppColors.primary,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back, color: AppColors.white),
          onPressed: () => Navigator.pop(context),
        ),
      ),
      body: Column(
        children: [
          const SizedBox(height: 60),
          Center(
            child: Stack(
              alignment: Alignment.center,
              children: [
                Container(
                  padding: const EdgeInsets.all(4),
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    border: Border.all(color: AppColors.accent, width: 3),
                  ),
                  child: CircleAvatar(
                    radius: 120,
                    backgroundColor: AppColors.card,
                    backgroundImage: authVM.avatarUrl != null
                        ? NetworkImage(authVM.avatarUrl!)
                        : null,
                    child: authVM.avatarUrl == null
                        ? const Icon(Icons.person, size: 100, color: AppColors.textSecondary)
                        : null,
                  ),
                ),
                if (_isActionLoading)
                  const CircularProgressIndicator(color: AppColors.primary),
              ],
            ),
          ),
          const SizedBox(height: 32),
          Text(
            authVM.userName,
            style: GoogleFonts.inter(
              fontSize: 22,
              fontWeight: FontWeight.bold,
              color: AppColors.textPrimary,
            ),
          ),
          const Spacer(),
          Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              children: [
                if (authVM.avatarUrl != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 16),
                    child: SizedBox(
                      width: double.infinity,
                      height: 56,
                      child: OutlinedButton.icon(
                        onPressed: _isActionLoading
                            ? null
                            : () => _editCurrentPhoto(authVM.avatarUrl),
                        icon: const Icon(Icons.edit_outlined),
                        label: Text(
                          'Chỉnh sửa ảnh hiện tại',
                          style: GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.w600),
                        ),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: AppColors.primary,
                          side: const BorderSide(color: AppColors.primary, width: 1.5),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                        ),
                      ),
                    ),
                  ),
                SizedBox(
                  width: double.infinity,
                  height: 56,
                  child: ElevatedButton.icon(
                    onPressed: _isActionLoading ? null : _pickAndCrop,
                    icon: const Icon(Icons.photo_library_outlined),
                    label: Text(
                      'Chọn ảnh từ thư viện',
                      style: GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.bold),
                    ),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppColors.primary,
                      foregroundColor: Colors.white,
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                    ),
                  ),
                ),
                const SizedBox(height: 20),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

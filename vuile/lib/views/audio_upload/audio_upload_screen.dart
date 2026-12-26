import 'dart:io';
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import 'package:file_picker/file_picker.dart';
import 'package:image_picker/image_picker.dart';
import '../../core/constants/app_colors.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../utils/notification_helper.dart';

class AudioUploadScreen extends StatefulWidget {
  const AudioUploadScreen({super.key});

  @override
  State<AudioUploadScreen> createState() => _AudioUploadScreenState();
}

class _AudioUploadScreenState extends State<AudioUploadScreen> {
  final _formKey = GlobalKey<FormState>();
  final _titleController = TextEditingController();
  final _descController = TextEditingController();
  final _transcriptController = TextEditingController();
  final _uploaderNoteController = TextEditingController();

  String _difficulty = 'easy';
  File? _audioFile;
  File? _thumbnailFile;
  bool _isUploading = false;
  String _audioFileName = '';
  String _audioFileSize = '';

  String? _categoryId;
  String? _audioSourceId;
  String? _selectedTopicId;
  final List<String> _selectedTagIds = [];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<AudioViewModel>().fetchUploadOptions();
    });
  }

  @override
  void dispose() {
    _titleController.dispose();
    _descController.dispose();
    _transcriptController.dispose();
    _uploaderNoteController.dispose();
    super.dispose();
  }

  Future<void> _pickAudioFile() async {
    try {
      final result = await FilePicker.pickFiles(
        type: FileType.custom,
        allowedExtensions: ['mp3', 'wav', 'm4a', 'ogg', 'aac'],
      );

      if (result != null && result.files.single.path != null) {
        final file = File(result.files.single.path!);
        final bytes = await file.length();
        final sizeMb = (bytes / (1024 * 1024)).toStringAsFixed(2);
        
        setState(() {
          _audioFile = file;
          _audioFileName = result.files.single.name;
          _audioFileSize = "$sizeMb MB";
        });

        NotificationHelper.showInfo(context, 'Đã chọn file âm thanh: $_audioFileName');
      }
    } catch (e) {
      NotificationHelper.showError(context, 'Lỗi chọn file: $e');
    }
  }

  Future<void> _pickThumbnail() async {
    try {
      final picker = ImagePicker();
      final picked = await picker.pickImage(source: ImageSource.gallery);
      if (picked != null) {
        setState(() {
          _thumbnailFile = File(picked.path);
        });
      }
    } catch (e) {
      NotificationHelper.showError(context, 'Lỗi chọn hình ảnh: $e');
    }
  }

  Future<void> _handleSubmit() async {
    if (!_formKey.currentState!.validate()) return;

    if (_audioFile == null) {
      NotificationHelper.showWarning(context, 'Vui lòng chọn một file âm thanh để tải lên!');
      return;
    }

    setState(() {
      _isUploading = true;
    });

    try {
      final audioVM = context.read<AudioViewModel>();
      
      await audioVM.uploadNewAudio(
        title: _titleController.text.trim(),
        description: _descController.text.trim(),
        difficulty: _difficulty,
        audioFile: _audioFile!,
        thumbnailFile: _thumbnailFile,
        transcriptText: _transcriptController.text.trim().isNotEmpty 
            ? _transcriptController.text.trim() 
            : null,
        uploaderNote: _uploaderNoteController.text.trim().isNotEmpty
            ? _uploaderNoteController.text.trim()
            : null,
        categoryId: _categoryId,
        audioSourceId: _audioSourceId,
        tagsCsv: _selectedTagIds.isNotEmpty ? _selectedTagIds.join(',') : null,
        topicsCsv: _selectedTopicId,
      );

      if (mounted) {
        NotificationHelper.showSuccess(
          context,
          'Đã gửi đóng góp bài nghe thành công! Đang chờ duyệt.',
          duration: const Duration(seconds: 4),
        );
        Navigator.pop(context);
      }
    } catch (e) {
      if (mounted) {
        NotificationHelper.showError(context, 'Lỗi tải lên: $e');
      }
    } finally {
      if (mounted) {
        setState(() {
          _isUploading = false;
        });
      }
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
          icon: const Icon(Icons.arrow_back_ios_new_rounded, color: AppColors.textPrimary),
          onPressed: () => Navigator.pop(context),
        ),
        title: Text(
          "Đóng Góp Bài Nghe",
          style: GoogleFonts.inter(
            fontSize: 20,
            fontWeight: FontWeight.bold,
            color: AppColors.textPrimary,
          ),
        ),
        centerTitle: true,
      ),
      body: Stack(
        children: [
          SingleChildScrollView(
            physics: const BouncingScrollPhysics(),
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            child: Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [

                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(16),
                    decoration: BoxDecoration(
                      color: AppColors.card.withOpacity(0.4),
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: AppColors.card, width: 1),
                    ),
                    child: Row(
                      children: [
                        const Icon(Icons.info_outline_rounded, color: AppColors.primary, size: 20),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Text(
                            "Bài đóng góp của bạn sẽ được gửi tới Ban quản trị để kiểm duyệt và chỉnh sửa trước khi chính thức xuất hiện trên VuiLe.",
                            style: GoogleFonts.inter(
                              fontSize: 12,
                              color: AppColors.textSecondary,
                              height: 1.4,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 24),


                  Text(
                    "Tiêu đề bài học",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _titleController,
                    validator: (val) => (val == null || val.trim().isEmpty) ? "Vui lòng nhập tiêu đề" : null,
                    style: GoogleFonts.inter(fontSize: 14, color: AppColors.textPrimary),
                    decoration: InputDecoration(
                      hintText: "Ví dụ: Luyện nghe tiếng Anh giao tiếp cơ bản",
                      hintStyle: GoogleFonts.inter(fontSize: 14, color: AppColors.textSecondary.withOpacity(0.5)),
                      filled: true,
                      fillColor: Colors.white,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide(color: AppColors.card),
                      ),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide(color: AppColors.card),
                      ),
                      focusedBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
                      ),
                    ),
                  ),
                  const SizedBox(height: 20),


                  Text(
                    "Mô tả ngắn (Hiển thị cho người học)",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _descController,
                    maxLines: 3,
                    style: GoogleFonts.inter(fontSize: 14, color: AppColors.textPrimary),
                    decoration: InputDecoration(
                      hintText: "Nhập tóm tắt nội dung để các học viên khác nắm bắt sơ bộ trước khi nghe bài học...",
                      hintStyle: GoogleFonts.inter(fontSize: 14, color: AppColors.textSecondary.withOpacity(0.5)),
                      filled: true,
                      fillColor: Colors.white,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide(color: AppColors.card),
                      ),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide(color: AppColors.card),
                      ),
                      focusedBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
                      ),
                    ),
                  ),
                  const SizedBox(height: 20),


                  Text(
                    "Độ khó đề xuất",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      _buildDifficultyOption('easy', 'Dễ'),
                      const SizedBox(width: 12),
                      _buildDifficultyOption('medium', 'Trung bình'),
                      const SizedBox(width: 12),
                      _buildDifficultyOption('hard', 'Khó'),
                    ],
                  ),
                  const SizedBox(height: 20),


                  Text(
                    "Chủ đề bài học",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Consumer<AudioViewModel>(
                    builder: (context, audioVM, child) {
                      return DropdownButtonFormField<String>(
                        value: _categoryId,
                        items: [
                          DropdownMenuItem<String>(
                            value: null,
                            child: Text(
                              "Chọn chủ đề",
                              style: GoogleFonts.inter(fontSize: 14, color: AppColors.textSecondary.withOpacity(0.5)),
                            ),
                          ),
                          ...audioVM.categories.map((cat) {
                            return DropdownMenuItem<String>(
                              value: cat['id'].toString(),
                              child: Text(
                                cat['name'] ?? '',
                                style: GoogleFonts.inter(fontSize: 14, color: AppColors.textPrimary),
                              ),
                            );
                          }).toList(),
                        ],
                        onChanged: (val) {
                          setState(() {
                            _categoryId = val;
                          });
                        },
                        decoration: InputDecoration(
                          filled: true,
                          fillColor: Colors.white,
                          contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: BorderSide(color: AppColors.card),
                          ),
                          enabledBorder: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: BorderSide(color: AppColors.card),
                          ),
                          focusedBorder: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
                          ),
                        ),
                      );
                    },
                  ),
                  const SizedBox(height: 20),


                  Text(
                    "Nguồn phát hành",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Consumer<AudioViewModel>(
                    builder: (context, audioVM, child) {
                      return DropdownButtonFormField<String>(
                        value: _audioSourceId,
                        items: [
                          DropdownMenuItem<String>(
                            value: null,
                            child: Text(
                              "Chọn nguồn phát hành",
                              style: GoogleFonts.inter(fontSize: 14, color: AppColors.textSecondary.withOpacity(0.5)),
                            ),
                          ),
                          ...audioVM.sources.map((src) {
                            return DropdownMenuItem<String>(
                              value: src['id'].toString(),
                              child: Text(
                                src['name'] ?? '',
                                style: GoogleFonts.inter(fontSize: 14, color: AppColors.textPrimary),
                              ),
                            );
                          }).toList(),
                        ],
                        onChanged: (val) {
                          setState(() {
                            _audioSourceId = val;
                          });
                        },
                        decoration: InputDecoration(
                          filled: true,
                          fillColor: Colors.white,
                          contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: BorderSide(color: AppColors.card),
                          ),
                          enabledBorder: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: BorderSide(color: AppColors.card),
                          ),
                          focusedBorder: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
                          ),
                        ),
                      );
                    },
                  ),
                  const SizedBox(height: 20),


                  Text(
                    "Chủ đề",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Consumer<AudioViewModel>(
                    builder: (context, audioVM, child) {
                      if (audioVM.exploreTopics.isEmpty) {
                        return Container(
                          padding: const EdgeInsets.symmetric(vertical: 8),
                          child: Text(
                            "Đang tải danh sách chủ đề...",
                            style: GoogleFonts.inter(
                              fontSize: 12,
                              color: AppColors.textSecondary,
                              fontStyle: FontStyle.italic,
                            ),
                          ),
                        );
                      }
                      return Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: audioVM.exploreTopics.map((topic) {
                          final topicId = topic['id'].toString();
                          final isSelected = _selectedTopicId == topicId;
                          return FilterChip(
                            label: Text(
                              topic['name'] ?? '',
                              style: GoogleFonts.inter(
                                fontSize: 13,
                                color: isSelected ? Colors.white : AppColors.textSecondary,
                                fontWeight: isSelected ? FontWeight.bold : FontWeight.normal,
                              ),
                            ),
                            selected: isSelected,
                            onSelected: (selected) {
                              setState(() {
                                _selectedTopicId = selected ? topicId : null;
                              });
                            },
                            selectedColor: AppColors.primary,
                            checkmarkColor: Colors.white,
                            backgroundColor: Colors.white,
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(20),
                              side: BorderSide(
                                color: isSelected ? AppColors.primary : AppColors.card,
                                width: 1,
                              ),
                            ),
                          );
                        }).toList(),
                      );
                    },
                  ),
                  const SizedBox(height: 20),


                  Text(
                    "Thẻ lọc",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.only(top: 4, bottom: 8),
                    child: Text(
                      "Thời lượng được hệ thống tự gán sau khi upload.",
                      style: GoogleFonts.inter(
                        fontSize: 12,
                        color: AppColors.textSecondary,
                        fontStyle: FontStyle.italic,
                      ),
                    ),
                  ),
                  Consumer<AudioViewModel>(
                    builder: (context, audioVM, child) {
                      if (audioVM.tags.isEmpty) {
                        return Container(
                          padding: const EdgeInsets.symmetric(vertical: 8),
                          child: Text(
                            "Đang tải danh sách thẻ lọc...",
                            style: GoogleFonts.inter(
                              fontSize: 12, 
                              color: AppColors.textSecondary, 
                              fontStyle: FontStyle.italic
                            ),
                          ),
                        );
                      }
                      return Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: audioVM.tags
                            .where((tag) => tag['type']?.toString() != 'duration')
                            .map((tag) {
                          final tagId = tag['id'].toString();
                          final isSelected = _selectedTagIds.contains(tagId);
                          return FilterChip(
                            label: Text(
                              tag['name'] ?? '',
                              style: GoogleFonts.inter(
                                fontSize: 13,
                                color: isSelected ? Colors.white : AppColors.textSecondary,
                                fontWeight: isSelected ? FontWeight.bold : FontWeight.normal,
                              ),
                            ),
                            selected: isSelected,
                            onSelected: (selected) {
                              setState(() {
                                if (selected) {
                                  _selectedTagIds.add(tagId);
                                } else {
                                  _selectedTagIds.remove(tagId);
                                }
                              });
                            },
                            selectedColor: AppColors.primary,
                            checkmarkColor: Colors.white,
                            backgroundColor: Colors.white,
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(20),
                              side: BorderSide(
                                color: isSelected ? AppColors.primary : AppColors.card,
                                width: 1,
                              ),
                            ),
                          );
                        }).toList(),
                      );
                    },
                  ),
                  const SizedBox(height: 24),


                  Text(
                    "File âm thanh",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  _buildAudioPickerCard(),
                  const SizedBox(height: 24),


                  Text(
                    "Ảnh thu nhỏ (Không bắt buộc)",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  _buildThumbnailPickerCard(),
                  const SizedBox(height: 24),


                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        "Bản dịch / Lời thoại (Tùy chọn)",
                        style: GoogleFonts.inter(
                          fontSize: 14,
                          fontWeight: FontWeight.bold,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      Text(
                        "Dạng Text",
                        style: GoogleFonts.inter(
                          fontSize: 12,
                          color: AppColors.primary,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _transcriptController,
                    maxLines: 6,
                    style: GoogleFonts.inter(fontSize: 13, color: AppColors.textPrimary, height: 1.5),
                    decoration: InputDecoration(
                      hintText: "Phát âm từ vựng, đoạn văn hoặc đoạn hội thoại...\n\n(Hệ thống sẽ lưu tạm để hỗ trợ tính năng điền từ karaoke sau khi Ban quản trị kiểm duyệt và chỉnh sửa)",
                      hintStyle: GoogleFonts.inter(fontSize: 13, color: AppColors.textSecondary.withOpacity(0.5)),
                      filled: true,
                      fillColor: Colors.white,
                      contentPadding: const EdgeInsets.all(16),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide(color: AppColors.card),
                      ),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide(color: AppColors.card),
                      ),
                      focusedBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
                      ),
                    ),
                  ),
                  const SizedBox(height: 20),


                  Text(
                    "Ghi chú gửi Ban quản trị (Chỉ Admin nhìn thấy)",
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _uploaderNoteController,
                    maxLines: 3,
                    style: GoogleFonts.inter(fontSize: 13, color: AppColors.textPrimary),
                    decoration: InputDecoration(
                      hintText: "Gửi lời nhắn riêng tư tới Ban quản trị (ví dụ: yêu cầu dịch hộ, nguồn file, các lưu ý đặc biệt khi kiểm duyệt...)",
                      hintStyle: GoogleFonts.inter(fontSize: 13, color: AppColors.textSecondary.withOpacity(0.5)),
                      filled: true,
                      fillColor: Colors.white,
                      contentPadding: const EdgeInsets.all(16),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide(color: AppColors.card),
                      ),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: BorderSide(color: AppColors.card),
                      ),
                      focusedBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(12),
                        borderSide: const BorderSide(color: AppColors.primary, width: 1.5),
                      ),
                    ),
                  ),
                  const SizedBox(height: 40),


                  SizedBox(
                    width: double.infinity,
                    height: 52,
                    child: ElevatedButton(
                      onPressed: _isUploading ? null : _handleSubmit,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.primary,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(16),
                        ),
                        elevation: 0,
                      ),
                      child: Text(
                        "Gửi bài đóng góp",
                        style: GoogleFonts.inter(
                          fontSize: 16,
                          fontWeight: FontWeight.bold,
                          color: Colors.white,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(height: 32),
                ],
              ),
            ),
          ),
          if (_isUploading)
            Container(
              color: Colors.black.withOpacity(0.45),
              width: double.infinity,
              height: double.infinity,
              child: Center(
                child: Card(
                  color: Colors.white,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                  elevation: 10,
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 32, vertical: 24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const CircularProgressIndicator(
                          valueColor: AlwaysStoppedAnimation<Color>(AppColors.primary),
                        ),
                        const SizedBox(height: 20),
                        Text(
                          "Đang tải lên máy chủ...",
                          style: GoogleFonts.inter(
                            fontSize: 15,
                            fontWeight: FontWeight.bold,
                            color: AppColors.textPrimary,
                          ),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          "Vui lòng giữ kết nối internet.",
                          style: GoogleFonts.inter(
                            fontSize: 12,
                            color: AppColors.textSecondary,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildDifficultyOption(String value, String label) {
    final isSelected = _difficulty == value;
    return Expanded(
      child: GestureDetector(
        onTap: () {
          setState(() {
            _difficulty = value;
          });
        },
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 200),
          alignment: Alignment.center,
          padding: const EdgeInsets.symmetric(vertical: 12),
          decoration: BoxDecoration(
            color: isSelected ? AppColors.primary : Colors.white,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: isSelected ? AppColors.primary : AppColors.card,
              width: 1,
            ),
            boxShadow: isSelected ? [
              BoxShadow(
                color: AppColors.primary.withOpacity(0.15),
                blurRadius: 8,
                offset: const Offset(0, 4),
              )
            ] : null,
          ),
          child: Text(
            label,
            style: GoogleFonts.inter(
              fontSize: 13,
              fontWeight: FontWeight.bold,
              color: isSelected ? Colors.white : AppColors.textSecondary,
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildAudioPickerCard() {
    if (_audioFile != null) {
      return Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppColors.card, width: 1),
        ),
        child: Row(
          children: [
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppColors.primary.withOpacity(0.1),
                shape: BoxShape.circle,
              ),
              child: const Icon(Icons.audiotrack_rounded, color: AppColors.primary, size: 24),
            ),
            const SizedBox(width: 16),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    _audioFileName,
                    style: GoogleFonts.inter(
                      fontSize: 14,
                      fontWeight: FontWeight.bold,
                      color: AppColors.textPrimary,
                    ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  const SizedBox(height: 4),
                  Text(
                    _audioFileSize,
                    style: GoogleFonts.inter(
                      fontSize: 12,
                      color: AppColors.textSecondary,
                    ),
                  ),
                ],
              ),
            ),
            IconButton(
              onPressed: () {
                setState(() {
                  _audioFile = null;
                  _audioFileName = '';
                  _audioFileSize = '';
                });
              },
              icon: const Icon(Icons.delete_outline_rounded, color: Colors.redAccent),
            )
          ],
        ),
      );
    }

    return GestureDetector(
      onTap: _pickAudioFile,
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.symmetric(vertical: 24),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: AppColors.card,
            width: 1.5,
            style: BorderStyle.solid,
          ),
        ),
        child: Column(
          children: [
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppColors.background,
                shape: BoxShape.circle,
              ),
              child: const Icon(Icons.cloud_upload_outlined, color: AppColors.primary, size: 28),
            ),
            const SizedBox(height: 12),
            Text(
              "Chọn file âm thanh",
              style: GoogleFonts.inter(
                fontSize: 14,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              "Hỗ trợ các định dạng .mp3, .wav, .m4a",
              style: GoogleFonts.inter(
                fontSize: 11,
                color: AppColors.textSecondary,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildThumbnailPickerCard() {
    if (_thumbnailFile != null) {
      return Container(
        height: 160,
        width: double.infinity,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(16),
          image: DecorationImage(
            image: FileImage(_thumbnailFile!),
            fit: BoxFit.cover,
          ),
        ),
        child: Stack(
          children: [
            Container(
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(16),
                color: Colors.black.withOpacity(0.35),
              ),
            ),
            Align(
              alignment: Alignment.center,
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  ElevatedButton.icon(
                    onPressed: _pickThumbnail,
                    icon: const Icon(Icons.sync_rounded, size: 18),
                    label: Text(
                      "Thay đổi",
                      style: GoogleFonts.inter(fontWeight: FontWeight.bold),
                    ),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: Colors.white,
                      foregroundColor: AppColors.textPrimary,
                      elevation: 0,
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                    ),
                  ),
                  const SizedBox(width: 12),
                  ElevatedButton.icon(
                    onPressed: () {
                      setState(() {
                        _thumbnailFile = null;
                      });
                    },
                    icon: const Icon(Icons.delete_outline_rounded, size: 18, color: Colors.white),
                    label: Text(
                      "Xóa",
                      style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: Colors.white),
                    ),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: Colors.redAccent,
                      foregroundColor: Colors.white,
                      elevation: 0,
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                    ),
                  ),
                ],
              ),
            )
          ],
        ),
      );
    }

    return GestureDetector(
      onTap: _pickThumbnail,
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.symmetric(vertical: 20),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: AppColors.card,
            width: 1.5,
          ),
        ),
        child: Column(
          children: [
            const Icon(Icons.image_outlined, color: AppColors.textSecondary, size: 28),
            const SizedBox(height: 8),
            Text(
              "Chọn ảnh bài nghe",
              style: GoogleFonts.inter(
                fontSize: 13,
                fontWeight: FontWeight.w600,
                color: AppColors.textSecondary,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

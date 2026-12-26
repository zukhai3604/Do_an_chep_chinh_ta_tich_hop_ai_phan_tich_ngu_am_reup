import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../widgets/custom_button.dart';
import '../../utils/notification_helper.dart';
import '../../data/models/audio_model.dart';
import '../../viewmodels/dictation_viewmodel.dart';
import '../dictation/dictation_screen.dart';

class ListeningScreen extends StatelessWidget {
  const ListeningScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final playbackVM = Provider.of<PlaybackViewModel>(context);
    final audio = playbackVM.selectedAudio;

    if (audio == null) return const Scaffold();

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back, color: AppColors.textPrimary),
          onPressed: () => Navigator.pop(context),
        ),
        title: Text(
          "Chi tiết bài nghe",
          style: GoogleFonts.inter(color: AppColors.textPrimary, fontWeight: FontWeight.bold),
        ),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(24.0),
        child: Column(
          children: [
            Container(
              width: double.infinity,
              height: 240,
              decoration: BoxDecoration(
                color: AppColors.card,
                borderRadius: BorderRadius.circular(32),
              ),
              child: const Icon(Icons.music_note, size: 80, color: AppColors.primary),
            ),
            const SizedBox(height: 32),
            Text(
              audio.title,
              textAlign: TextAlign.center,
              style: GoogleFonts.inter(
                fontSize: 24,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              audio.category,
              style: GoogleFonts.inter(
                fontSize: 16,
                fontWeight: FontWeight.w600,
                color: AppColors.accent,
              ),
            ),
            const SizedBox(height: 24),
            Text(
              audio.description,
              textAlign: TextAlign.center,
              style: GoogleFonts.inter(
                fontSize: 16,
                color: AppColors.textSecondary,
                height: 1.5,
              ),
            ),
            const SizedBox(height: 48),
            if (audio.tokens.isEmpty) ...[
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                decoration: BoxDecoration(
                  color: Colors.amber.withOpacity(0.1),
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(color: Colors.amber.withOpacity(0.3)),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.lock_outline, color: Colors.amber),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        "Bài học chưa được phát hành",
                        style: GoogleFonts.inter(
                          fontSize: 14,
                          fontWeight: FontWeight.bold,
                          color: Colors.amber[800],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 20),
            ],
            CustomButton(
              text: audio.tokens.isEmpty ? "Đã khóa" : "Nghe chép chính tả",
              color: audio.tokens.isEmpty ? Colors.grey[400] : AppColors.primary,
              onPressed: audio.tokens.isEmpty
                  ? () {
                      NotificationHelper.showWarning(context, 'Bài học chưa được phát hành');
                    }
                  : () {
                      _showModeSelection(context, audio);
                    },
            ),
            const SizedBox(height: 16),
            CustomButton(
              text: "Nghe thụ động",
              color: Colors.white,
              textColor: AppColors.primary,
              onPressed: () {

              },
            ),
          ],
        ),
      ),
    );
  }

  void _showModeSelection(BuildContext context, AudioModel audio) {
    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (context) => Container(
        padding: const EdgeInsets.all(24),
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              "Chọn chế độ luyện tập",
              style: GoogleFonts.inter(
                fontSize: 18,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 24),
            ListTile(
              leading: const Icon(Icons.lightbulb_outline, color: AppColors.accent),
              title: const Text("Có gợi ý"),
              subtitle: const Text("Hiển thị số ký tự của từ"),
              onTap: () {
                Navigator.pop(context);
                context.read<DictationViewModel>().initExercise(audio, true);
                Navigator.push(
                  context,
                  MaterialPageRoute(builder: (context) => const DictationScreen()),
                );
              },
            ),
            const Divider(),
            ListTile(
              leading: const Icon(Icons.edit_note, color: AppColors.primary),
              title: const Text("Không gợi ý"),
              subtitle: const Text("Tự chép hoàn toàn"),
              onTap: () {
                Navigator.pop(context);
                context.read<DictationViewModel>().initExercise(audio, false);
                Navigator.push(
                  context,
                  MaterialPageRoute(builder: (context) => const DictationScreen()),
                );
              },
            ),
            const SizedBox(height: 24),
          ],
        ),
      ),
    );
  }
}

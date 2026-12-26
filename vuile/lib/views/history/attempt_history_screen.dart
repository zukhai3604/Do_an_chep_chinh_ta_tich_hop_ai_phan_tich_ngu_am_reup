import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/cloze_level.dart';
import '../../viewmodels/audio_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/library_viewmodel.dart';
import '../../viewmodels/dictation_viewmodel.dart';
import '../../widgets/app_subpage_scaffold.dart';
import '../../utils/notification_helper.dart';
import '../result/result_screen.dart';

class AttemptHistoryScreen extends StatefulWidget {
  const AttemptHistoryScreen({super.key});

  @override
  State<AttemptHistoryScreen> createState() => _AttemptHistoryScreenState();
}

class _AttemptHistoryScreenState extends State<AttemptHistoryScreen> {
  List<Map<String, dynamic>> _attempts = [];
  bool _isLoading = true;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadAttempts());
  }

  Future<void> _loadAttempts() async {
    setState(() => _isLoading = true);
    final attempts = await context.read<AudioViewModel>().fetchUserAttempts();
    if (!mounted) return;
    setState(() {
      _attempts = attempts;
      _isLoading = false;
    });
  }

  String _audioTitle(Map<String, dynamic> attempt) {
    final exercise = attempt['exercise'];
    if (exercise is Map) {
      final audio = exercise['audio'];
      if (audio is Map && audio['title'] != null) {
        return audio['title'].toString();
      }
      if (exercise['title'] != null) {
        return exercise['title'].toString();
      }
    }
    return 'Bài nghe';
  }

  String? _audioId(Map<String, dynamic> attempt) {
    final exercise = attempt['exercise'];
    if (exercise is! Map) return null;
    final audio = exercise['audio'];
    if (audio is Map && audio['id'] != null) {
      return audio['id'].toString();
    }
    if (exercise['audio_id'] != null) {
      return exercise['audio_id'].toString();
    }
    return null;
  }

  String _formatDate(String? raw) {
    if (raw == null || raw.isEmpty) return '';
    try {
      return DateFormat('dd/MM/yyyy HH:mm').format(DateTime.parse(raw).toLocal());
    } catch (_) {
      return raw;
    }
  }

  Future<void> _openAttempt(Map<String, dynamic> attempt) async {
    final attemptId = attempt['id']?.toString() ?? '';
    final audioId = _audioId(attempt);
    if (attemptId.isEmpty || audioId == null) return;

    final audioVM = context.read<AudioViewModel>();
    final dictationVM = context.read<DictationViewModel>();

    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (_) => const Center(child: CircularProgressIndicator(color: AppColors.primary)),
    );

    final audio = await context.read<LibraryViewModel>().fetchAudioDetails(audioId);
    if (!mounted) return;
    Navigator.pop(context);

    if (audio == null || audio.tokens.isEmpty) {
      NotificationHelper.showError(context, 'Không thể tải nội dung bài học để xem kết quả.');
      return;
    }

    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (_) => const Center(child: CircularProgressIndicator(color: AppColors.primary)),
    );

    context.read<PlaybackViewModel>().selectAudio(audio);
    final success = await dictationVM.loadAttemptForReview(attemptId, audio);
    if (!mounted) return;
    Navigator.pop(context);

    if (!success) {
      NotificationHelper.showError(
        context,
        dictationVM.errorMessage ?? 'Không thể tải kết quả lượt làm bài.',
      );
      return;
    }

    Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => const ResultScreen(isHistoryReview: true)),
    );
  }

  @override
  Widget build(BuildContext context) {
    return AppSubpageScaffold(
      title: 'Lịch sử làm bài',
      padding: EdgeInsets.zero,
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_isLoading) {
      return const Center(child: CircularProgressIndicator(color: AppColors.primary));
    }

    if (_attempts.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 32),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(Icons.assignment_outlined, size: 80, color: Colors.grey.withValues(alpha: 0.6)),
              const SizedBox(height: 24),
              Text(
                'Chưa có lượt làm bài nào',
                style: GoogleFonts.inter(
                  fontSize: 18,
                  fontWeight: FontWeight.bold,
                  color: AppColors.textPrimary,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                'Hãy thử làm bài chép chính tả để lưu lịch sử nhé!',
                textAlign: TextAlign.center,
                style: GoogleFonts.inter(fontSize: 14, color: AppColors.textSecondary),
              ),
            ],
          ),
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _loadAttempts,
      color: AppColors.primary,
      child: ListView.separated(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        itemCount: _attempts.length,
        separatorBuilder: (context, index) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          final attempt = _attempts[index];
          final accuracy = (attempt['accuracy_score'] ?? 0).toDouble();
          final completedAt = attempt['completed_at']?.toString();
          final correct = attempt['correct_words'] ?? 0;
          final total = attempt['total_words'] ?? 0;
          final level = ClozeLevel.label(attempt['level']?.toString());

          return Card(
            elevation: 0.5,
            color: Colors.white,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            child: InkWell(
              onTap: () => _openAttempt(attempt),
              borderRadius: BorderRadius.circular(16),
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Row(
                  children: [
                    Container(
                      width: 48,
                      height: 48,
                      decoration: BoxDecoration(
                        color: AppColors.primary.withValues(alpha: 0.1),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Center(
                        child: Text(
                          '${accuracy.round()}%',
                          style: GoogleFonts.inter(
                            fontSize: 13,
                            fontWeight: FontWeight.bold,
                            color: AppColors.primary,
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            _audioTitle(attempt),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: GoogleFonts.inter(
                              fontWeight: FontWeight.w600,
                              color: AppColors.textPrimary,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            '$correct/$total từ đúng · $level',
                            style: GoogleFonts.inter(fontSize: 13, color: AppColors.textSecondary),
                          ),
                          if (completedAt != null && completedAt.isNotEmpty) ...[
                            const SizedBox(height: 2),
                            Text(
                              _formatDate(completedAt),
                              style: GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary),
                            ),
                          ],
                        ],
                      ),
                    ),
                    const Icon(Icons.chevron_right, color: AppColors.textSecondary),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}

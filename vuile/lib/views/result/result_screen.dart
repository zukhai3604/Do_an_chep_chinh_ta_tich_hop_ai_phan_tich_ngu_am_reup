import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/cloze_level.dart';
import '../../utils/notification_helper.dart';
import '../../viewmodels/dictation_viewmodel.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/comment_viewmodel.dart';
import '../../widgets/custom_button.dart';
import '../../data/models/audio_model.dart';
import 'ai_coach_section.dart';

class ResultScreen extends StatefulWidget {
  final bool isHistoryReview;

  const ResultScreen({
    super.key,
    this.isHistoryReview = false,
  });

  @override
  State<ResultScreen> createState() => _ResultScreenState();
}

class _ResultScreenState extends State<ResultScreen> {
  bool _isSubmitting = false;
  String? _submittedText;
  bool _isScriptExpanded = false;

  static const List<String> _quickFeedbacks = [
    "Nghe được ý chính nhưng hay sai chi tiết",
    "Tốc độ nói nhanh, khó gõ kịp",
    "Nhiều chỗ nối âm, khó tách từ",
    "Từ vựng khó / học thuật nhiều",
    "Hay mất đuôi -s, -ed khi nghe",
    "Level vừa sức với mình",
    "Muốn làm lại bài này",
    "Muốn thêm bài chép chính tả cùng chủ đề",
  ];

  @override
  Widget build(BuildContext context) {
    final dictationVM = Provider.of<DictationViewModel>(context);
    final playbackVM = Provider.of<PlaybackViewModel>(context);
    final audio = playbackVM.selectedAudio;

    int correctCount = 0;
    int incorrectCount = 0;
    int missingCount = 0;
    int totalBlanks = 0;

    if (audio != null) {
      final comparisonTokens = getComparisonTokens(audio, dictationVM);
      correctCount = comparisonTokens.where((t) => t.isBlank && t.status == 'correct').length;
      incorrectCount = comparisonTokens.where((t) => t.isBlank && t.status == 'incorrect').length;
      missingCount = comparisonTokens.where((t) => t.isBlank && t.status == 'missing').length;
      totalBlanks = comparisonTokens.where((t) => t.isBlank).length;
    }

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        centerTitle: true,
        title: Text(
          "Kết quả",
          style: GoogleFonts.inter(color: AppColors.textPrimary, fontWeight: FontWeight.bold),
        ),
        leading: IconButton(
          icon: const Icon(Icons.close, color: AppColors.textPrimary),
          onPressed: () => Navigator.pop(context),
        ),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(24.0),
        child: Column(
          children: [
            if (audio != null) ...[
              _buildResultsBanner(dictationVM, correctCount, incorrectCount, missingCount, totalBlanks),
              const SizedBox(height: 24),
            ],
            if (!widget.isHistoryReview && dictationVM.attemptId != null) ...[
              const SizedBox(height: 32),
              AiCoachSection(attemptId: dictationVM.attemptId!),
            ],
            const SizedBox(height: 32),
            _buildDetailedScriptReview(dictationVM, audio),
            if (!widget.isHistoryReview) ...[
              const SizedBox(height: 32),
              _buildQuickFeedbackSection(context, playbackVM.selectedAudio?.id),
            ],
            const SizedBox(height: 32),
            CustomButton(
              text: widget.isHistoryReview ? "Quay lại" : "Luyện tập bài khác",
              onPressed: () => Navigator.pop(context),
            ),
            const SizedBox(height: 48),
          ],
        ),
      ),
    );
  }

  Widget _buildResultsBanner(
    DictationViewModel vm,
    int correctCount,
    int incorrectCount,
    int missingCount,
    int totalBlanks,
  ) {
    final points = vm.pointsAwarded;
    final hasPoints = points != null && points > 0;

    return Column(
      children: [
        if (hasPoints) ...[

          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 20),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                colors: [
                  AppColors.primary,
                  AppColors.primary.withOpacity(0.85),
                ],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(28),
              boxShadow: [
                BoxShadow(
                  color: AppColors.primary.withOpacity(0.18),
                  blurRadius: 16,
                  offset: const Offset(0, 8),
                ),
              ],
            ),
            child: Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: Colors.white.withOpacity(0.14),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(Icons.emoji_events_rounded, color: Colors.amber, size: 28),
                ),
                const SizedBox(width: 16),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Nhận Vuile Point',
                        style: GoogleFonts.inter(
                          color: Colors.white.withOpacity(0.85),
                          fontSize: 13,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        '+$points VP',
                        style: GoogleFonts.inter(
                          color: Colors.white,
                          fontSize: 28,
                          fontWeight: FontWeight.bold,
                          height: 1.1,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
        ],


        Container(
          width: double.infinity,
          padding: const EdgeInsets.symmetric(vertical: 24),
          decoration: BoxDecoration(
            color: AppColors.primary,
            borderRadius: BorderRadius.circular(28),
            boxShadow: [
              BoxShadow(
                color: AppColors.primary.withOpacity(0.15),
                blurRadius: 16,
                offset: const Offset(0, 8),
              ),
            ],
          ),
          child: Row(
            children: [

              Expanded(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      'Số từ đúng',
                      style: GoogleFonts.inter(
                        color: Colors.white.withOpacity(0.6),
                        fontSize: 14,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      '$correctCount / $totalBlanks',
                      style: GoogleFonts.inter(
                        color: Colors.white,
                        fontSize: 28,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                  ],
                ),
              ),


              Container(
                width: 1,
                height: 48,
                color: Colors.white.withOpacity(0.15),
              ),


              Expanded(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      'Độ chính xác',
                      style: GoogleFonts.inter(
                        color: Colors.white.withOpacity(0.6),
                        fontSize: 14,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      '${vm.accuracy.toStringAsFixed(1)}%',
                      style: GoogleFonts.inter(
                        color: Colors.white,
                        fontSize: 28,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildDetailedScriptReview(DictationViewModel dictationVM, AudioModel? audio) {
    if (audio == null) return const SizedBox.shrink();

    final comparisonTokens = getComparisonTokens(audio, dictationVM);
    final correctCount = comparisonTokens.where((t) => t.isBlank && t.status == 'correct').length;
    final incorrectCount = comparisonTokens.where((t) => t.isBlank && t.status == 'incorrect').length;
    final missingCount = comparisonTokens.where((t) => t.isBlank && t.status == 'missing').length;

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        color: AppColors.card,
        borderRadius: BorderRadius.circular(32),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.02), blurRadius: 10)],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            "Xem bài làm chi tiết",
            style: GoogleFonts.inter(
              fontSize: 16,
              fontWeight: FontWeight.bold,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            "So sánh bài làm thực tế của bạn với script mẫu gốc để nhận ra các lỗi sai hoặc từ còn thiếu.",
            style: GoogleFonts.inter(
              fontSize: 13,
              color: AppColors.textSecondary,
              height: 1.4,
            ),
          ),
          const SizedBox(height: 20),

          Center(
            child: ElevatedButton.icon(
              onPressed: () {
                setState(() {
                  _isScriptExpanded = !_isScriptExpanded;
                });
              },
              icon: Icon(
                _isScriptExpanded ? Icons.keyboard_arrow_up : Icons.keyboard_arrow_down,
                color: Colors.white,
                size: 20,
              ),
              label: Text(
                _isScriptExpanded ? "Thu gọn bài làm" : "Xem script đối chiếu",
                style: GoogleFonts.inter(
                  fontWeight: FontWeight.bold,
                  color: Colors.white,
                  fontSize: 14,
                ),
              ),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.primary,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(24),
                ),
                padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
                elevation: 2,
              ),
            ),
          ),

          if (_isScriptExpanded) ...[
            const SizedBox(height: 24),
            _buildSummaryPanel(correctCount, incorrectCount, missingCount),
            const SizedBox(height: 24),

            Text(
              "Script đối chiếu chi tiết:",
              style: GoogleFonts.inter(
                fontSize: 14,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 12),

            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: Colors.white.withOpacity(0.6),
                borderRadius: BorderRadius.circular(20),
                border: Border.all(color: AppColors.accent.withOpacity(0.2)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: buildScriptLines(audio, comparisonTokens),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildSummaryPanel(int correct, int incorrect, int missing) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 8),
      decoration: BoxDecoration(
        color: AppColors.background,
        borderRadius: BorderRadius.circular(24),
        border: Border.all(color: AppColors.accent.withOpacity(0.2)),
      ),
      child: Row(
        children: [
          Expanded(child: _buildSummaryItem("đúng", correct, Colors.green[800]!, "✓")),
          Container(width: 1, height: 24, color: AppColors.accent.withOpacity(0.3)),
          Expanded(child: _buildSummaryItem("sai", incorrect, Colors.red[800]!, "✗")),
          Container(width: 1, height: 24, color: AppColors.accent.withOpacity(0.3)),
          Expanded(child: _buildSummaryItem("thiếu", missing, Colors.orange[800]!, "⚠")),
        ],
      ),
    );
  }

  Widget _buildSummaryItem(String label, int count, Color color, String icon) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Text(
              icon,
              style: GoogleFonts.inter(
                color: color,
                fontSize: 16,
                fontWeight: FontWeight.bold,
              ),
            ),
            const SizedBox(width: 4),
            Text(
              "$count",
              style: GoogleFonts.inter(
                color: color,
                fontSize: 16,
                fontWeight: FontWeight.bold,
              ),
            ),
          ],
        ),
        const SizedBox(height: 2),
        Text(
          "từ $label",
          style: GoogleFonts.inter(
            color: AppColors.textSecondary,
            fontSize: 12,
          ),
          textAlign: TextAlign.center,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      ],
    );
  }

  List<Widget> buildScriptLines(AudioModel audio, List<ComparisonToken> comparisonTokens) {
    List<Widget> lineWidgets = [];

    if (audio.lines.isNotEmpty) {
      int tokenPointer = 0;
      for (var line in audio.lines) {
        if (tokenPointer >= comparisonTokens.length) break;

        final lineWords = line.text.trim().split(RegExp(r'\s+'));
        final wordCount = lineWords.isEmpty ? 1 : lineWords.length;

        final end = (tokenPointer + wordCount) > comparisonTokens.length
            ? comparisonTokens.length
            : (tokenPointer + wordCount);

        final lineTokens = comparisonTokens.sublist(tokenPointer, end);
        tokenPointer = end;

        if (lineTokens.isEmpty) continue;

        lineWidgets.add(
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8.0),
            child: Wrap(
              spacing: 6,
              runSpacing: 10,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: lineTokens.map((t) => _buildTokenWidget(t)).toList(),
            ),
          ),
        );
      }


      if (tokenPointer < comparisonTokens.length) {
        final remainingTokens = comparisonTokens.sublist(tokenPointer);
        lineWidgets.add(
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8.0),
            child: Wrap(
              spacing: 6,
              runSpacing: 10,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: remainingTokens.map((t) => _buildTokenWidget(t)).toList(),
            ),
          ),
        );
      }
    } else {
      const chunkSize = 15;
      for (int i = 0; i < comparisonTokens.length; i += chunkSize) {
        final chunk = comparisonTokens.sublist(
          i,
          i + chunkSize > comparisonTokens.length ? comparisonTokens.length : i + chunkSize,
        );
        lineWidgets.add(
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8.0),
            child: Wrap(
              spacing: 6,
              runSpacing: 10,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: chunk.map((t) => _buildTokenWidget(t)).toList(),
            ),
          ),
        );
      }
    }

    return lineWidgets;
  }

  Widget _buildTokenWidget(ComparisonToken t) {
    if (!t.isBlank) {
      return Text(
        t.token.original,
        style: GoogleFonts.inter(
          fontSize: 14,
          color: AppColors.textPrimary,
          height: 1.5,
        ),
      );
    }

    switch (t.status) {
      case 'correct':
        return Container(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
          decoration: BoxDecoration(
            color: Colors.green.withOpacity(0.08),
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: Colors.green.withOpacity(0.4), width: 1.5),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.check_circle_outline, size: 13, color: Colors.green),
              const SizedBox(width: 4),
              Text(
                t.userAnswer,
                style: GoogleFonts.inter(
                  color: Colors.green[800],
                  fontSize: 13,
                  fontWeight: FontWeight.bold,
                ),
              ),
            ],
          ),
        );
      case 'incorrect':
        return Container(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
          decoration: BoxDecoration(
            color: Colors.red.withOpacity(0.08),
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: Colors.red.withOpacity(0.4), width: 1.5),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                t.userAnswer,
                style: GoogleFonts.inter(
                  color: Colors.red[800],
                  fontSize: 13,
                  decoration: TextDecoration.lineThrough,
                ),
              ),
              const SizedBox(width: 4),
              const Icon(Icons.highlight_off, size: 13, color: Colors.red),
              const SizedBox(width: 4),
              const Icon(Icons.arrow_forward_rounded, size: 12, color: Colors.red),
              const SizedBox(width: 4),
              Text(
                t.correctWord,
                style: GoogleFonts.inter(
                  color: Colors.green[800],
                  fontSize: 13,
                  fontWeight: FontWeight.bold,
                ),
              ),
            ],
          ),
        );
      case 'missing':
      default:
        return Container(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
          decoration: BoxDecoration(
            color: Colors.amber.withOpacity(0.08),
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: Colors.amber.withOpacity(0.4), width: 1.5),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.error_outline_rounded, size: 13, color: Colors.orange),
              const SizedBox(width: 4),
              Text(
                "thiếu",
                style: GoogleFonts.inter(
                  color: Colors.orange[800],
                  fontSize: 12,
                  fontStyle: FontStyle.italic,
                ),
              ),
              const SizedBox(width: 4),
              const Icon(Icons.arrow_forward_rounded, size: 12, color: Colors.orange),
              const SizedBox(width: 4),
              Text(
                t.correctWord,
                style: GoogleFonts.inter(
                  color: Colors.green[800],
                  fontSize: 13,
                  fontWeight: FontWeight.bold,
                ),
              ),
            ],
          ),
        );
    }
  }

  List<ComparisonToken> getComparisonTokens(AudioModel audio, DictationViewModel vm) {
    final activeLevelKey = vm.isEasyMode ? ClozeLevel.easy : ClozeLevel.hard;
    final List<int> activeBlankIndexes = audio.blankIndexesForLevel(activeLevelKey);
    final List<int> sortedBlankIndexes = List<int>.from(activeBlankIndexes)..sort();

    List<ComparisonToken> list = [];
    for (int i = 0; i < audio.tokens.length; i++) {
      final token = audio.tokens[i];
      final isBlank = activeBlankIndexes.contains(i);

      if (isBlank) {
        final blankIndexInSorted = sortedBlankIndexes.indexOf(i);
        final userAnswer = (vm.userBlanks[i] ?? '').trim();
        final correctWord = token.answerCore.isNotEmpty ? token.answerCore : token.original;

        String status;
        if (userAnswer.isEmpty) {
          status = 'missing';
        } else {
          final bool isWrong = vm.wrongIndexes.contains(blankIndexInSorted);
          status = isWrong ? 'incorrect' : 'correct';
        }

        list.add(ComparisonToken(
          tokenIndex: i,
          token: token,
          isBlank: true,
          status: status,
          userAnswer: userAnswer,
          correctWord: correctWord,
        ));
      } else {
        list.add(ComparisonToken(
          tokenIndex: i,
          token: token,
          isBlank: false,
          status: 'normal',
          userAnswer: '',
          correctWord: token.original,
        ));
      }
    }
    return list;
  }

  Widget _buildQuickFeedbackSection(BuildContext context, String? audioId) {
    if (audioId == null) return const SizedBox.shrink();

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        color: AppColors.card,
        borderRadius: BorderRadius.circular(32),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.02), blurRadius: 10)],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            "Phản hồi nhanh bài chép chính tả",
            style: GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.bold, color: AppColors.textPrimary),
          ),
          const SizedBox(height: 6),
          Text(
            "Chọn cảm nhận sau khi làm bài — giúp mình biết bài này phù hợp level của bạn thế nào.",
            style: GoogleFonts.inter(fontSize: 13, color: AppColors.textSecondary, height: 1.4),
          ),
          const SizedBox(height: 20),
          if (_isSubmitting)
            const Center(
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: 20.0),
                child: CircularProgressIndicator(color: AppColors.primary),
              ),
            )
          else
            Wrap(
              spacing: 10,
              runSpacing: 12,
              children: _quickFeedbacks.map((feedback) {
                final isSelected = _submittedText == feedback;
                return GestureDetector(
                  onTap: _submittedText != null
                      ? null
                      : () async {
                          setState(() => _isSubmitting = true);
                          final success = await context.read<CommentViewModel>().addComment(audioId, feedback);
                          if (mounted) {
                            setState(() {
                              _isSubmitting = false;
                              if (success) {
                                _submittedText = feedback;
                              }
                            });
                            if (success) {
                              NotificationHelper.showSuccess(context, "Đã gửi đánh giá của bạn — cảm ơn bạn nhé!");
                            } else {
                              NotificationHelper.showError(context, "Không gửi được đánh giá. Vui lòng thử lại.");
                            }
                          }
                        },
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 200),
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                    decoration: BoxDecoration(
                      color: isSelected
                          ? AppColors.primary
                          : AppColors.background,
                      borderRadius: BorderRadius.circular(30),
                      border: Border.all(
                        color: isSelected ? AppColors.primary : AppColors.accent.withOpacity(0.3),
                        width: 1.5,
                      ),
                      boxShadow: isSelected ? [
                        BoxShadow(
                          color: AppColors.primary.withOpacity(0.3),
                          blurRadius: 8,
                          offset: const Offset(0, 4),
                        )
                      ] : null,
                    ),
                    child: Text(
                      feedback,
                      style: GoogleFonts.inter(
                        fontSize: 13,
                        fontWeight: isSelected ? FontWeight.bold : FontWeight.w500,
                        color: isSelected ? Colors.white : AppColors.textPrimary,
                      ),
                    ),
                  ),
                );
              }).toList(),
            ),
        ],
      ),
    );
  }
}

class ComparisonToken {
  final int tokenIndex;
  final TokenModel token;
  final bool isBlank;
  final String status;
  final String userAnswer;
  final String correctWord;

  ComparisonToken({
    required this.tokenIndex,
    required this.token,
    required this.isBlank,
    required this.status,
    required this.userAnswer,
    required this.correctWord,
  });
}

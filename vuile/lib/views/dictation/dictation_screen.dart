import 'dart:async' show unawaited;

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/cloze_level.dart';
import '../../utils/notification_helper.dart';
import '../../viewmodels/playback_viewmodel.dart';
import '../../viewmodels/auth_viewmodel.dart';
import '../../viewmodels/dictation_viewmodel.dart';
import '../../widgets/custom_button.dart';
import '../result/result_screen.dart';
import '../../data/models/audio_model.dart';
import '../../services/api_service.dart';
import '../../utils/test_error_mode.dart';

class DictationScreen extends StatefulWidget {
  const DictationScreen({super.key});

  @override
  State<DictationScreen> createState() => _DictationScreenState();
}

class _DictationScreenState extends State<DictationScreen> {
 
  static const bool _showAiCoachTestTool = true;

  double _testCorrectRatio = 0.4;
  TestErrorMode _testErrorMode = TestErrorMode.mixed;
  final ScrollController _scrollController = ScrollController();
  late final PlaybackViewModel _playbackVM;

  @override
  void dispose() {
    _playbackVM.setDictationMode(false);
    _scrollController.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _playbackVM = context.read<PlaybackViewModel>();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _playbackVM.setDictationMode(true);
    });
  }

  Future<bool> _showExitConfirmationDialog(BuildContext context) async {
    final confirmed = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => AlertDialog(
        backgroundColor: AppColors.background,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(32)),
        title: Row(
          children: [
            const Icon(Icons.warning_amber_rounded, color: Colors.orange, size: 28),
            const SizedBox(width: 12),
            Text(
              'Rời khỏi bài học?',
              style: GoogleFonts.inter(
                fontWeight: FontWeight.bold,
                color: AppColors.primary,
                fontSize: 20,
              ),
            ),
          ],
        ),
        content: Text(
          'Tiến trình làm bài hiện tại của bạn sẽ được lưu nháp lại trên hệ thống. Bạn có chắc chắn muốn rời đi?',
          style: GoogleFonts.inter(
            color: AppColors.textSecondary,
            fontSize: 14,
            height: 1.5,
          ),
        ),
        actionsPadding: const EdgeInsets.only(right: 16, bottom: 16),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text(
              'Tiếp tục học',
              style: GoogleFonts.inter(
                color: AppColors.textSecondary,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          ElevatedButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.primary,
              foregroundColor: Colors.white,
              elevation: 0,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(12),
              ),
            ),
            child: Text(
              'Rời đi',
              style: GoogleFonts.inter(
                fontWeight: FontWeight.bold,
              ),
            ),
          ),
        ],
      ),
    );
    return confirmed ?? false;
  }

  @override
  Widget build(BuildContext context) {
    final playbackVM = Provider.of<PlaybackViewModel>(context);
    final dictationVM = Provider.of<DictationViewModel>(context);
    final audio = playbackVM.selectedAudio;

    if (audio == null) {
      return Scaffold(
        backgroundColor: AppColors.background,
        appBar: AppBar(
          backgroundColor: Colors.transparent,
          elevation: 0,
          iconTheme: const IconThemeData(color: AppColors.textPrimary),
        ),
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(32),
            child: Text(
              'Không tìm thấy bài nghe. Vui lòng quay lại và chọn bài khác.',
              textAlign: TextAlign.center,
              style: GoogleFonts.inter(color: AppColors.textSecondary, fontSize: 16),
            ),
          ),
        ),
      );
    }

    return PopScope(
      canPop: false,
      onPopInvoked: (didPop) async {
        if (didPop) return;
        
        final shouldExit = await _showExitConfirmationDialog(context);
        if (shouldExit && context.mounted) {
          playbackVM.setDictationMode(false);
          await dictationVM.saveProgressToServer(audio.id);
          dictationVM.reset();
          if (context.mounted) {
            Navigator.of(context).pop();
          }
        }
      },
      child: Scaffold(
        resizeToAvoidBottomInset: true,
        backgroundColor: AppColors.background,
        appBar: AppBar(
          backgroundColor: Colors.transparent,
          elevation: 0,
          leading: IconButton(
            icon: const Icon(Icons.close, color: AppColors.textPrimary),
            onPressed: () async {
              final shouldExit = await _showExitConfirmationDialog(context);
              if (shouldExit && mounted) {
                playbackVM.setDictationMode(false);
                await dictationVM.saveProgressToServer(audio.id);
                dictationVM.reset();
                if (mounted) Navigator.of(context).pop();
              }
            },
          ),
          title: Text(
            "Chép chính tả",
            style: GoogleFonts.inter(color: AppColors.textPrimary, fontWeight: FontWeight.bold, fontSize: 16),
          ),
          actions: [
            Padding(
              padding: const EdgeInsets.only(right: 16),
              child: TextButton(
                onPressed: dictationVM.isLoading
                    ? null
                    : () async {
                  final success = await dictationVM.submitToServer(audio.id);
                  if (!mounted) return;

                  if (success) {
                    playbackVM.setDictationMode(false);

                    await Navigator.pushReplacement(
                      context,
                      MaterialPageRoute(builder: (context) => const ResultScreen()),
                    );
                    if (!mounted) return;
                    unawaited(context.read<AuthViewModel>().fetchProfile());
                  } else {
                    NotificationHelper.showError(
                      context,
                      dictationVM.errorMessage ?? 'Có lỗi xảy ra khi nộp bài',
                    );
                  }
                },
                style: TextButton.styleFrom(
                  backgroundColor: AppColors.accent,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                ),
                child: Text("Nộp bài", style: GoogleFonts.inter(fontWeight: FontWeight.bold)),
              ),
            ),
          ],
        ),
        body: dictationVM.isLoading
            ? const Center(child: CircularProgressIndicator(color: AppColors.primary))
            : Column(
                children: [
                  if (dictationVM.progressError != null)
                    MaterialBanner(
                      content: Text(
                        'Không đồng bộ được tiến độ: ${dictationVM.progressError}',
                        style: GoogleFonts.inter(fontSize: 13),
                      ),
                      leading: const Icon(Icons.cloud_off, color: AppColors.error),
                      backgroundColor: AppColors.error.withOpacity(0.08),
                      actions: [
                        TextButton(
                          onPressed: () => dictationVM.loadProgressFromServer(audio.id),
                          child: Text('Thử lại', style: GoogleFonts.inter(color: AppColors.primary)),
                        ),
                      ],
                    ),
                  Expanded(
                    child: SingleChildScrollView(
                      controller: _scrollController,
                      padding: EdgeInsets.fromLTRB(
                        24,
                        24,
                        24,
                        24 + MediaQuery.viewInsetsOf(context).bottom,
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            "Nghe và điền vào ô trống.",
                            style: GoogleFonts.inter(fontSize: 13, color: AppColors.textSecondary, fontStyle: FontStyle.italic),
                          ),
                          const SizedBox(height: 16),

                          if (kDebugMode && _showAiCoachTestTool) ...[
                            _buildTestFillPanel(audio, dictationVM),
                            const SizedBox(height: 16),
                          ],

                          Container(
                            width: double.infinity,
                            padding: const EdgeInsets.all(24),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(32),
                              boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.02), blurRadius: 10)],
                            ),
                            child: Wrap(
                              spacing: 6,
                              runSpacing: 12,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: _buildDictationContent(
                                audio,
                                dictationVM,
                                playbackVM,
                                _scrollController,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
        bottomNavigationBar: SafeArea(
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 16.0, vertical: 12.0),
            decoration: BoxDecoration(
              color: Colors.white,
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(0.05),
                  blurRadius: 10,
                  offset: const Offset(0, -4),
                )
              ],
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [

                Row(
                  children: [
                    Text(
                      playbackVM.currentTimeFormatted,
                      style: GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary, fontWeight: FontWeight.bold),
                    ),
                    Expanded(
                      child: SliderTheme(
                        data: SliderTheme.of(context).copyWith(
                          trackHeight: 4,
                          thumbShape: const RoundSliderThumbShape(enabledThumbRadius: 6),
                          overlayShape: const RoundSliderOverlayShape(overlayRadius: 12),
                          activeTrackColor: AppColors.primary,
                          inactiveTrackColor: AppColors.accent.withOpacity(0.2),
                          thumbColor: AppColors.primary,
                        ),
                        child: Slider(
                          value: playbackVM.progress,
                          onChanged: (v) => playbackVM.updateProgress(v),
                        ),
                      ),
                    ),
                    Text(
                      playbackVM.durationFormatted,
                      style: GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary, fontWeight: FontWeight.bold),
                    ),
                  ],
                ),
                const SizedBox(height: 8),


                Row(
                  children: [
                    SizedBox(
                      width: 60,
                      child: Center(
                        child: DropdownButton<double>(
                          value: playbackVM.playbackSpeed,
                          isDense: true,
                          underline: const SizedBox(),
                          icon: const Icon(Icons.arrow_drop_down, color: AppColors.textSecondary, size: 18),
                          style: GoogleFonts.inter(fontSize: 13, color: AppColors.textPrimary, fontWeight: FontWeight.bold),
                          items: [0.75, 1.0, 1.25, 1.5].map((speed) {
                            return DropdownMenuItem<double>(
                              value: speed,
                              child: Text('${speed}x'),
                            );
                          }).toList(),
                          onChanged: (val) {
                            if (val != null) {
                              playbackVM.setSpeed(val);
                            }
                          },
                        ),
                      ),
                    ),
                    Expanded(
                      child: Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          IconButton(
                            icon: const Icon(Icons.fast_rewind_rounded, size: 32, color: AppColors.textSecondary),
                            onPressed: () => playbackVM.seekBackward(),
                          ),
                          GestureDetector(
                            onTap: () => playbackVM.togglePlay(),
                            child: Container(
                              width: 56,
                              height: 56,
                              decoration: const BoxDecoration(
                                color: AppColors.primary,
                                shape: BoxShape.circle,
                              ),
                              child: Icon(
                                playbackVM.isPlaying ? Icons.pause : Icons.play_arrow,
                                color: Colors.white,
                                size: 32,
                              ),
                            ),
                          ),
                          IconButton(
                            icon: const Icon(Icons.fast_forward_rounded, size: 32, color: AppColors.textSecondary),
                            onPressed: () => playbackVM.seekForward(),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 60),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildTestFillPanel(AudioModel audio, DictationViewModel dictationVM) {
    final percent = (_testCorrectRatio * 100).round();
    final modeLabel = switch (_testErrorMode) {
      TestErrorMode.grammar => 'Ngữ pháp (-s/-ed)',
      TestErrorMode.missing => 'Bỏ trống',
      TestErrorMode.spelling => 'Chính tả',
      TestErrorMode.mixed => 'Hỗn hợp',
    };

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.orange.shade50,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: Colors.orange.shade200),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.science_outlined, size: 18, color: Colors.orange.shade800),
              const SizedBox(width: 8),
              Text(
                'Công cụ test AI Coach',
                style: GoogleFonts.inter(
                  fontSize: 13,
                  fontWeight: FontWeight.bold,
                  color: Colors.orange.shade900,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            'Tỉ lệ đúng: $percent% · Chế độ: $modeLabel',
            style: GoogleFonts.inter(fontSize: 12, color: Colors.orange.shade900),
          ),
          Slider(
            value: _testCorrectRatio,
            min: 0,
            max: 1,
            divisions: 5,
            label: '$percent%',
            activeColor: Colors.orange.shade700,
            onChanged: (v) => setState(() => _testCorrectRatio = v),
          ),
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: TestErrorMode.values.map((mode) {
              final selected = _testErrorMode == mode;
              final label = switch (mode) {
                TestErrorMode.grammar => 'Grammar',
                TestErrorMode.missing => 'Missing',
                TestErrorMode.spelling => 'Spelling',
                TestErrorMode.mixed => 'Mixed',
              };
              return ChoiceChip(
                label: Text(label, style: GoogleFonts.inter(fontSize: 11)),
                selected: selected,
                onSelected: (_) => setState(() => _testErrorMode = mode),
                selectedColor: Colors.orange.shade200,
              );
            }).toList(),
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            child: OutlinedButton.icon(
              onPressed: () {
                dictationVM.applyTestAnswers(
                  audio,
                  _testCorrectRatio,
                  audio.id,
                  mode: _testErrorMode,
                );
                NotificationHelper.showInfo(
                  context,
                  'Đã điền ${dictationVM.totalBlanks} ô · $percent% đúng · $modeLabel',
                  duration: const Duration(seconds: 2),
                );
              },
              icon: const Icon(Icons.auto_fix_high, size: 18),
              label: Text(
                'Điền tất cả đáp án',
                style: GoogleFonts.inter(fontWeight: FontWeight.bold),
              ),
              style: OutlinedButton.styleFrom(
                foregroundColor: Colors.orange.shade900,
                side: BorderSide(color: Colors.orange.shade400),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildThumbnail(AudioModel audio) {
    final path = audio.thumbnail;
    if (path.isEmpty || path == 'assets/images/logo.png') {
      return Container(
        color: AppColors.accent.withOpacity(0.1),
        child: const Icon(Icons.music_note, color: AppColors.primary, size: 32),
      );
    }
    if (path.startsWith('http://') || path.startsWith('https://')) {
      final resolved = Provider.of<PlaybackViewModel>(context, listen: false).resolveHost(path);
      return Image.network(
        resolved,
        fit: BoxFit.cover,
        errorBuilder: (context, error, stackTrace) => Container(
          color: AppColors.accent.withOpacity(0.1),
          child: const Icon(Icons.music_note, color: AppColors.primary, size: 32),
        ),
      );
    }
    final apiUri = Uri.parse(ApiService.baseUrl);
    final host = '${apiUri.scheme}://${apiUri.host}:${apiUri.port}';
    final fullUrl = '$host${path.startsWith('/') ? '' : '/'}$path';
    final resolved = Provider.of<PlaybackViewModel>(context, listen: false).resolveHost(fullUrl);
    return Image.network(
      resolved,
      fit: BoxFit.cover,
      errorBuilder: (context, error, stackTrace) => Container(
        color: AppColors.accent.withOpacity(0.1),
        child: const Icon(Icons.music_note, color: AppColors.primary, size: 32),
      ),
    );
  }

  List<Widget> _buildDictationContent(
    AudioModel audio,
    DictationViewModel vm,
    PlaybackViewModel playbackVM,
    ScrollController scrollController,
  ) {
    List<Widget> widgets = [];
    final activeLevelKey = vm.isEasyMode ? ClozeLevel.easy : ClozeLevel.hard;
    final List<int> activeBlankIndexes = audio.blankIndexesForLevel(activeLevelKey);

    int currentBlankNumber = 1;
    for (int i = 0; i < audio.tokens.length; i++) {
      final token = audio.tokens[i];
      final isBlank = activeBlankIndexes.contains(i);

      if (isBlank) {
        widgets.add(
          BlankInputWidget(
            index: i,
            targetLength: token.answerMaxLength,
            exerciseId: audio.id,
            scrollController: scrollController,
          ),
        );
      } else {
        widgets.add(
          Text(
            token.original,
            style: GoogleFonts.inter(
              fontSize: 12,
              height: 1.5,
              color: AppColors.textPrimary,
            ),
          ),
        );
      }
    }
    return widgets;
  }
}

class BlankInputWidget extends StatefulWidget {
  final int index;
  final int targetLength;
  final String exerciseId;
  final ScrollController scrollController;

  const BlankInputWidget({
    super.key,
    required this.index,
    required this.targetLength,
    required this.exerciseId,
    required this.scrollController,
  });

  @override
  State<BlankInputWidget> createState() => _BlankInputWidgetState();
}

class _BlankInputWidgetState extends State<BlankInputWidget> {
  FocusNode? _registeredFocusNode;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final vm = context.read<DictationViewModel>();
      final focusNode = vm.focusNodes[widget.index];
      if (focusNode != null) {
        focusNode.addListener(_onFocusChanged);
        _registeredFocusNode = focusNode;
      }
    });
  }

  @override
  void dispose() {
    _registeredFocusNode?.removeListener(_onFocusChanged);
    super.dispose();
  }

  void _onFocusChanged() {
    if (!mounted) return;
    final vm = context.read<DictationViewModel>();
    final focusNode = vm.focusNodes[widget.index];
    if (focusNode?.hasFocus != true) return;

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      Scrollable.ensureVisible(
        context,
        alignment: 0.25,
        duration: const Duration(milliseconds: 250),
        curve: Curves.easeOut,
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    final vm = Provider.of<DictationViewModel>(context, listen: false);
    final controller = vm.controllers[widget.index];
    final focusNode = vm.focusNodes[widget.index];

    final activeLevelKey = vm.isEasyMode ? ClozeLevel.easy : ClozeLevel.hard;
    final playbackVM = Provider.of<PlaybackViewModel>(context, listen: false);
    final audio = playbackVM.selectedAudio;

    bool isWrong = false;
    if (audio != null) {
      final List<int> activeBlankIndexes = audio.blankIndexesForLevel(activeLevelKey);
      final List<int> sortedBlankIndexes = List<int>.from(activeBlankIndexes)..sort();
      final blankIndexInSorted = sortedBlankIndexes.indexOf(widget.index);
      if (blankIndexInSorted != -1) {
        isWrong = vm.wrongIndexes.contains(blankIndexInSorted);
      }
    }

    return Container(
      width: (widget.targetLength * 12.0) + 16,
      margin: const EdgeInsets.symmetric(horizontal: 2),
      child: TextField(
        controller: controller,
        focusNode: focusNode,
        maxLength: widget.targetLength,
        onChanged: (value) => vm.updateBlank(widget.index, value, widget.exerciseId),
        textAlign: TextAlign.center,
        textAlignVertical: TextAlignVertical.center,
        style: GoogleFonts.inter(
          fontSize: 13,
          fontWeight: FontWeight.bold,
          color: isWrong ? Colors.red : AppColors.primary,
        ),
        decoration: InputDecoration(
          isDense: true,
          contentPadding: const EdgeInsets.symmetric(vertical: 6, horizontal: 4),
          counterText: "",
          filled: true,
          fillColor: isWrong ? Colors.red.withOpacity(0.05) : AppColors.accent.withOpacity(0.08),
          enabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(8),
            borderSide: BorderSide(
              color: isWrong ? Colors.red : AppColors.accent.withOpacity(0.3),
              width: 1.5,
            ),
          ),
          focusedBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(8),
            borderSide: BorderSide(
              color: isWrong ? Colors.red : AppColors.primary,
              width: 1.5,
            ),
          ),
        ),
      ),
    );
  }
}

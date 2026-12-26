import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../core/constants/app_colors.dart';
import '../../data/models/ai_coach_model.dart';
import '../../services/ai_coach_service.dart';
import '../../widgets/ai_coach_card.dart';

class AiCoachSection extends StatefulWidget {
  final String attemptId;

  const AiCoachSection({super.key, required this.attemptId});

  @override
  State<AiCoachSection> createState() => _AiCoachSectionState();
}

class _AiCoachSectionState extends State<AiCoachSection> {
  final AiCoachService _aiCoachService = AiCoachService();

  bool _isLoading = false;
  bool _hasStarted = false;
  String? _errorMessage;
  AiCoachModel? _coachData;

  Future<void> _fetchAnalysis({bool refresh = false}) async {
    setState(() {
      _isLoading = true;
      _hasStarted = true;
      _errorMessage = null;
      _coachData = null;
    });

    try {
      final result = await _aiCoachService.getListeningCoachAnalysis(
        widget.attemptId,
        refresh: refresh,
        onUpdate: (partial) {
          if (!mounted) return;
          if (partial.feedback != null) {
            setState(() {
              _coachData = partial.feedback;
              _isLoading = false;
              _errorMessage = null;
            });
          }
        },
      );

      if (!mounted) return;

      if (result.isReady) {
        setState(() {
          _coachData = result.feedback;
          _isLoading = false;
        });
        return;
      }

      setState(() {
        _isLoading = false;
        _errorMessage = result.meta.isPending
            ? 'AI phân tích quá lâu. Kiểm tra queue worker đang chạy rồi thử lại.'
            : 'Không thể tải phân tích AI.';
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _errorMessage = 'Không thể tải phân tích AI.';
        _isLoading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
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
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: AppColors.primary.withOpacity(0.1),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(Icons.psychology_alt_outlined, color: AppColors.primary, size: 22),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'AI Coach',
                      style: GoogleFonts.inter(
                        fontSize: 16,
                        fontWeight: FontWeight.bold,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      'Bấm phân tích khi bạn sẵn sàng — AI đọc bài làm và góp ý cá nhân',
                      style: GoogleFonts.inter(
                        fontSize: 12,
                        color: AppColors.textSecondary,
                        height: 1.35,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 20),
          if (!_hasStarted && _coachData == null && !_isLoading) _buildStartButton(),
          if (_isLoading) _buildLoadingState(),
          if (_errorMessage != null && !_isLoading) _buildErrorState(_errorMessage!),
          if (_coachData != null && !_isLoading && _errorMessage == null)
            AiCoachCard(coachData: _coachData!),
        ],
      ),
    );
  }

  Widget _buildStartButton() {
    return Center(
      child: ElevatedButton.icon(
        onPressed: () => _fetchAnalysis(),
        icon: const Icon(Icons.auto_awesome, color: Colors.white, size: 18),
        label: Text(
          'Phân tích bằng AI Coach',
          style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: Colors.white, fontSize: 14),
        ),
        style: ElevatedButton.styleFrom(
          backgroundColor: AppColors.primary,
          padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 14),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
          elevation: 2,
        ),
      ),
    );
  }

  Widget _buildLoadingState() {
    return Column(
      children: [
        Container(
          width: double.infinity,
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
          decoration: BoxDecoration(
            color: AppColors.primary.withOpacity(0.06),
            borderRadius: BorderRadius.circular(16),
          ),
          child: Row(
            children: [
              const SizedBox(
                width: 18,
                height: 18,
                child: CircularProgressIndicator(strokeWidth: 2, color: AppColors.primary),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  'AI đang đọc bài làm của bạn... (~1 phút)',
                  style: GoogleFonts.inter(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: AppColors.primary,
                  ),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        _buildSkeletonCard(),
      ],
    );
  }

  Widget _buildErrorState(String message) {
    return Column(
      children: [
        Container(
          width: double.infinity,
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: Colors.orange.withOpacity(0.08),
            borderRadius: BorderRadius.circular(16),
          ),
          child: Column(
            children: [
              Text(
                message,
                style: GoogleFonts.inter(
                  fontSize: 13,
                  color: Colors.orange[900],
                  fontWeight: FontWeight.w600,
                ),
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 12),
              ElevatedButton.icon(
                onPressed: () => _fetchAnalysis(refresh: true),
                icon: const Icon(Icons.refresh, color: Colors.white, size: 18),
                label: Text(
                  'Thử lại',
                  style: GoogleFonts.inter(fontWeight: FontWeight.bold, color: Colors.white),
                ),
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.primary,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                  padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildSkeletonCard() {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white.withOpacity(0.3),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: AppColors.accent.withOpacity(0.1)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _buildSkeletonLine(width: 140, height: 16),
          const SizedBox(height: 12),
          _buildSkeletonLine(width: double.infinity, height: 12),
          const SizedBox(height: 6),
          _buildSkeletonLine(width: 220, height: 12),
        ],
      ),
    );
  }

  Widget _buildSkeletonLine({required double width, required double height}) {
    return Container(
      width: width,
      height: height,
      decoration: BoxDecoration(
        color: Colors.black.withOpacity(0.04),
        borderRadius: BorderRadius.circular(4),
      ),
    );
  }
}

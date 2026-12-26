import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import '../core/constants/app_colors.dart';
import '../core/utils/ipa_display_parser.dart';

class IpaDisplayBlock extends StatelessWidget {
  final IpaDisplayData data;
  final String sectionTitle;

  const IpaDisplayBlock({
    super.key,
    required this.data,
    this.sectionTitle = 'Phiên âm',
  });

  @override
  Widget build(BuildContext context) {
    if (data.isEmpty) {
      return const SizedBox.shrink();
    }

    final labelStyle = GoogleFonts.inter(
      fontSize: 12,
      fontWeight: FontWeight.w600,
      color: AppColors.textPrimary,
    );
    final accentLabelStyle = GoogleFonts.inter(
      fontSize: 11,
      fontWeight: FontWeight.w600,
      color: AppColors.textSecondary,
    );
    final ipaStyle = GoogleFonts.notoSans(
      fontSize: 13,
      height: 1.45,
      color: AppColors.primary,
      letterSpacing: 0.2,
    );
    final hintStyle = GoogleFonts.inter(
      fontSize: 12,
      height: 1.45,
      color: AppColors.textSecondary,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (data.hasIpa) ...[
          if (sectionTitle.isNotEmpty) ...[
            Text(sectionTitle, style: labelStyle),
            const SizedBox(height: 6),
          ],
          ...data.lines.map(
            (line) => Padding(
              padding: const EdgeInsets.only(bottom: 4),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: 88,
                    child: Text(line.label, style: accentLabelStyle),
                  ),
                  Expanded(
                    child: Text(line.ipa, style: ipaStyle),
                  ),
                ],
              ),
            ),
          ),
        ],
        if (data.hasListeningHint) ...[
          if (data.hasIpa) const SizedBox(height: 6),
          Text(
            data.listeningHint,
            style: hintStyle,
          ),
        ],
      ],
    );
  }
}

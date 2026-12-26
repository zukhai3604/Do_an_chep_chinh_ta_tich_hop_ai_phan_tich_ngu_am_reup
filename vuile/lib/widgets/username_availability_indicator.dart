import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../core/constants/app_colors.dart';
import '../utils/username_availability_checker.dart';

class UsernameAvailabilityIndicator extends StatelessWidget {
  final UsernameAvailabilityStatus status;

  const UsernameAvailabilityIndicator({super.key, required this.status});

  @override
  Widget build(BuildContext context) {
    switch (status) {
      case UsernameAvailabilityStatus.checking:
        return const Padding(
          padding: EdgeInsets.only(top: 8),
          child: SizedBox(
            height: 16,
            width: 16,
            child: CircularProgressIndicator(strokeWidth: 2, color: AppColors.primary),
          ),
        );
      case UsernameAvailabilityStatus.available:
        return Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            'Username khả dụng',
            style: GoogleFonts.inter(fontSize: 13, color: Colors.green, fontWeight: FontWeight.w600),
          ),
        );
      case UsernameAvailabilityStatus.taken:
        return Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            'Username đã được sử dụng',
            style: GoogleFonts.inter(fontSize: 13, color: AppColors.error, fontWeight: FontWeight.w600),
          ),
        );
      case UsernameAvailabilityStatus.error:
        return Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            'Không kiểm tra được, thử lại sau giây lát',
            style: GoogleFonts.inter(fontSize: 13, color: Colors.orange, fontWeight: FontWeight.w600),
          ),
        );
      case UsernameAvailabilityStatus.idle:
        return const SizedBox.shrink();
    }
  }
}

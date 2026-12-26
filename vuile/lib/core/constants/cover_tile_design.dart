import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'app_colors.dart';


abstract final class CoverTileDesign {
  static const coverRadius = 18.0;
  static const afterCoverSpacing = 6.0;
  static const titleLineHeight = 34.0;
  static const subtitleLineHeight = 15.0;
  static const defaultTileWidth = 132.0;


  static const playlistGridAspectRatio = defaultTileWidth /
      (defaultTileWidth + afterCoverSpacing + titleLineHeight + subtitleLineHeight);

  static TextStyle titleStyle({double fontSize = 13}) => GoogleFonts.inter(
        fontWeight: FontWeight.w600,
        fontSize: fontSize,
        color: AppColors.textPrimary,
        height: 1.2,
      );

  static TextStyle subtitleStyle({double fontSize = 11}) => GoogleFonts.inter(
        fontSize: fontSize,
        color: AppColors.textSecondary,
        height: 1.2,
      );
}

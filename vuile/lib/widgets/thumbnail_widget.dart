import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../core/constants/app_colors.dart';
import '../viewmodels/playback_viewmodel.dart';
import '../services/api_service.dart';

class ThumbnailWidget extends StatelessWidget {
  final String path;
  final double width;
  final double height;
  final double borderRadius;
  final IconData placeholderIcon;

  const ThumbnailWidget({
    super.key,
    required this.path,
    this.width = double.infinity,
    this.height = double.infinity,
    this.borderRadius = 16,
    this.placeholderIcon = Icons.music_note,
  });

  @override
  Widget build(BuildContext context) {
    final playbackVM = context.read<PlaybackViewModel>();

    if (path.isEmpty || path == 'assets/images/logo.png') {
      return _buildPlaceholder();
    }

    String fullUrl = path;
    if (!path.startsWith('http://') && !path.startsWith('https://')) {
      final apiUri = Uri.parse(ApiService.baseUrl);
      final host = '${apiUri.scheme}://${apiUri.host}:${apiUri.port}';
      fullUrl = '$host${path.startsWith('/') ? '' : '/'}$path';
    }

    final resolved = playbackVM.resolveHost(fullUrl);

    return SizedBox(
      width: width,
      height: height,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(borderRadius),
        child: Image.network(
          resolved,
          width: width,
          height: height,
          fit: BoxFit.cover,
          errorBuilder: (context, error, stackTrace) {
            return _buildPlaceholder();
          },
          loadingBuilder: (context, child, loadingProgress) {
            if (loadingProgress == null) return child;
            return Container(
              width: width,
              height: height,
              color: AppColors.card,
              child: const Center(
                child: SizedBox(
                  width: 20,
                  height: 20,
                  child: CircularProgressIndicator(strokeWidth: 2, color: AppColors.primary),
                ),
              ),
            );
          },
        ),
      ),
    );
  }

  Widget _buildPlaceholder() {

    final double paddingValue = (width.isFinite && width > 0) ? (width * 0.15) : 24.0;

    return Container(
      width: width,
      height: height,
      decoration: BoxDecoration(
        color: AppColors.card,
        borderRadius: BorderRadius.circular(borderRadius),
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(borderRadius),
        child: Padding(
          padding: EdgeInsets.all(paddingValue),
          child: Image.asset(
            'assets/images/logo.png',
            fit: BoxFit.contain,
            opacity: const AlwaysStoppedAnimation(0.6),
          ),
        ),
      ),
    );
  }
}

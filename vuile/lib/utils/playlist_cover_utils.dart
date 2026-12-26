
String resolvePlaylistCoverPath({
  String? coverUrl,
  String? coverPublicId,
  String? fallbackAudioThumbnail,
}) {
  final url = coverUrl?.trim();
  if (url != null && url.isNotEmpty) {
    return url;
  }

  final publicId = coverPublicId?.trim();
  if (publicId != null && publicId.isNotEmpty) {
    if (publicId.startsWith('http://') || publicId.startsWith('https://')) {
      return publicId;
    }
  }

  final fallback = fallbackAudioThumbnail?.trim();
  if (fallback != null && fallback.isNotEmpty) {
    return fallback;
  }

  return '';
}

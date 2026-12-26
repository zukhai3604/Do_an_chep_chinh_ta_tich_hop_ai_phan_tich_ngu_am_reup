import 'audio_model.dart';
import '../../utils/playlist_cover_utils.dart';

class SystemPlaylistGroup {
  final String id;
  final String name;
  final String? description;
  final String? coverUrl;
  final String? coverPublicId;
  final int totalAudios;
  final List<AudioModel> audios;

  const SystemPlaylistGroup({
    required this.id,
    required this.name,
    this.description,
    this.coverUrl,
    this.coverPublicId,
    required this.totalAudios,
    required this.audios,
  });


  String get displayCover => resolvePlaylistCoverPath(
        coverUrl: coverUrl,
        coverPublicId: coverPublicId,
        fallbackAudioThumbnail:
            audios.isNotEmpty ? audios.first.thumbnail : null,
      );

  factory SystemPlaylistGroup.fromJson(Map<String, dynamic> json) {
    final rawAudios = json['audios'];
    final audios = rawAudios is List
        ? rawAudios
            .whereType<Map>()
            .map((item) => AudioModel.fromJson(Map<String, dynamic>.from(item)))
            .toList()
        : <AudioModel>[];

    final totalAudiosRaw = json['total_audios'] ?? json['audios_count'];
    final totalAudios = totalAudiosRaw is num
        ? totalAudiosRaw.toInt()
        : int.tryParse(totalAudiosRaw?.toString() ?? '') ?? audios.length;

    return SystemPlaylistGroup(
      id: json['id']?.toString() ?? '',
      name: json['name']?.toString() ?? 'Playlist',
      description: json['description']?.toString(),
      coverUrl: json['cover_url']?.toString(),
      coverPublicId: json['cover_public_id']?.toString(),
      totalAudios: totalAudios,
      audios: audios,
    );
  }
}

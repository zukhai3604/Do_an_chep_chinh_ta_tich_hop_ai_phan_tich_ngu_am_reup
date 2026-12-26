import '../../core/constants/cloze_level.dart';

class AudioAttribution {
  final String type;
  final String label;
  final AudioContributor? user;

  const AudioAttribution({
    required this.type,
    required this.label,
    this.user,
  });

  bool get isVuileOfficial => type == 'vuile';
  bool get isCommunity => type == 'community';

  factory AudioAttribution.fromJson(Map<String, dynamic>? json) {
    if (json == null) {
      return const AudioAttribution(type: 'vuile', label: 'Đăng bởi VuiLe');
    }
    final userJson = json['user'];
    return AudioAttribution(
      type: json['type']?.toString() ?? 'vuile',
      label: json['label']?.toString() ?? 'Đăng bởi VuiLe',
      user: userJson is Map ? AudioContributor.fromJson(Map<String, dynamic>.from(userJson)) : null,
    );
  }
}

class AudioContributor {
  final String id;
  final String name;
  final String avatarUrl;

  const AudioContributor({
    required this.id,
    required this.name,
    this.avatarUrl = '',
  });

  factory AudioContributor.fromJson(Map<String, dynamic> json) {
    return AudioContributor(
      id: json['id']?.toString() ?? '',
      name: json['name']?.toString() ?? 'Người dùng',
      avatarUrl: json['avatar_url']?.toString() ?? '',
    );
  }
}

class AudioSnapshotMeta {
  final int version;
  final String status;
  final String? createdByName;
  final String? publishedByName;
  final String? publishedAt;

  const AudioSnapshotMeta({
    required this.version,
    required this.status,
    this.createdByName,
    this.publishedByName,
    this.publishedAt,
  });

  factory AudioSnapshotMeta.fromJson(Map<String, dynamic>? json) {
    if (json == null) {
      return const AudioSnapshotMeta(version: 0, status: 'draft');
    }
    final createdBy = json['created_by'];
    final publishedBy = json['published_by'];
    return AudioSnapshotMeta(
      version: json['version'] is int ? json['version'] as int : int.tryParse(json['version']?.toString() ?? '0') ?? 0,
      status: json['status']?.toString() ?? 'draft',
      createdByName: createdBy is Map ? createdBy['name']?.toString() : null,
      publishedByName: publishedBy is Map ? publishedBy['name']?.toString() : null,
      publishedAt: json['published_at']?.toString(),
    );
  }
}

class AudioModel {
  final String id;
  final String title;
  final String description;
  final String thumbnail;
  final String transcript;
  final List<ScriptSegment> segments;
  final String category;
  final String duration;
  final String source;
  final AudioAttribution attribution;
  final AudioSnapshotMeta? snapshotMeta;
  final List<AudioReview> reviews;
  final double rating;
  final List<TokenModel> tokens;
  final Map<String, List<int>> blankMap;
  final List<AudioLineModel> lines;
  final String audioUrl;
  final List<AudioTag> tags;
  final bool isEnabled;
  final bool hasTranscript;

  AudioModel({
    required this.id,
    required this.title,
    required this.description,
    required this.thumbnail,
    required this.transcript,
    required this.segments,
    required this.category,
    required this.duration,
    required this.source,
    required this.attribution,
    this.snapshotMeta,
    required this.reviews,
    required this.rating,
    required this.tokens,
    required this.blankMap,
    required this.lines,
    required this.audioUrl,
    this.tags = const [],
    this.isEnabled = true,
    this.hasTranscript = false,
  });

  bool get isDictationReady => tokens.isNotEmpty;

  bool get isDictationLocked => !isEnabled || !hasTranscript;


  String get displaySubtitle {
    if (source.isNotEmpty && source != 'Unknown') return source;
    if (category.isNotEmpty && category != 'General') return category;
    return '';
  }

  List<int> blankIndexesForLevel(String level) {
    return List<int>.from(
      ClozeLevel.blankIndexesForLevel(blankMap, level),
    );
  }


  factory AudioModel.fromJson(Map<String, dynamic> json) {
    final rawSegments = json['segments'];
    List<dynamic> rawSegmentsList = [];
    if (rawSegments is List) {
      rawSegmentsList = rawSegments;
    } else if (rawSegments is Map) {
      rawSegmentsList = rawSegments.values.toList();
    }
    final segmentsList = rawSegmentsList.map((s) {
      final sMap = s is Map ? s : {};
      return ScriptSegment(
        text: sMap['text'] ?? '',
        isBlank: sMap['isBlank'] ?? false,
        isKeyWord: sMap['isKeyWord'] ?? false,
      );
    }).toList();

    final String transcriptText = (json['transcript'] ?? (json['audio_transcript'] != null ? json['audio_transcript']['transcript'] ?? '' : '')).toString();


    List<TokenModel> parsedTokens = [];
    if (json['content_structure'] != null && json['content_structure']['tokens'] != null) {
      final rawTokens = json['content_structure']['tokens'];
      
      if (rawTokens is Map) {
        final List<dynamic> originals = rawTokens['o'] is List ? rawTokens['o'] : [];
        final List<dynamic> targets = rawTokens['t'] is List ? rawTokens['t'] : [];
        final List<dynamic> ids = rawTokens['ids'] is List ? rawTokens['ids'] : [];
        final List<dynamic> starts = rawTokens['start'] is List ? rawTokens['start'] : [];
        final List<dynamic> ends = rawTokens['end'] is List ? rawTokens['end'] : [];
        
        final maxLength = originals.length;
        for (int i = 0; i < maxLength; i++) {
          parsedTokens.add(TokenModel(
            original: originals[i].toString(),
            target: targets.length > i ? targets[i].toString() : originals[i].toString(),
            id: ids.length > i ? ids[i].toString() : 'w_$i',
            startMs: _parseTokenMs(starts, i),
            endMs: _parseTokenMs(ends, i),
          ));
        }
      } else if (rawTokens is List) {
        parsedTokens = rawTokens
            .map((t) => TokenModel.fromJson(Map<String, dynamic>.from(t is Map ? t : {})))
            .toList();
      }
    }


    Map<String, List<int>> parsedBlankMap = {};
    if (json['blank_map'] != null && json['blank_map'] is Map) {
      final rawMap = json['blank_map'] as Map;
      rawMap.forEach((key, value) {
        if (value is List) {
          final List<int> indices = [];
          for (var e in value) {
            final strVal = e.toString().trim();
            final parsedInt = int.tryParse(strVal);
            if (parsedInt != null) {
              indices.add(parsedInt);
            } else {

              final tokenIdx = parsedTokens.indexWhere((t) => t.id == strVal);
              if (tokenIdx != -1) {
                indices.add(tokenIdx);
              } else if (strVal.startsWith('w_')) {
                final suffix = strVal.substring(2);
                final parsedSuffix = int.tryParse(suffix);
                if (parsedSuffix != null) {
                  indices.add(parsedSuffix);
                }
              }
            }
          }
          parsedBlankMap[key.toString()] = indices;
        }
      });
    } else {

      final List<int> easyIndexes = [];
      final List<int> hardIndexes = [];
      for (int i = 0; i < segmentsList.length; i++) {
        if (segmentsList[i].isKeyWord) {
          easyIndexes.add(i);
        }
        if (segmentsList[i].isBlank) {
          hardIndexes.add(i);
        }
      }
      parsedBlankMap['easy'] = easyIndexes;
      parsedBlankMap['hard'] = hardIndexes;
    }

    parsedBlankMap = ClozeLevel.normalizeBlankMap(parsedBlankMap);

    final rawLines = json['lines'];
    List<dynamic> linesList = [];
    if (rawLines is List) {
      linesList = rawLines;
    } else if (rawLines is Map) {
      linesList = rawLines.values.toList();
    }
    final List<AudioLineModel> parsedLines = linesList
        .map((l) => AudioLineModel.fromJson(Map<String, dynamic>.from(l is Map ? l : {})))
        .toList();

    final rawTags = json['tags'];
    final List<AudioTag> parsedTags = rawTags is List
        ? rawTags
            .map((t) => AudioTag.fromJson(Map<String, dynamic>.from(t is Map ? t : {})))
            .toList()
        : [];

    final durationRaw = json['duration'] ?? json['duration_seconds'];

    return AudioModel(
      id: json['id'] ?? '',
      title: json['title'] ?? 'Untitled',
      description: json['description'] ?? '',
      thumbnail: json['image_url'] ?? 
                 json['imageUrl'] ?? 
                 json['imageURL'] ?? 
                 json['image'] ?? 
                 json['thumbnail_url'] ?? 
                 json['thumbnailUrl'] ?? 
                 json['thumbnailURL'] ?? 
                 json['thumbnail'] ?? 
                 json['thumbnail_path'] ??
                 json['image_path'] ??
                 json['cover_url'] ??
                 json['cover'] ??
                 'assets/images/logo.png',
      transcript: transcriptText,
      segments: segmentsList,
      category: json['category'] is Map 
          ? (json['category']['name'] ?? 'General').toString() 
          : (json['category'] ?? 'General').toString(),
      duration: durationRaw != null
          ? _formatDuration(durationRaw)
          : '00:00',
      source: json['source'] is Map 
          ? (json['source']['name'] ?? 'Unknown').toString() 
          : (json['source'] ?? json['uploaded_by'] ?? 'Unknown').toString(),
      attribution: AudioAttribution.fromJson(
        json['attribution'] is Map ? Map<String, dynamic>.from(json['attribution']) : null,
      ),
      snapshotMeta: json['snapshot_meta'] is Map
          ? AudioSnapshotMeta.fromJson(Map<String, dynamic>.from(json['snapshot_meta']))
          : null,
      reviews: json['reviews'] != null && json['reviews'] is List
          ? (json['reviews'] as List).map((r) {
              final rMap = r is Map ? r : {};
              return AudioReview(
                userName: rMap['userName'] ?? 'User',
                avatar: rMap['avatar'] ?? 'https://i.pravatar.cc/150?u=user',
                rating: (rMap['rating'] ?? 0).toDouble(),
                date: rMap['date'] ?? '',
                comment: rMap['comment'] ?? '',
              );
            }).toList()
          : [],
      rating: (json['rating'] ?? 0.0).toDouble(),
      tokens: parsedTokens,
      blankMap: parsedBlankMap,
      lines: parsedLines,
      audioUrl: json['audio_url'] ?? '',
      tags: parsedTags,
      isEnabled: json['is_enabled'] != false,
      hasTranscript: json['has_transcript'] == true,
    );
  }

  static String _formatDuration(dynamic duration) {
    int seconds = 0;
    if (duration is int) {
      seconds = duration;
    } else if (duration is double) {
      seconds = duration.toInt();
    } else if (duration is String) {
      try {
        seconds = int.parse(duration);
      } catch (e) {
        return '00:00';
      }
    }
    final minutes = (seconds / 60).floor();
    final secs = seconds % 60;
    return '$minutes:${secs.toString().padLeft(2, '0')}';
  }
}

class TokenModel {
  final String original;
  final String target;
  final String id;
  final int? startMs;
  final int? endMs;

  TokenModel({
    required this.original,
    required this.target,
    required this.id,
    this.startMs,
    this.endMs,
  });

  bool get isWordToken {
    if (target == 'space' || original == '\n' || target == '\n') return false;
    if (original.trim().isEmpty) return false;
    if (target == 'punctuation' && original.trim().length <= 2) return false;
    return true;
  }


  String get answerCore {
    var word = original.replaceAll(RegExp(r"[''\u2018\u2019`]"), "'");
    word = word.replaceAll(
      RegExp(r'^[\p{P}\p{S}]+|[\p{P}\p{S}]+$', unicode: true),
      '',
    );
    return word;
  }


  int get answerMaxLength {
    final coreLen = answerCore.length;
    if (coreLen == 0) return target.length;
    return coreLen > target.length ? coreLen : target.length;
  }

  factory TokenModel.fromJson(Map<String, dynamic> json) {
    return TokenModel(
      original: json['o'] ?? '',
      target: json['t'] ?? '',
      id: json['id'] ?? '',
      startMs: _parseTokenMsFromJson(json['start']),
      endMs: _parseTokenMsFromJson(json['end']),
    );
  }
}

int? _parseTokenMs(List<dynamic> values, int index) {
  if (index >= values.length) return null;
  return _parseTokenMsFromJson(values[index]);
}

int? _parseTokenMsFromJson(dynamic value) {
  if (value == null) return null;
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse(value.toString());
}

class AudioReview {
  final String userName;
  final String avatar;
  final double rating;
  final String date;
  final String comment;

  AudioReview({
    required this.userName,
    required this.avatar,
    required this.rating,
    required this.date,
    required this.comment,
  });
}

class ScriptSegment {
  final String text;
  final bool isBlank;
  final bool isKeyWord;

  ScriptSegment({
    required this.text,
    this.isBlank = false,
    this.isKeyWord = false,
  });
}

class WordResult {
  final String word;
  final bool isCorrect;
  final String? correction;

  WordResult({required this.word, required this.isCorrect, this.correction});
}

class AudioTag {
  final String id;
  final String name;
  final String slug;
  final String type;

  AudioTag({
    required this.id,
    required this.name,
    required this.slug,
    required this.type,
  });

  factory AudioTag.fromJson(Map<String, dynamic> json) {
    return AudioTag(
      id: json['id']?.toString() ?? '',
      name: json['name']?.toString() ?? '',
      slug: json['slug']?.toString() ?? '',
      type: json['type']?.toString() ?? 'other',
    );
  }

  String get typeLabel {
    switch (type) {
      case 'topic':
        return 'Chủ đề';
      case 'accent':
        return 'Giọng';
      case 'speed':
        return 'Tốc độ';
      case 'duration':
        return 'Thời lượng';
      case 'grammar':
        return 'Ngữ pháp';
      case 'exam':
        return 'Kỳ thi';
      case 'mood':
        return 'Tâm trạng';
      default:
        return 'Khác';
    }
  }
}

class AudioLineModel {
  final String id;
  final int startTimeMs;
  final int endTimeMs;
  final String text;
  final int orderIndex;
  final int startIndex;
  final int endIndex;

  AudioLineModel({
    required this.id,
    required this.startTimeMs,
    required this.endTimeMs,
    required this.text,
    required this.orderIndex,
    required this.startIndex,
    required this.endIndex,
  });

  factory AudioLineModel.fromJson(Map<String, dynamic> json) {
    return AudioLineModel(
      id: json['id'] ?? '',
      startTimeMs: json['start_time_ms'] ?? 0,
      endTimeMs: json['end_time_ms'] ?? 0,
      text: json['text'] ?? '',
      orderIndex: json['order_index'] ?? 0,
      startIndex: json['start_index'] ?? 0,
      endIndex: json['end_index'] ?? 0,
    );
  }
}

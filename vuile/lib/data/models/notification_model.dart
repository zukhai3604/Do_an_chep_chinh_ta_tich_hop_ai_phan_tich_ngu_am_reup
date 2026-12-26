class NotificationUserProfile {
  final String id;
  final String name;
  final String? avatarUrl;
  final bool isStaff;

  const NotificationUserProfile({
    required this.id,
    required this.name,
    this.avatarUrl,
    this.isStaff = false,
  });

  factory NotificationUserProfile.fromJson(Map<String, dynamic>? json) {
    if (json == null) {
      return const NotificationUserProfile(id: '', name: '');
    }

    return NotificationUserProfile(
      id: json['id']?.toString() ?? '',
      name: json['name']?.toString() ?? '',
      avatarUrl: json['avatar_url']?.toString(),
      isStaff: json['is_staff'] == true,
    );
  }

  bool get isValid => id.isNotEmpty && name.isNotEmpty;
}

class NotificationModel {
  final String id;
  final bool isRead;
  final DateTime? readAt;
  final DateTime? createdAt;
  final String title;
  final String content;
  final String type;
  final String? targetUrl;
  final NotificationUserProfile? actor;
  final NotificationUserProfile? recipient;
  final String? replyPreview;
  final String? audioTitle;
  final int? pointsAwarded;

  NotificationModel({
    required this.id,
    required this.isRead,
    this.readAt,
    this.createdAt,
    required this.title,
    required this.content,
    required this.type,
    this.targetUrl,
    this.actor,
    this.recipient,
    this.replyPreview,
    this.audioTitle,
    this.pointsAwarded,
  });

  factory NotificationModel.fromJson(Map<String, dynamic> json) {
    final metadata = json['metadata'] is Map
        ? Map<String, dynamic>.from(json['metadata'] as Map)
        : null;

    return NotificationModel(
      id: json['id'] ?? '',
      isRead: json['is_read'] ?? false,
      readAt: json['read_at'] != null ? DateTime.tryParse(json['read_at'])?.toLocal() : null,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'])?.toLocal() : null,
      title: json['title'] ?? '',
      content: json['content'] ?? '',
      type: json['type'] ?? 'info',
      targetUrl: json['target_url'],
      actor: NotificationUserProfile.fromJson(
        metadata?['actor'] is Map ? Map<String, dynamic>.from(metadata!['actor'] as Map) : null,
      ),
      recipient: NotificationUserProfile.fromJson(
        metadata?['recipient'] is Map ? Map<String, dynamic>.from(metadata!['recipient'] as Map) : null,
      ),
      replyPreview: metadata?['reply_preview']?.toString(),
      audioTitle: metadata?['audio'] is Map
          ? (metadata!['audio'] as Map)['title']?.toString()
          : null,
      pointsAwarded: metadata?['points_awarded'] is num
          ? (metadata!['points_awarded'] as num).toInt()
          : int.tryParse(metadata?['points_awarded']?.toString() ?? ''),
    );
  }

  bool get isCommentReply => type == 'comment_reply' && actor != null && actor!.isValid;

  NotificationModel copyWith({bool? isRead, DateTime? readAt}) {
    return NotificationModel(
      id: id,
      isRead: isRead ?? this.isRead,
      readAt: readAt ?? this.readAt,
      createdAt: createdAt,
      title: title,
      content: content,
      type: type,
      targetUrl: targetUrl,
      actor: actor,
      recipient: recipient,
      replyPreview: replyPreview,
      audioTitle: audioTitle,
      pointsAwarded: pointsAwarded,
    );
  }

  String get timeAgo {
    if (createdAt == null) return '';
    final difference = DateTime.now().difference(createdAt!);
    if (difference.inSeconds < 60) {
      return 'Vừa xong';
    } else if (difference.inMinutes < 60) {
      return '${difference.inMinutes} phút trước';
    } else if (difference.inHours < 24) {
      return '${difference.inHours} giờ trước';
    } else if (difference.inDays < 7) {
      return '${difference.inDays} ngày trước';
    } else {
      final day = createdAt!.day.toString().padLeft(2, '0');
      final month = createdAt!.month.toString().padLeft(2, '0');
      final year = createdAt!.year;
      return '$day/$month/$year';
    }
  }
}

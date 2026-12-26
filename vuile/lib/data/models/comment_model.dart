class CommentModel {
  final String id;
  final String content;
  final String? parentId;
  final String userId;
  final String userName;
  final String? userUsername;
  final String userAvatar;
  final String createdAt;
  final List<CommentModel> replies;

  CommentModel({
    required this.id,
    required this.content,
    this.parentId,
    required this.userId,
    required this.userName,
    this.userUsername,
    required this.userAvatar,
    required this.createdAt,
    required this.replies,
  });

  String get mentionHandle {
    final handle = userUsername?.trim();
    if (handle != null && handle.isNotEmpty) return handle;
    return userName;
  }

  String get timeAgo {
    if (createdAt.isEmpty) return '';
    try {
      final dateTime = DateTime.parse(createdAt).toLocal();
      final difference = DateTime.now().difference(dateTime);

      if (difference.inDays >= 365) {
        return '${(difference.inDays / 365).floor()}y';
      } else if (difference.inDays >= 30) {
        return '${(difference.inDays / 30).floor()}mo';
      } else if (difference.inDays >= 7) {
        return '${(difference.inDays / 7).floor()}w';
      } else if (difference.inDays >= 1) {
        return '${difference.inDays}d';
      } else if (difference.inHours >= 1) {
        return '${difference.inHours}h';
      } else if (difference.inMinutes >= 1) {
        return '${difference.inMinutes}m';
      } else if (difference.inSeconds >= 3) {
        return '${difference.inSeconds}s';
      } else {
        return 'now';
      }
    } catch (e) {
      return createdAt;
    }
  }

  factory CommentModel.fromJson(Map<String, dynamic> json) {
    final user = json['user'] is Map ? json['user'] : {};
    final repliesRaw = json['replies'] is List ? json['replies'] as List : [];

    return CommentModel(
      id: json['id']?.toString() ?? '',
      content: json['content'] ?? '',
      parentId: json['parent_id']?.toString(),
      userId: user['id']?.toString() ?? '',
      userName: user['name'] ?? 'User',
      userUsername: user['username']?.toString(),
      userAvatar: user['avatar_url'] ?? 'https://i.pravatar.cc/150?u=user',
      createdAt: json['created_at'] ?? '',
      replies: repliesRaw
          .map((r) => CommentModel.fromJson(Map<String, dynamic>.from(r is Map ? r : {})))
          .toList(),
    );
  }
}

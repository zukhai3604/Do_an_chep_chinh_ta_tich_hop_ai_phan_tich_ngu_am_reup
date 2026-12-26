class MentionUser {
  final String id;
  final String username;
  final String name;
  final String? avatarUrl;

  const MentionUser({
    required this.id,
    required this.username,
    required this.name,
    this.avatarUrl,
  });

  factory MentionUser.fromJson(Map<String, dynamic> json) {
    return MentionUser(
      id: json['id']?.toString() ?? '',
      username: json['username']?.toString() ?? '',
      name: json['name']?.toString() ?? '',
      avatarUrl: json['avatar_url']?.toString(),
    );
  }
}

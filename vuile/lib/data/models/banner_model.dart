class BannerModel {
  final String id;
  final String title;
  final String description;
  final String imageUrl;
  final String? linkUrl;
  final String? linkType;
  final String? linkId;
  final int sortOrder;
  final int transitionSpeed;

  BannerModel({
    required this.id,
    required this.title,
    required this.description,
    required this.imageUrl,
    this.linkUrl,
    this.linkType,
    this.linkId,
    required this.sortOrder,
    required this.transitionSpeed,
  });

  factory BannerModel.fromJson(Map<String, dynamic> json) {
    return BannerModel(
      id: json['id'] ?? '',
      title: json['title'] ?? '',
      description: json['description'] ?? '',
      imageUrl: json['image_url'] ?? '',
      linkUrl: json['link_url'],
      linkType: json['link_type'],
      linkId: json['link_id'],
      sortOrder: json['sort_order'] ?? 0,
      transitionSpeed: json['transition_speed'] ?? 3,
    );
  }
}

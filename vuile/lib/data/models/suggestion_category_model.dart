class SuggestionCategory {
  final String id;
  final String name;
  final String? description;

  SuggestionCategory({
    required this.id,
    required this.name,
    this.description,
  });

  factory SuggestionCategory.fromJson(Map<String, dynamic> json) {
    return SuggestionCategory(
      id: json['id'],
      name: json['name'],
      description: json['description'],
    );
  }
}

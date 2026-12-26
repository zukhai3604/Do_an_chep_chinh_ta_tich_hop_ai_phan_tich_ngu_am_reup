
String? extractMentionQuery(String text, int cursorPosition) {
  if (cursorPosition <= 0 || text.isEmpty) {
    return null;
  }

  final end = cursorPosition.clamp(0, text.length);
  final before = text.substring(0, end);
  final atIndex = before.lastIndexOf('@');
  if (atIndex == -1) {
    return null;
  }

  if (atIndex > 0 && !RegExp(r'\s').hasMatch(before[atIndex - 1])) {
    return null;
  }

  final query = before.substring(atIndex + 1);
  if (query.contains(' ') || query.contains('\n') || query.contains('\t')) {
    return null;
  }

  return query;
}


int applyMentionSelection({
  required String text,
  required int cursorPosition,
  required String username,
}) {
  final end = cursorPosition.clamp(0, text.length);
  final before = text.substring(0, end);
  final atIndex = before.lastIndexOf('@');
  if (atIndex == -1) {
    return cursorPosition;
  }

  final suffix = text.substring(end);
  final mention = '@$username ';
  return atIndex + mention.length;
}

String applyMentionSelectionText({
  required String text,
  required int cursorPosition,
  required String username,
}) {
  final end = cursorPosition.clamp(0, text.length);
  final before = text.substring(0, end);
  final atIndex = before.lastIndexOf('@');
  if (atIndex == -1) {
    return text;
  }

  final suffix = text.substring(end);
  return '${text.substring(0, atIndex)}@$username $suffix';
}

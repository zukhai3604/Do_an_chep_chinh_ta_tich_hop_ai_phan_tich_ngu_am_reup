import 'package:flutter/material.dart';
import '../core/constants/app_colors.dart';
import '../data/models/comment_model.dart';


class CommentReplyItem {
  final CommentModel comment;
  final String replyToName;

  const CommentReplyItem({
    required this.comment,
    required this.replyToName,
  });
}

List<CommentReplyItem> flattenCommentReplies(
  List<CommentModel> replies,
  String parentUserName,
) {
  final items = <CommentReplyItem>[];

  for (final reply in replies) {
    items.add(CommentReplyItem(comment: reply, replyToName: parentUserName));
    items.addAll(flattenCommentReplies(reply.replies, reply.mentionHandle));
  }

  return items;
}


class CommentReplyThread extends StatelessWidget {
  final List<CommentReplyItem> items;
  final Widget Function(CommentModel comment, String replyToName) itemBuilder;

  const CommentReplyThread({
    super.key,
    required this.items,
    required this.itemBuilder,
  });

  static const double _gutterWidth = 22;
  static const double _lineWidth = 2;

  @override
  Widget build(BuildContext context) {
    if (items.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.only(top: 4),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SizedBox(
              width: _gutterWidth,
              child: Padding(
                padding: const EdgeInsets.only(left: 9, top: 6, bottom: 6),
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    border: Border(
                      left: BorderSide(
                        color: AppColors.accent.withOpacity(0.35),
                        width: _lineWidth,
                      ),
                    ),
                  ),
                ),
              ),
            ),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (var i = 0; i < items.length; i++) ...[
                    if (i > 0) const SizedBox(height: 6),
                    itemBuilder(items[i].comment, items[i].replyToName),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

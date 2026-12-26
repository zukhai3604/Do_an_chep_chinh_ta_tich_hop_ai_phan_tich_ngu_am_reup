import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import '../core/constants/app_colors.dart';
import '../data/models/mention_user.dart';
import '../services/api_service.dart';
import '../utils/mention_utils.dart';

class CommentInputWithMentions extends StatefulWidget {
  final TextEditingController controller;
  final FocusNode focusNode;
  final InputDecoration decoration;

  const CommentInputWithMentions({
    super.key,
    required this.controller,
    required this.focusNode,
    required this.decoration,
  });

  @override
  State<CommentInputWithMentions> createState() => _CommentInputWithMentionsState();
}

class _CommentInputWithMentionsState extends State<CommentInputWithMentions> {
  final ApiService _apiService = ApiService();
  Timer? _debounce;
  int _searchSeq = 0;
  List<MentionUser> _suggestions = [];
  bool _isSearching = false;
  String? _activeQuery;

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_onTextChanged);
  }

  @override
  void dispose() {
    _debounce?.cancel();
    widget.controller.removeListener(_onTextChanged);
    super.dispose();
  }

  void _onTextChanged() {
    final query = extractMentionQuery(
      widget.controller.text,
      widget.controller.selection.baseOffset,
    );

    _debounce?.cancel();
    if (query == null) {
      if (_suggestions.isNotEmpty || _activeQuery != null || _isSearching) {
        setState(() {
          _suggestions = [];
          _activeQuery = null;
          _isSearching = false;
        });
      }
      return;
    }

    if (query.length < 1) {
      setState(() {
        _activeQuery = query;
        _suggestions = [];
        _isSearching = false;
      });
      return;
    }

    setState(() {
      _activeQuery = query;
      _isSearching = true;
    });

    _debounce = Timer(const Duration(milliseconds: 300), () {
      _searchUsers(query);
    });
  }

  Future<void> _searchUsers(String query) async {
    final seq = ++_searchSeq;
    try {
      final response = await _apiService.get(
        '/users/search',
        queryParameters: {'q': query},
      );

      if (!mounted || seq != _searchSeq) return;

      final payload = response is Map ? response['data'] : null;
      final rawUsers = payload is Map ? payload['users'] : null;
      final users = rawUsers is List
          ? rawUsers
              .whereType<Map>()
              .map((item) => MentionUser.fromJson(Map<String, dynamic>.from(item)))
              .toList()
          : <MentionUser>[];

      setState(() {
        _suggestions = users;
        _isSearching = false;
      });
    } catch (_) {
      if (!mounted || seq != _searchSeq) return;
      setState(() {
        _suggestions = [];
        _isSearching = false;
      });
    }
  }

  void _selectSuggestion(MentionUser user) {
    final cursor = widget.controller.selection.baseOffset;
    final updatedText = applyMentionSelectionText(
      text: widget.controller.text,
      cursorPosition: cursor,
      username: user.username,
    );
    final newCursor = applyMentionSelection(
      text: widget.controller.text,
      cursorPosition: cursor,
      username: user.username,
    );

    widget.controller.value = TextEditingValue(
      text: updatedText,
      selection: TextSelection.collapsed(offset: newCursor),
    );

    setState(() {
      _suggestions = [];
      _activeQuery = null;
      _isSearching = false;
    });
    widget.focusNode.requestFocus();
  }

  @override
  Widget build(BuildContext context) {
    final showPanel = _activeQuery != null && (_isSearching || _suggestions.isNotEmpty);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (showPanel)
          Container(
            margin: const EdgeInsets.only(bottom: 8),
            constraints: const BoxConstraints(maxHeight: 180),
            decoration: BoxDecoration(
              color: AppColors.card,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: AppColors.accent.withOpacity(0.15)),
            ),
            child: _isSearching && _suggestions.isEmpty
                ? Padding(
                    padding: const EdgeInsets.all(16),
                    child: Row(
                      children: [
                        const SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        ),
                        const SizedBox(width: 12),
                        Text(
                          'Đang tìm @$_activeQuery...',
                          style: GoogleFonts.inter(fontSize: 13, color: AppColors.textSecondary),
                        ),
                      ],
                    ),
                  )
                : ListView.separated(
                    shrinkWrap: true,
                    padding: EdgeInsets.zero,
                    itemCount: _suggestions.length,
                    separatorBuilder: (_, __) => Divider(
                      height: 1,
                      color: AppColors.textSecondary.withOpacity(0.08),
                    ),
                    itemBuilder: (context, index) {
                      final user = _suggestions[index];
                      return ListTile(
                        dense: true,
                        leading: CircleAvatar(
                          radius: 16,
                          backgroundColor: AppColors.primary.withOpacity(0.12),
                          backgroundImage: user.avatarUrl != null && user.avatarUrl!.isNotEmpty
                              ? NetworkImage(user.avatarUrl!)
                              : null,
                          child: user.avatarUrl == null || user.avatarUrl!.isEmpty
                              ? Text(
                                  user.username.isNotEmpty ? user.username[0].toUpperCase() : '?',
                                  style: GoogleFonts.inter(
                                    color: AppColors.primary,
                                    fontWeight: FontWeight.bold,
                                    fontSize: 12,
                                  ),
                                )
                              : null,
                        ),
                        title: Text(
                          '@${user.username}',
                          style: GoogleFonts.inter(
                            fontSize: 14,
                            fontWeight: FontWeight.w600,
                            color: AppColors.textPrimary,
                          ),
                        ),
                        subtitle: Text(
                          user.name,
                          style: GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary),
                        ),
                        onTap: () => _selectSuggestion(user),
                      );
                    },
                  ),
          ),
        TextField(
          controller: widget.controller,
          focusNode: widget.focusNode,
          decoration: widget.decoration,
        ),
      ],
    );
  }
}

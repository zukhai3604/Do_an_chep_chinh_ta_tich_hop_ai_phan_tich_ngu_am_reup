import 'package:flutter/material.dart';
import '../data/models/comment_model.dart';
import '../services/api_service.dart';

class CommentViewModel extends ChangeNotifier {
  final ApiService _apiService = ApiService();

  List<CommentModel> _comments = [];
  List<CommentModel> get comments => _comments;

  bool _isLoading = false;
  bool get isLoading => _isLoading;

  bool _isLoadingMore = false;
  bool get isLoadingMore => _isLoadingMore;

  bool _hasMore = true;
  bool get hasMore => _hasMore;

  int _totalComments = 0;
  int get totalComments => _totalComments;

  int _currentPage = 1;

  String? _errorMessage;
  String? get errorMessage => _errorMessage;

  Future<void> fetchComments(String audioId, {bool refresh = true}) async {
    if (refresh) {
      _isLoading = true;
      _currentPage = 1;
      _hasMore = true;
      _errorMessage = null;
    } else {
      if (_isLoadingMore || !_hasMore) return;
      _isLoadingMore = true;
    }
    notifyListeners();

    try {
      final response = await _apiService.get(
        '/auth/social/audios/$audioId/comments',
        queryParameters: {'page': '$_currentPage', 'per_page': '10'},
      );

      final commentList = _extractCommentList(response);
      final parsed = commentList
          .map((c) => CommentModel.fromJson(Map<String, dynamic>.from(c as Map)))
          .toList();

      if (refresh) {
        _comments = parsed;
      } else {
        _comments = [..._comments, ...parsed];
      }

      final meta = response is Map ? response['meta'] : null;
      if (meta is Map) {
        _totalComments = (meta['total'] as num?)?.toInt() ?? _comments.length;
        final currentPage = (meta['current_page'] as num?)?.toInt() ?? _currentPage;
        final lastPage = (meta['last_page'] as num?)?.toInt() ?? currentPage;
        _hasMore = currentPage < lastPage;
        _currentPage = currentPage + 1;
      } else {
        _totalComments = _comments.length;
        _hasMore = parsed.length >= 10;
        if (_hasMore) _currentPage++;
      }
    } catch (e) {
      if (refresh) {
        _errorMessage = e.toString().replaceAll('Exception: ', '');
      }
      debugPrint('[CommentVM] Error fetching comments: $_errorMessage');
    } finally {
      _isLoading = false;
      _isLoadingMore = false;
      notifyListeners();
    }
  }

  Future<void> loadMoreComments(String audioId) => fetchComments(audioId, refresh: false);

  Future<bool> addComment(String audioId, String content, {String? parentId}) async {
    try {
      final body = {
        'content': content,
        if (parentId != null) 'parent_id': parentId,
      };

      await _apiService.post('/auth/social/audios/$audioId/comments', body);
      await fetchComments(audioId);
      return true;
    } catch (e) {
      debugPrint('[CommentVM] Error adding comment: $e');
      return false;
    }
  }

  Future<bool> updateComment(String commentId, String content, String audioId) async {
    try {
      final response = await _apiService.put('/auth/social/comments/$commentId', {
        'content': content,
      });
      if (response != null) {
        await fetchComments(audioId);
        return true;
      }
    } catch (e) {
      debugPrint('[CommentVM] Update Comment Error: $e');
    }
    return false;
  }

  Future<bool> deleteComment(String commentId, String audioId) async {
    try {
      await _apiService.delete('/auth/social/comments/$commentId');
      await fetchComments(audioId);
      return true;
    } catch (e) {
      debugPrint('[CommentVM] Delete Comment Error: $e');
    }
    return false;
  }

  Future<bool> reportComment({
    required String commentId,
    required String reason,
    String? description,
  }) async {
    try {
      final body = {
        'reportable_type': 'comment',
        'reportable_id': commentId,
        'reason': reason,
        if (description != null) 'description': description,
      };
      await _apiService.post('/auth/social/reports', body);
      return true;
    } catch (e) {
      debugPrint('[CommentVM] Report comment error: $e');
      return false;
    }
  }

  List<dynamic> _extractCommentList(dynamic response) {
    if (response is List) {
      return response;
    }

    if (response is! Map) {
      return const [];
    }

    final data = response['data'];
    if (data is List) {
      return data;
    }

    if (data is Map && data['data'] is List) {
      return data['data'] as List;
    }

    return const [];
  }
}

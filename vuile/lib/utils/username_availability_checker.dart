import 'dart:async';

import 'username_validator.dart';

enum UsernameAvailabilityStatus {
  idle,
  checking,
  available,
  taken,
  error,
}


class UsernameAvailabilityChecker {
  Timer? _debounceTimer;
  int _sequence = 0;

  static const defaultDebounce = Duration(milliseconds: 500);

  void dispose() {
    _debounceTimer?.cancel();
  }

  void cancelPending() {
    _debounceTimer?.cancel();
  }


  void scheduleCheck({
    required String value,
    required String Function() getCurrentValue,
    required Future<bool> Function(String username) checkAvailable,
    required void Function(UsernameAvailabilityStatus status, String checkedValue) onUpdate,
    Duration debounce = defaultDebounce,
    String? unchangedUsername,
  }) {
    _debounceTimer?.cancel();
    _sequence++;
    _prepareLocalState(value, unchangedUsername, onUpdate);

    final trimmed = value.trim();
    final localError = UsernameValidator.validate(trimmed);
    if (localError != null) return;
    if (unchangedUsername != null && trimmed == unchangedUsername.trim()) return;

    _debounceTimer = Timer(debounce, () {
      unawaited(_runCheck(
        trimmed: trimmed,
        getCurrentValue: getCurrentValue,
        checkAvailable: checkAvailable,
        onUpdate: onUpdate,
      ));
    });
  }


  Future<UsernameAvailabilityStatus> checkNow({
    required String value,
    required String Function() getCurrentValue,
    required Future<bool> Function(String username) checkAvailable,
    required void Function(UsernameAvailabilityStatus status, String checkedValue) onUpdate,
    String? unchangedUsername,
  }) {
    cancelPending();
    _prepareLocalState(value, unchangedUsername, onUpdate);

    final trimmed = value.trim();
    final localError = UsernameValidator.validate(trimmed);
    if (localError != null) {
      return Future.value(UsernameAvailabilityStatus.idle);
    }
    if (unchangedUsername != null && trimmed == unchangedUsername.trim()) {
      return Future.value(UsernameAvailabilityStatus.available);
    }

    return _runCheck(
      trimmed: trimmed,
      getCurrentValue: getCurrentValue,
      checkAvailable: checkAvailable,
      onUpdate: onUpdate,
    );
  }

  void _prepareLocalState(
    String value,
    String? unchangedUsername,
    void Function(UsernameAvailabilityStatus status, String checkedValue) onUpdate,
  ) {
    final trimmed = value.trim();
    final localError = UsernameValidator.validate(trimmed);
    if (localError != null) {
      onUpdate(UsernameAvailabilityStatus.idle, trimmed);
      return;
    }
    if (unchangedUsername != null && trimmed == unchangedUsername.trim()) {
      onUpdate(UsernameAvailabilityStatus.available, trimmed);
      return;
    }
    onUpdate(UsernameAvailabilityStatus.checking, trimmed);
  }

  Future<UsernameAvailabilityStatus> _runCheck({
    required String trimmed,
    required String Function() getCurrentValue,
    required Future<bool> Function(String username) checkAvailable,
    required void Function(UsernameAvailabilityStatus status, String checkedValue) onUpdate,
  }) async {
    final seq = ++_sequence;

    try {
      final available = await checkAvailable(trimmed);
      if (!_shouldApplyResult(seq, trimmed, getCurrentValue)) {
        return UsernameAvailabilityStatus.checking;
      }
      final status =
          available ? UsernameAvailabilityStatus.available : UsernameAvailabilityStatus.taken;
      onUpdate(status, trimmed);
      return status;
    } catch (_) {
      if (!_shouldApplyResult(seq, trimmed, getCurrentValue)) {
        return UsernameAvailabilityStatus.checking;
      }
      onUpdate(UsernameAvailabilityStatus.error, trimmed);
      return UsernameAvailabilityStatus.error;
    }
  }

  bool _shouldApplyResult(int seq, String trimmed, String Function() getCurrentValue) {
    if (seq != _sequence) return false;
    return getCurrentValue().trim() == trimmed;
  }
}

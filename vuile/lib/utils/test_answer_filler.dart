import 'dart:math';

import '../core/constants/cloze_level.dart';
import '../data/models/audio_model.dart';
import 'test_error_mode.dart';


class TestAnswerFiller {
  static const accuracySteps = [0.0, 0.2, 0.4, 0.6, 0.8, 1.0];

  static Map<int, String> generate({
    required AudioModel audio,
    required bool isEasyMode,
    required double correctRatio,
    TestErrorMode mode = TestErrorMode.mixed,
    Random? random,
  }) {
    final rng = random ?? Random();
    final levelKey = isEasyMode ? ClozeLevel.easy : ClozeLevel.hard;
    final indexes = audio.blankIndexesForLevel(levelKey)..sort();
    final result = <int, String>{};

    for (final index in indexes) {
      if (index < 0 || index >= audio.tokens.length) continue;

      final target = audio.tokens[index].target;
      final core = _coreWord(target);

      if (core.isEmpty) {
        result[index] = '';
        continue;
      }

      if (rng.nextDouble() < correctRatio.clamp(0.0, 1.0)) {
        result[index] = core;
        continue;
      }

      result[index] = _wrongAnswer(core, mode, rng);
    }

    return result;
  }

  static String _wrongAnswer(String core, TestErrorMode mode, Random rng) {
    switch (mode) {
      case TestErrorMode.grammar:
        return _grammarWrong(core);
      case TestErrorMode.missing:
        return '';
      case TestErrorMode.spelling:
        return _spellingWrong(core);
      case TestErrorMode.mixed:
        final roll = rng.nextDouble();
        if (roll < 0.35) return '';
        if (roll < 0.70) return _grammarWrong(core);
        return _spellingWrong(core);
    }
  }

  static String _coreWord(String target) {
    final match = RegExp(r"^[^\w']*(.*?)[^\w']*$").firstMatch(target.trim());
    final core = match?.group(1);
    return (core != null && core.isNotEmpty) ? core : target.trim();
  }

  static String _grammarWrong(String word) {
    final lower = word.toLowerCase();

    if (lower.endsWith('ies') && lower.length > 4) {
      return '${word.substring(0, word.length - 3)}y';
    }
    if (lower.endsWith('es') && lower.length > 3) {
      return word.substring(0, word.length - 2);
    }
    if (lower.endsWith('s') && lower.length > 2 && !lower.endsWith('ss')) {
      return word.substring(0, word.length - 1);
    }
    if (lower.endsWith('ed') && lower.length > 3) {
      var stem = word.substring(0, word.length - 2);
      if (stem.endsWith('i')) {
        stem = '${stem.substring(0, stem.length - 1)}y';
      }
      return stem;
    }
    if (lower.endsWith('ing') && lower.length > 4) {
      var stem = word.substring(0, word.length - 3);
      if (stem.endsWith('i')) {
        stem = '${stem.substring(0, stem.length - 1)}e';
      }
      return stem;
    }

    return _spellingWrong(word);
  }

  static String _spellingWrong(String word) {
    if (word.length <= 3) {
      return '${word}x';
    }
    if (word.endsWith('ly')) {
      return '${word.substring(0, word.length - 2)}l';
    }
    if (word.endsWith('ful')) {
      return '${word}l';
    }
    return '${word.substring(0, word.length - 1)}l';
  }
}

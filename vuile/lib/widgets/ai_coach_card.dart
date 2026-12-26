import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import '../core/constants/app_colors.dart';
import '../core/utils/ipa_display_parser.dart';
import '../data/models/ai_coach_model.dart';
import 'ipa_display_block.dart';

class AiCoachCard extends StatelessWidget {
  final AiCoachModel coachData;

  const AiCoachCard({super.key, required this.coachData});

  TextStyle get _sectionTitle => GoogleFonts.inter(
        fontSize: 14,
        fontWeight: FontWeight.bold,
        color: AppColors.textPrimary,
      );

  TextStyle get _body => GoogleFonts.inter(
        fontSize: 13,
        color: AppColors.textPrimary,
        height: 1.45,
      );

  TextStyle get _secondary => GoogleFonts.inter(
        fontSize: 13,
        color: AppColors.textSecondary,
        height: 1.45,
      );

  TextStyle get _caption => GoogleFonts.inter(
        fontSize: 12,
        color: AppColors.textSecondary,
        height: 1.4,
      );

  TextStyle get _badge => GoogleFonts.inter(
        fontSize: 11,
        fontWeight: FontWeight.w600,
        color: AppColors.primary,
      );

  static const _typingPatternIds = {
    'final_letter_typo',
    'spelling_errors',
    'spelling',
    'truncated_typing',
  };

  int _patternTotalForIds(Set<String> ids) {
    return coachData.listeningPatterns
        .where((p) => ids.contains(p.id))
        .fold(0, (sum, p) => sum + (p.totalErrors > 0 ? p.totalErrors : p.count));
  }

  String _representativeSubtitle(int shown, int patternTotal) {
    if (patternTotal > shown) {
      return '$shown tiêu biểu · tổng $patternTotal lỗi trong bài';
    }
    return '$shown lỗi tiêu biểu';
  }

  @override
  Widget build(BuildContext context) {
    final listeningErrors = coachData.listeningErrors.isNotEmpty
        ? coachData.listeningErrors
        : coachData.misheardAnalysis
            .where((e) => !e.isBlank && e.listeningVsTyping != 'typing')
            .toList();
    final typingErrors = coachData.typingErrors.isNotEmpty
        ? coachData.typingErrors
        : coachData.misheardAnalysis
            .where((e) => !e.isBlank && e.listeningVsTyping == 'typing')
            .toList();
    final legacyTyped = coachData.misheardAnalysis.where((e) => !e.isBlank).toList();
    final showLegacyTyped = listeningErrors.isEmpty && typingErrors.isEmpty && legacyTyped.isNotEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _buildHeroAssessment(context),
        if (coachData.strengths.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.thumb_up_outlined,
            title: 'Điểm mạnh',
            initiallyExpanded: true,
            child: Column(
              children: coachData.strengths.map(_buildStrengthRow).toList(),
            ),
          ),
        ],
        if (coachData.pronunciationAnalysis.isNotEmpty
            || coachData.connectedSpeechNotes.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.record_voice_over_outlined,
            title: 'Phân tích ngữ âm',
            initiallyExpanded: true,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (coachData.pronunciationAnalysis.isNotEmpty) ...[
                  ...coachData.pronunciationAnalysis.map(_buildPronunciationAnalysisCard),
                  if (coachData.connectedSpeechNotes.isNotEmpty) const SizedBox(height: 10),
                ],
                if (coachData.connectedSpeechNotes.isNotEmpty) ...[
                  Text('Nối âm & nói nhanh', style: _badge),
                  const SizedBox(height: 6),
                  ...coachData.connectedSpeechNotes.map(_buildPhoneticsRow),
                ],
              ],
            ),
          ),
        ],
        if (coachData.listeningPatterns.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.hub_outlined,
            title: 'Nhóm lỗi chính',
            subtitle: '${coachData.listeningPatterns.length} nhóm trong bài này',
            initiallyExpanded: true,
            child: Column(
              children: coachData.listeningPatterns.map((p) => _PatternCard(pattern: p)).toList(),
            ),
          ),
        ],
        if (listeningErrors.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.hearing_outlined,
            title: 'Lỗi nghe',
            subtitle: _representativeSubtitle(
              listeningErrors.length,
              _patternTotalForIds(coachData.listeningPatterns
                  .map((p) => p.id)
                  .where((id) => !_typingPatternIds.contains(id))
                  .toSet()),
            ),
            initiallyExpanded: true,
            child: Column(
              children: listeningErrors.map(_buildTypedErrorCard).toList(),
            ),
          ),
        ],
        if (typingErrors.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.keyboard_outlined,
            title: 'Lỗi gõ',
            subtitle: _representativeSubtitle(
              typingErrors.length,
              _patternTotalForIds(_typingPatternIds),
            ),
            initiallyExpanded: true,
            child: Column(
              children: typingErrors.map(_buildTypedErrorCard).toList(),
            ),
          ),
        ],
        if (showLegacyTyped) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.edit_note_outlined,
            title: 'Lỗi bạn gõ sai',
            subtitle: '${legacyTyped.length} lỗi tiêu biểu',
            child: Column(
              children: legacyTyped.map(_buildTypedErrorCard).toList(),
            ),
          ),
        ],
        if (coachData.blankWordAnalysis.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.hearing_disabled_outlined,
            title: 'Từ học thuật / khó nghe bỏ trống',
            child: Column(
              children: coachData.blankWordAnalysis.map(_buildBlankWordCard).toList(),
            ),
          ),
        ],
        if (coachData.practicePlan.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.route_outlined,
            title: 'Luyện ngay',
            accent: true,
            initiallyExpanded: true,
            child: Column(
              children: List.generate(coachData.practicePlan.length, (idx) {
                return Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Container(
                        margin: const EdgeInsets.only(top: 2),
                        width: 22,
                        height: 22,
                        decoration: const BoxDecoration(color: AppColors.primary, shape: BoxShape.circle),
                        alignment: Alignment.center,
                        child: Text(
                          '${idx + 1}',
                          style: GoogleFonts.inter(color: Colors.white, fontSize: 11, fontWeight: FontWeight.bold),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(coachData.practicePlan[idx], style: _body),
                      ),
                    ],
                  ),
                );
              }),
            ),
          ),
        ],
        if (coachData.academicWords.isNotEmpty || coachData.vocabularyHighlights.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.menu_book_outlined,
            title: 'Từ học thuật / khó trong bài',
            child: Column(
              children: coachData.academicWords.isNotEmpty
                  ? coachData.academicWords.map(_buildAcademicWordCard).toList()
                  : coachData.vocabularyHighlights.map(_buildVocabularyCard).toList(),
            ),
          ),
        ],
        if (coachData.grammarHighlights.isNotEmpty) ...[
          const SizedBox(height: 16),
          _buildExpandableSection(
            context,
            icon: Icons.spellcheck_outlined,
            title: 'Ngữ pháp trong bài',
            child: Column(
              children: coachData.grammarHighlights.map(_buildGrammarHighlightCard).toList(),
            ),
          ),
        ],
      ],
    );
  }

  Widget _buildHeroAssessment(BuildContext context) {
    final diagnosis = coachData.diagnosisSummary;
    final showDiagnosis = diagnosis.diagnosis.isNotEmpty || diagnosis.gapsNotSeen.isNotEmpty;

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: [
            AppColors.primary.withOpacity(0.08),
            AppColors.accent.withOpacity(0.06),
          ],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: AppColors.primary.withOpacity(0.12)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (showDiagnosis) ...[
            Text(
              'Chẩn đoán',
              style: GoogleFonts.inter(fontSize: 12, fontWeight: FontWeight.w700, color: AppColors.primary),
            ),
            const SizedBox(height: 10),
            ...diagnosis.diagnosis.map(
              (line) => Padding(
                padding: const EdgeInsets.only(bottom: 6),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('• ', style: _body.copyWith(color: AppColors.primary, fontWeight: FontWeight.bold)),
                    Expanded(child: Text(line, style: _body.copyWith(fontWeight: FontWeight.w500))),
                  ],
                ),
              ),
            ),
            if (diagnosis.gapsNotSeen.isNotEmpty) ...[
              const SizedBox(height: 8),
              ...diagnosis.gapsNotSeen.map(
                (line) => Padding(
                  padding: const EdgeInsets.only(bottom: 4),
                  child: Text(line, style: _caption.copyWith(color: AppColors.textSecondary)),
                ),
              ),
            ],
          ] else ...[
            Text(
              'Tổng quan',
              style: GoogleFonts.inter(fontSize: 12, fontWeight: FontWeight.w700, color: AppColors.primary),
            ),
            const SizedBox(height: 8),
            Text(coachData.overallAssessment, style: _body.copyWith(fontWeight: FontWeight.w500)),
          ],
          if (coachData.overallAssessment.isNotEmpty && showDiagnosis) ...[
            const SizedBox(height: 10),
            Text(coachData.overallAssessment, style: _secondary),
          ],
          if (coachData.learningVictoriesAssessment.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text(coachData.learningVictoriesAssessment, style: _secondary),
          ],
          if (coachData.recurringMistakesAssessment.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(coachData.recurringMistakesAssessment, style: _secondary),
          ],
        ],
      ),
    );
  }

  Widget _buildExpandableSection(
    BuildContext context, {
    required IconData icon,
    required String title,
    String? subtitle,
    required Widget child,
    bool accent = false,
    bool initiallyExpanded = false,
  }) {
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: accent ? AppColors.primary.withOpacity(0.03) : Colors.white.withOpacity(0.55),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(
          color: accent ? AppColors.primary.withOpacity(0.14) : AppColors.accent.withOpacity(0.15),
        ),
      ),
      child: Theme(
        data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
        child: ExpansionTile(
          initiallyExpanded: initiallyExpanded,
          tilePadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
          childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          leading: Icon(icon, size: 20, color: accent ? AppColors.primary : AppColors.textSecondary),
          title: Text(title, style: _sectionTitle),
          subtitle: subtitle != null
              ? Text(subtitle, style: _caption)
              : null,
          children: [child],
        ),
      ),
    );
  }

  Widget _buildPhoneticsRow(String note) {
    String pairLabel = '';
    String body = note;
    final colonIdx = note.indexOf(': ');
    if (colonIdx > 0 && note.contains('→')) {
      pairLabel = note.substring(0, colonIdx).trim();
      body = note.substring(colonIdx + 2).trim();
    }

    final ipa = IpaDisplayParser.parse(phoneticNote: body);

    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.graphic_eq, size: 16, color: AppColors.accent),
          const SizedBox(width: 8),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (pairLabel.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 4),
                    child: Text(
                      pairLabel,
                      style: _body.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ),
                if (!ipa.isEmpty)
                  IpaDisplayBlock(data: ipa, sectionTitle: '')
                else
                  Text(body, style: _secondary),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStrengthRow(String s) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.check_circle_outline, size: 16, color: AppColors.primary),
          const SizedBox(width: 8),
          Expanded(
            child: Text(s, style: _body),
          ),
        ],
      ),
    );
  }

  Widget _buildTypedErrorCard(MisheardWord item) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white.withOpacity(0.55),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: AppColors.accent.withOpacity(0.15)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Bạn gõ', style: _caption),
                    Text(
                      item.actual,
                      style: _body.copyWith(fontWeight: FontWeight.bold, color: AppColors.primary),
                    ),
                  ],
                ),
              ),
              Icon(Icons.arrow_forward_rounded, size: 16, color: AppColors.textSecondary),
              const SizedBox(width: 8),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Đúng', style: _caption),
                    Text(
                      item.expected,
                      style: _body.copyWith(fontWeight: FontWeight.bold),
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (item.categoryDisplay.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(item.categoryDisplay, style: _badge),
          ],
          if (item.contextPhrase.isNotEmpty) ...[
            const SizedBox(height: 6),
            _labelValue('Trong câu:', '"${item.contextPhrase}"', monospace: true),
          ],
          if (item.displayNote.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(item.displayNote, style: _secondary),
          ],
          if (!item.ipaDisplay.isEmpty) ...[
            const SizedBox(height: 8),
            IpaDisplayBlock(data: item.ipaDisplay),
          ] else if (item.phoneticNote.isNotEmpty && item.ipaDisplay.isEmpty && item.displayNote != item.phoneticNote) ...[
            const SizedBox(height: 6),
            Text(IpaDisplayLabels.normalizeUserFacingLabels(item.phoneticNote), style: _secondary),
          ],
          if (item.grammarNote.isNotEmpty) ...[
            const SizedBox(height: 6),
            _labelValue('Ngữ pháp:', item.grammarNote),
          ],
        ],
      ),
    );
  }

  Widget _buildBlankWordCard(MisheardWord item) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.primary.withOpacity(0.04),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: AppColors.primary.withOpacity(0.1)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: AppColors.primary.withOpacity(0.1),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text('(trống)', style: _badge),
              ),
              const SizedBox(width: 8),
              Icon(Icons.arrow_forward_rounded, size: 14, color: AppColors.textSecondary),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  item.expected,
                  style: _body.copyWith(fontWeight: FontWeight.bold),
                ),
              ),
            ],
          ),
          if (item.categoryDisplay.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(item.categoryDisplay, style: _badge),
          ],
          if (item.displayNote.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(item.displayNote, style: _secondary),
          ],
          if (!item.ipaDisplay.isEmpty) ...[
            const SizedBox(height: 8),
            IpaDisplayBlock(data: item.ipaDisplay),
          ] else if (item.phoneticNote.isNotEmpty &&
              item.displayNote != item.phoneticNote) ...[
            const SizedBox(height: 6),
            Text(IpaDisplayLabels.normalizeUserFacingLabels(item.phoneticNote), style: _secondary),
          ],
        ],
      ),
    );
  }

  Widget _buildGrammarHighlightCard(GrammarHighlight item) {
    final sentence = item.exampleInAudio.trim();
    final focus = item.focusPoint.trim().isNotEmpty
        ? item.focusPoint.trim()
        : item.grammarClause.trim();
    final sectionLabel = _body.copyWith(fontWeight: FontWeight.w700, fontSize: 12, color: AppColors.primary);

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.card.withOpacity(0.35),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(item.title, style: _body.copyWith(fontWeight: FontWeight.bold)),
          if (item.formula.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Công thức', style: sectionLabel),
            const SizedBox(height: 4),
            Text(
              _displayGrammarFormula(item.formula),
              style: _body.copyWith(fontSize: 13, fontWeight: FontWeight.w600, height: 1.5),
            ),
          ],
          if (sentence.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Câu trong bài', style: sectionLabel),
            const SizedBox(height: 6),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              decoration: BoxDecoration(
                color: AppColors.primary.withOpacity(0.12),
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: AppColors.primary.withOpacity(0.22)),
              ),
              child: _richGrammarText(
                sentence,
                focus,
                _body.copyWith(fontSize: 13, height: 1.5),
                _body.copyWith(
                  fontSize: 13,
                  height: 1.5,
                  fontWeight: FontWeight.bold,
                  decoration: TextDecoration.underline,
                  decorationColor: AppColors.primary,
                  decorationThickness: 1.5,
                  color: AppColors.primary,
                ),
              ),
            ),
          ],
          if (item.errorLinkNote.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(item.errorLinkNote, style: _secondary.copyWith(fontSize: 12, height: 1.4)),
          ],
        ],
      ),
    );
  }

  Widget _buildPronunciationAnalysisCard(PronunciationAnalysis item) {
    final analysisSegments = _pronunciationAnalysisSegments(item);
    final ipaBlock = IpaDisplayData(lines: item.ipaDisplay.lines);

    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.primary.withOpacity(0.04),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(item.word, style: _body.copyWith(fontWeight: FontWeight.w700)),
          if (item.actual.isNotEmpty) ...[
            const SizedBox(height: 4),
            _labelValue('Bạn gõ:', item.actual),
          ],
          if (ipaBlock.hasIpa) ...[
            const SizedBox(height: 8),
            IpaDisplayBlock(data: ipaBlock),
          ],
          if (item.contextLeft.isNotEmpty || item.contextRight.isNotEmpty) ...[
            const SizedBox(height: 6),
            _labelValue(
              'Ngữ cảnh:',
              [
                if (item.contextLeft.isNotEmpty) item.contextLeft,
                item.word,
                if (item.contextRight.isNotEmpty) item.contextRight,
              ].join(' '),
            ),
          ] else if (item.sentenceSpan.isNotEmpty) ...[
            const SizedBox(height: 6),
            _labelValue('Nghe trong câu:', '"${item.sentenceSpan}"'),
          ],
          if (item.sentenceLinkingNote.isNotEmpty) ...[
            const SizedBox(height: 6),
            _labelValue('Vì sao khó nghe:', item.sentenceLinkingNote),
          ],
          if (item.listeningVsTypingLabel.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(item.listeningVsTypingLabel, style: _badge),
          ],
          if (analysisSegments.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text('Phân tích:', style: _badge),
            const SizedBox(height: 4),
            ...analysisSegments.map(
              (segment) => Padding(
                padding: const EdgeInsets.only(bottom: 6),
                child: Text(segment, style: _secondary),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildAcademicWordCard(AcademicWord item) {
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.primary.withOpacity(0.04),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(item.word, style: _body.copyWith(fontWeight: FontWeight.w700)),
          if (item.meaning.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(item.meaning, style: _secondary),
          ],
          if (item.ipaDisplay.hasIpa) ...[
            const SizedBox(height: 8),
            IpaDisplayBlock(data: item.ipaDisplay),
          ],
          if (item.whyHardToHear.isNotEmpty) ...[
            const SizedBox(height: 6),
            _labelValue('Vì sao khó nghe:', item.whyHardToHear),
          ],
          if (item.exampleInAudio.isNotEmpty) ...[
            const SizedBox(height: 6),
            _labelValue('Trong bài:', item.exampleInAudio),
          ],
        ],
      ),
    );
  }

  Widget _buildVocabularyCard(VocabularyHighlight item) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.primary.withOpacity(0.04),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(
                  item.word,
                  style: _body.copyWith(fontWeight: FontWeight.bold),
                  softWrap: true,
                ),
              ),
            ],
          ),
          if (item.wordTypeLabel.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(item.wordTypeLabel, style: _badge),
          ],
          if (!item.ipaDisplay.isEmpty) ...[
            const SizedBox(height: 6),
            IpaDisplayBlock(data: item.ipaDisplay),
          ],
          if (item.meaning.isNotEmpty) ...[
            const SizedBox(height: 4),
            _labelValue('Nghĩa:', item.meaning),
          ],
          if (item.userTyped.isNotEmpty) ...[
            const SizedBox(height: 4),
            _labelValue('Bạn gõ:', item.userTyped),
          ],
          if (item.whyHardToHear.isNotEmpty) ...[
            const SizedBox(height: 4),
            _labelValue('Vì sao khó nghe:', item.whyHardToHear),
          ],
        ],
      ),
    );
  }

  Widget _richGrammarText(String text, String focus, TextStyle base, TextStyle focusStyle) {
    if (focus.isEmpty) {
      return Text(text, style: base);
    }

    final index = text.toLowerCase().indexOf(focus.toLowerCase());
    if (index < 0) {
      return Text(text, style: base);
    }

    final before = text.substring(0, index);
    final match = text.substring(index, index + focus.length);
    final after = text.substring(index + focus.length);

    return RichText(
      text: TextSpan(
        style: base,
        children: [
          TextSpan(text: before),
          TextSpan(text: match, style: focusStyle),
          TextSpan(text: after),
        ],
      ),
    );
  }

  Widget _labelValue(String label, String value, {bool monospace = false}) {
    return RichText(
      text: TextSpan(
        style: _caption,
        children: [
          TextSpan(text: '$label ', style: _body.copyWith(fontWeight: FontWeight.w600, fontSize: 12)),
          TextSpan(
            text: value,
            style: monospace
                ? _caption.copyWith(fontFamily: 'monospace', fontSize: 11)
                : _secondary.copyWith(fontSize: 12),
          ),
        ],
      ),
    );
  }

  List<String> _pronunciationAnalysisSegments(PronunciationAnalysis item) {
    final segments = <String>[];
    void add(String value) {
      final text = value.trim();
      if (text.isEmpty) {
        return;
      }
      if (segments.any((existing) => _sameLearnerCopy(existing, text))) {
        return;
      }
      segments.add(text);
    }

    add(item.analysis);
    add(item.sentenceLinkingNote);
    add(item.listeningHint);
    add(item.listeningAcousticTip);
    add(item.spellingPhoneticTip);

    return segments;
  }

  bool _sameLearnerCopy(String left, String right) {
    String norm(String value) => value.trim().toLowerCase().replaceAll(RegExp(r'\s+'), ' ');
    final a = norm(left);
    final b = norm(right);
    if (a.isEmpty || b.isEmpty) {
      return false;
    }
    return a == b || a.contains(b) || b.contains(a);
  }

  String _displayGrammarFormula(String formula) {
    final lines = formula.split('\n').map((line) {
      var trimmed = line.trim();
      trimmed = trimmed.replaceFirst(RegExp(r'^Công thức:\s*', caseSensitive: false), '');
      return trimmed;
    }).where((line) => line.isNotEmpty).toList();
    return lines.join('\n');
  }
}

class _PatternCard extends StatefulWidget {
  final ListeningPattern pattern;

  const _PatternCard({required this.pattern});

  @override
  State<_PatternCard> createState() => _PatternCardState();
}

class _PatternCardState extends State<_PatternCard> {
  bool _expanded = false;

  ListeningPattern get pattern => widget.pattern;

  List<String> get _representative =>
      pattern.representativeExamples.isNotEmpty ? pattern.representativeExamples : pattern.examples;

  List<String> get _all => pattern.allExamples.isNotEmpty ? pattern.allExamples : pattern.examples;

  int get _totalErrors => pattern.totalErrors > 0 ? pattern.totalErrors : pattern.count;

  int get _hiddenCount => (_totalErrors - _representative.length).clamp(0, _totalErrors);

  List<String> get _visibleExamples => _expanded ? _all : _representative;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.primary.withOpacity(0.04),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: AppColors.primary.withOpacity(0.1)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  pattern.title,
                  style: GoogleFonts.inter(fontSize: 13, fontWeight: FontWeight.bold),
                ),
              ),
              if (_totalErrors > 0)
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                  decoration: BoxDecoration(
                    color: AppColors.accent.withOpacity(0.18),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Text(
                    '$_totalErrors lần',
                    style: GoogleFonts.inter(fontSize: 10, fontWeight: FontWeight.bold),
                  ),
                ),
            ],
          ),
          if (_visibleExamples.isNotEmpty) ...[
            const SizedBox(height: 8),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: _visibleExamples
                  .map((e) => Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(8)),
                        child: Text(
                          e,
                          style: GoogleFonts.inter(fontSize: 11, color: AppColors.textSecondary)
                              .copyWith(fontFamily: 'monospace'),
                        ),
                      ))
                  .toList(),
            ),
            if (_hiddenCount > 0)
              TextButton(
                onPressed: () => setState(() => _expanded = !_expanded),
                style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: Size.zero, tapTargetSize: MaterialTapTargetSize.shrinkWrap),
                child: Text(
                  _expanded ? 'Thu gọn' : '+$_hiddenCount lỗi nữa',
                  style: GoogleFonts.inter(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.primary),
                ),
              ),
          ],
          if (pattern.whyItHappens.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              pattern.whyItHappens,
              style: GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary, height: 1.45),
            ),
          ],
          if (pattern.pronunciationNote.isNotEmpty) ...[
            const SizedBox(height: 6),
            _buildPatternPronunciationNote(pattern.pronunciationNote),
          ],
          if (pattern.grammarNote.isNotEmpty) ...[
            const SizedBox(height: 6),
            _PatternNote(label: 'Ngữ pháp', text: pattern.grammarNote),
          ],
          if (pattern.listeningStrategy.isNotEmpty) ...[
            const SizedBox(height: 6),
            _PatternNote(label: 'Cách luyện', text: pattern.listeningStrategy, bold: true),
          ],
        ],
      ),
    );
  }
  Widget _buildPatternPronunciationNote(String text) {
    final data = IpaDisplayParser.parse(phoneticNote: text);
    if (data.isEmpty) {
      return const SizedBox.shrink();
    }

    final labelStyle = GoogleFonts.inter(
      fontSize: 12,
      fontWeight: FontWeight.bold,
      color: AppColors.textPrimary,
    );
    final bodyStyle = GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary, height: 1.4);
    final hint = _normalizePatternPairLine(data.listeningHint);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Ngữ âm:', style: labelStyle),
        const SizedBox(height: 4),
        if (hint.isNotEmpty) ...[
          _buildPatternPairRichText(hint, bodyStyle),
          if (data.hasIpa) const SizedBox(height: 6),
        ],
        if (data.hasIpa) IpaDisplayBlock(data: data, sectionTitle: ''),
      ],
    );
  }

  String _normalizePatternPairLine(String line) {
    final trimmed = line.trim();
    if (trimmed.isEmpty) {
      return '';
    }
    final duplicate = RegExp(r'^([^→]+→[^:]+):\s*\1:\s*(.+)$').firstMatch(trimmed);
    if (duplicate != null) {
      return '${duplicate.group(1)!}: ${duplicate.group(2)!}';
    }
    return trimmed;
  }

  Widget _buildPatternPairRichText(String line, TextStyle bodyStyle) {
    final colonIdx = line.indexOf(': ');
    if (colonIdx > 0 && line.contains('→')) {
      final pair = line.substring(0, colonIdx).trim();
      final hint = line.substring(colonIdx + 2).trim();
      return RichText(
        text: TextSpan(
          style: bodyStyle,
          children: [
            TextSpan(
              text: '$pair: ',
              style: const TextStyle(fontWeight: FontWeight.w600, color: AppColors.textPrimary),
            ),
            TextSpan(text: hint),
          ],
        ),
      );
    }
    return Text(line, style: bodyStyle);
  }
}

class _PatternNote extends StatelessWidget {
  final String label;
  final String text;
  final bool bold;

  const _PatternNote({required this.label, required this.text, this.bold = false});

  @override
  Widget build(BuildContext context) {
    return RichText(
      text: TextSpan(
        style: GoogleFonts.inter(fontSize: 12, color: AppColors.textSecondary, height: 1.4),
        children: [
          TextSpan(text: '$label: ', style: const TextStyle(fontWeight: FontWeight.bold, color: AppColors.textPrimary)),
          TextSpan(
            text: text,
            style: TextStyle(
              color: bold ? AppColors.textPrimary : AppColors.textSecondary,
              fontWeight: bold ? FontWeight.w500 : FontWeight.normal,
            ),
          ),
        ],
      ),
    );
  }
}

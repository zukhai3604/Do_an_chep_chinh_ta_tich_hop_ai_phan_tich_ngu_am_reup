<?php

namespace App\Services\Audio;


final class AlignmentTokenDisplay
{

    public static function resolve(array $token): array
    {
        $word = (string) ($token['o'] ?? '');
        $type = (string) ($token['t'] ?? '');

        if ($word === "\n") {
            return ['class' => '', 'style' => '', 'title' => null, 'kind' => 'newline'];
        }

        if ($type === 'space') {
            return ['class' => '', 'style' => '', 'title' => null, 'kind' => 'space'];
        }

        if ($type === 'punctuation') {
            return [
                'class' => 'text-slate-400 dark:text-slate-600',
                'style' => 'color: #94a3b8;',
                'title' => null,
                'kind' => 'punctuation',
            ];
        }

        $contentMatch = (string) ($token['content_match'] ?? '');
        $timingSource = (string) ($token['timing_source'] ?? '');
        $p = $token['p'] ?? null;
        $heard = (string) ($token['whisper_heard'] ?? '');

        if ($contentMatch === 'mismatch') {
            $title = $heard !== ''
                ? "Nội dung lệch — Whisper nghe: {$heard}"
                : 'Nội dung lệch so với Whisper.';

            return [
                'class' => 'font-black',
                'style' => 'color: #e11d48; background-color: rgba(244, 63, 94, 0.12); border-bottom: 2px solid #ef4444; font-weight: 800; display: inline; padding: 2px 4px; margin: 0 1px; border-radius: 4px;',
                'title' => $title,
                'kind' => 'content_mismatch',
            ];
        }

        if ($timingSource === 'interpolated') {
            return [
                'class' => 'font-bold',
                'style' => 'color: #c2410c; background-color: rgba(251, 146, 60, 0.14); border-bottom: 2px solid #f97316; font-weight: 700; display: inline; padding: 2px 4px; margin: 0 1px; border-radius: 4px;',
                'title' => 'Timeline ước — chưa gắn được timing Whisper.',
                'kind' => 'interpolated',
            ];
        }

        $core = trim((string) ($token['core'] ?? $word));
        if (AlignmentConfidenceHelper::shouldFlagLowConfidence($core, $p !== null ? (float) $p : null)) {
            return [
                'class' => 'font-bold',
                'style' => 'color: #d97706; background-color: rgba(245, 158, 11, 0.12); border-bottom: 1px solid #f59e0b; font-weight: 700; display: inline; padding: 2px 4px; margin: 0 1px; border-radius: 4px;',
                'title' => 'AI chỉ nghe được ' . round((float) $p * 100) . '% độ rõ.',
                'kind' => 'low_confidence',
            ];
        }

        return [
            'class' => 'text-slate-800 dark:text-slate-200 font-medium',
            'style' => '',
            'title' => null,
            'kind' => 'ok',
        ];
    }
}

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $exerciseTitle }} — Bài tập Cloze</title>
    <meta name="description" content="Bài tập điền từ (Cloze) - {{ $exerciseTitle }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .cloze-input {
            transition: all 0.2s ease;
            caret-color: #6366f1;
        }
        .cloze-input:focus {
            background: rgba(99, 102, 241, 0.04);
            border-color: #6366f1;
            box-shadow: 0 2px 0 0 #6366f1;
        }
        .cloze-input::placeholder {
            color: #c7c7cc;
            font-style: italic;
        }
        .cloze-input.correct {
            border-color: #22c55e;
            background: #f0fdf4;
            color: #15803d;
            box-shadow: 0 2px 0 0 #22c55e;
        }
        .cloze-input.wrong {
            border-color: #ef4444;
            background: #fef2f2;
            color: #b91c1c;
            box-shadow: 0 2px 0 0 #ef4444;
        }
    </style>
</head>
<body class="bg-slate-50 text-gray-800 min-h-screen">

    <div class="bg-white border-b border-gray-100 sticky top-0 z-10">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-indigo-500 flex items-center justify-center">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                </div>
                <div>
                    <h1 class="text-sm font-bold text-gray-900 leading-tight">{{ $exerciseTitle }}</h1>
                    @if($exercise->audioSnapshot)
                    <p class="text-[11px] text-gray-400 font-medium">
                        Snapshot v{{ $exercise->audioSnapshot->version ?? '?' }}
                    </p>
                    @endif
                </div>
            </div>

            @if($exercise->blank_map)
            <div class="flex items-center gap-1.5 p-1 bg-gray-100 rounded-xl">
                <a href="{{ route('cloze.show', $exercise->id) }}?level=easy"
                   class="px-4 py-1.5 rounded-lg text-xs font-bold transition-all
                   {{ ($renderLevel ?? 'easy') === 'easy'
                       ? 'bg-emerald-500 text-white shadow-sm'
                       : 'text-gray-500 hover:text-gray-700 hover:bg-white' }}">
                    🟢 Dễ
                </a>
                <a href="{{ route('cloze.show', $exercise->id) }}?level=hard"
                   class="px-4 py-1.5 rounded-lg text-xs font-bold transition-all
                   {{ ($renderLevel ?? 'easy') === 'hard'
                       ? 'bg-red-500 text-white shadow-sm'
                       : 'text-gray-500 hover:text-gray-700 hover:bg-white' }}">
                    🔴 Khó
                </a>
            </div>
            @else
            <span class="px-3 py-1.5 rounded-lg text-xs font-bold {{ ($exercise->level ?? 'easy') === 'hard' ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600' }}">
                {{ ($exercise->level ?? 'easy') === 'hard' ? 'Khó' : 'Dễ' }}
            </span>
            @endif
        </div>
    </div>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">

        @if($audioUrl && $lines->count() > 0)
        <div>
            <x-audio-player :audio-url="$audioUrl" :lines="$lines" />
        </div>
        @elseif($audioUrl)
        <div class="bg-white rounded-2xl p-4 border border-gray-100 shadow-sm">
            <audio controls class="w-full" style="border-radius: 12px;">
                <source src="{{ $audioUrl }}" type="audio/mpeg">
            </audio>
        </div>
        @else
        <div class="p-4 bg-amber-50 border-l-4 border-amber-400 rounded-xl text-amber-700 text-sm font-medium">
            ⚠️ Chưa có dữ liệu audio cho bài tập này.
        </div>
        @endif

        @if(isset($submitted) && $submitted)
        <div class="relative overflow-hidden rounded-2xl border {{ $score >= 80 ? 'border-emerald-200 bg-gradient-to-br from-emerald-50 to-green-50' : 'border-blue-200 bg-gradient-to-br from-blue-50 to-indigo-50' }} p-8 text-center">
            <div class="absolute top-0 right-0 w-32 h-32 {{ $score >= 80 ? 'bg-emerald-100' : 'bg-blue-100' }} rounded-full -translate-y-1/2 translate-x-1/2 opacity-50"></div>

            <div class="relative">
                @if($score >= 100)
                <div class="text-5xl mb-3">🎉</div>
                <h2 class="text-2xl font-black text-emerald-800 mb-1">Xuất sắc!</h2>
                @elseif($score >= 80)
                <div class="text-5xl mb-3">👏</div>
                <h2 class="text-2xl font-black text-emerald-800 mb-1">Tốt lắm!</h2>
                @else
                <div class="text-5xl mb-3">💪</div>
                <h2 class="text-2xl font-black text-blue-800 mb-1">Cố gắng thêm nhé!</h2>
                @endif

                <div class="flex items-center justify-center gap-3 mt-4">
                    <div class="text-5xl font-black {{ $score >= 80 ? 'text-emerald-600' : 'text-blue-600' }} tabular-nums">
                        {{ round($score) }}%
                    </div>
                    <div class="text-left text-sm text-gray-500">
                        <div>Độ chính xác</div>
                        <div class="font-bold text-gray-700">{{ $totalBlanks }} ô trống</div>
                    </div>
                </div>

                <div class="mt-6">
                    <a href="{{ route('cloze.show', $exercise->id) }}?level={{ $renderLevel ?? 'easy' }}"
                       class="inline-flex items-center gap-2 px-6 py-3 bg-white text-gray-700 text-sm font-bold rounded-xl shadow-sm border border-gray-200 hover:bg-gray-50 hover:shadow-md transition-all">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                        Làm lại
                    </a>
                </div>
            </div>
        </div>
        @endif

        <form action="{{ route('cloze.submit', $exercise->id) }}" method="POST" id="cloze-form">
            @csrf
            <input type="hidden" name="render_level" value="{{ $renderLevel ?? 'easy' }}">

            <div class="bg-white rounded-2xl p-8 sm:p-12 shadow-sm border border-gray-100">
                <div class="flex items-center gap-2 mb-6 pb-4 border-b border-gray-100">
                    @if(($renderLevel ?? 'easy') === 'easy')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-600 border border-emerald-100">
                        🟢 Chế độ dễ — hiện chữ cái đầu
                    </span>
                    @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-red-50 text-red-600 border border-red-100">
                        🔴 Chế độ khó — không gợi ý chữ cái
                    </span>
                    @endif
                </div>

                @php
                    $count = 0;
                    $isSubmitted = $submitted ?? false;
                    $ans = $answers ?? [];
                    $wrongList = $wrong_indexes ?? [];
                    $renderLevel = $renderLevel ?? 'easy';
                    $blankMap = $exercise->blank_map ?? null;

                    // blank_map-based rendering (new system)
                    if ($blankMap && isset($blankMap[$renderLevel])) {
                        $frozenTokens = $exercise->content_structure['tokens'] ?? [];
                        $snapshot = $exercise->audioSnapshot;
                        $tokenData = !empty($frozenTokens) ? $frozenTokens : ($snapshot?->getCachedTokens() ?? []);

                        // Tokenize into lines (same logic as ClozeBlankGenerator)
                        $renderLines = [];
                        $currentLine = [];
                        foreach ($tokenData as $token) {
                            $text = $token['o'] ?? $token['t'] ?? '';
                            if (str_contains($text, "\n")) {
                                if (!empty($currentLine)) { $renderLines[] = $currentLine; $currentLine = []; }
                                continue;
                            }
                            $currentLine[] = $token;
                        }
                        if (!empty($currentLine)) $renderLines[] = $currentLine;

                        $map = $blankMap[$renderLevel];
                        $outputParts = [];

                        foreach ($renderLines as $lineIdx => $lineTokens) {
                            $lineParts = [];
                            foreach ($lineTokens as $wordIdx => $token) {
                                $word = $token['o'] ?? $token['t'] ?? '';
                                $isBlank = isset($map[$lineIdx][$wordIdx]) || isset($map[(string)$lineIdx][(string)$wordIdx]);

                                if ($isBlank) {
                                    $count++;
                                    $val = e($ans[$count] ?? '');
                                    $inputClass = 'cloze-input';
                                    $statusAttr = '';
                                    $placeholder = '···';

                                    // Hint mode: show first letter
                                    if ($renderLevel === 'easy') {
                                        $cleanWord = preg_replace('/[\p{P}\p{S}]+$/u', '', $word);
                                        $firstChar = mb_substr($cleanWord, 0, 1);
                                        $placeholder = $firstChar . '···';
                                    }

                                    if ($isSubmitted) {
                                        $statusAttr = 'readonly';
                                        $isWrong = in_array($count - 1, $wrongList);
                                        $inputClass .= $isWrong ? ' wrong' : ' correct';
                                    }

                                    // Separate trailing punctuation
                                    $punct = '';
                                    if (preg_match('/^(.*?)([\p{P}]+)$/u', $word, $m)) {
                                        $punct = $m[2];
                                    }

                                    $lineParts[] = '<span class="inline-block mx-0.5 align-baseline"><input type="text" name="answers['.$count.']" value="'.$val.'" class="'.$inputClass.' w-28 border-b-2 border-gray-300 bg-transparent text-center outline-none px-1 py-0.5 text-lg font-medium rounded-none" autocomplete="off" '.$statusAttr.' placeholder="'.$placeholder.'" /></span>' . e($punct);
                                } else {
                                    $lineParts[] = e($word);
                                }
                            }
                            $outputParts[] = implode(' ', $lineParts);
                        }
                        $processedText = implode("\n", $outputParts);
                    } else {
                        // FALLBACK: Legacy rendering via masked_text accessor
                        $processedText = preg_replace_callback('/\[blank\]|___+/', function($matches) use (&$count, $isSubmitted, $ans, $wrongList) {
                            $count++;
                            $val = e($ans[$count] ?? '');
                            $inputClass = 'cloze-input';
                            $statusAttr = '';

                            if ($isSubmitted) {
                                $statusAttr = 'readonly';
                                $isWrong = in_array($count - 1, $wrongList);
                                $inputClass .= $isWrong ? ' wrong' : ' correct';
                            }

                            return '<span class="inline-block mx-0.5 align-baseline"><input type="text" name="answers['.$count.']" value="'.$val.'" class="'.$inputClass.' w-28 border-b-2 border-gray-300 bg-transparent text-center outline-none px-1 py-0.5 text-lg font-medium rounded-none" autocomplete="off" '.$statusAttr.' placeholder="···" /></span>';
                        }, $exercise->masked_text);
                    }
                @endphp

                <div class="text-xl leading-[2.8] text-gray-800 font-medium tracking-wide">
                    {!! nl2br($processedText) !!}
                </div>
            </div>

            @if(!$isSubmitted)
            <div class="mt-8 text-center">
                <button type="submit"
                    class="group inline-flex items-center gap-3 px-10 py-4 bg-indigo-600 text-white text-lg font-bold rounded-2xl shadow-lg shadow-indigo-200/50 hover:bg-indigo-500 hover:shadow-xl hover:shadow-indigo-300/40 hover:-translate-y-0.5 focus:outline-none focus:ring-4 focus:ring-indigo-500/30 transition-all duration-200">
                    <svg class="w-5 h-5 transition-transform group-hover:scale-110" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    Nộp bài
                </button>
                <p class="mt-3 text-xs text-gray-400">Nhấn Enter hoặc click để nộp</p>
            </div>
            @endif
        </form>
    </div>

    @if(!($submitted ?? false))
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const firstInput = document.querySelector('.cloze-input:not([readonly])');
            if (firstInput) firstInput.focus();
        });
    </script>
    @endif
</body>
</html>

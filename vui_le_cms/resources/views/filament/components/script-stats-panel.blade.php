@php
    $scriptContent = $get('content');
    $audio = isset($record) ? $record : (isset($component) ? $component->getRecord() : null);
    $aiScanRunning = $aiScanRunning ?? false;
    $scriptWhisperPending = $scriptWhisperPending ?? false;

    $validationResult = null;
    $matchPercent = 0;
    $alignedTokens = [];
    $differences = ['missing' => [], 'extra' => []];
    $statusColor = '#ef4444'; // default red
    $advice = 'Vui lòng nhập nội dung kịch bản ở ô bên trái.';
    $lowConfCount = 0;
    $lowConfList = [];
    $mismatchCount = 0;
    $contentMismatchCount = 0;
    $interpolatedCount = 0;

    if (!empty(trim($scriptContent)) && $audio) {
        try {
            $workingSnapshotId = session('audio_working_snap_' . $audio->id) ?? $audio->current_snapshot_id;
            $workingSnapshot = app(\App\Services\Audio\ScriptSnapshotService::class)->resolveWorkingSnapshot($audio, $workingSnapshotId);

            $validator = app(\App\Services\Audio\WhisperValidationService::class);
            $validationResult = $validator->previewFromCache($audio, $scriptContent, $workingSnapshot?->id);
            
            if ($validationResult['status'] === 'success') {
                $matchPercent = $validationResult['match_percent'];
                $textSimilarity = $validationResult['text_similarity_percent'] ?? $matchPercent;
                $syncPercent = $validationResult['sync_percent'] ?? $matchPercent;
                $timelinePercent = $syncPercent;
                $alignmentStats = $validationResult['alignment_stats'] ?? [];
                $alignedTokens = $validationResult['aligned_tokens'] ?? [];
                $differences = $validationResult['differences'] ?? ['missing' => [], 'extra' => []];
                $mismatchCount = (int) ($alignmentStats['mismatch_count'] ?? 0);
                $contentMismatchCount = (int) ($alignmentStats['content_mismatch_count'] ?? 0);
                $interpolatedCount = (int) ($alignmentStats['interpolated_timing_count'] ?? 0);
                $lowConfCount = (int) ($alignmentStats['low_confidence_count'] ?? 0);

                if ($timelinePercent >= 80) {
                    $statusColor = '#10b981'; // emerald-500
                    $advice = '🟢 Khớp thời gian: ' . $timelinePercent . '% · lời: ' . $textSimilarity . '%';
                } elseif ($timelinePercent >= 50) {
                    $statusColor = '#f59e0b'; // amber-500
                    $advice = '⚠️ Timeline ' . $timelinePercent . '% — cam: ' . $interpolatedCount . ' từ ước · đỏ nội dung: ' . $contentMismatchCount;
                } else {
                    $statusColor = '#ef4444'; // rose-500
                    if ($textSimilarity >= 70 && $timelinePercent < 50) {
                        $advice = '⚠️ Lời ' . $textSimilarity . '% nhưng thời gian ' . $timelinePercent . '% — kiểm tra cam/đỏ rồi ' . \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI;
                    } else {
                        $advice = '🚨 Timeline ' . $timelinePercent . '% — cam: ' . $interpolatedCount . ' · đỏ nội dung: ' . $contentMismatchCount;
                    }
                }

                $lowConfList = [];
                foreach ($alignedTokens as $tok) {
                    $p = $tok['p'] ?? null;
                    if ($p === null || $p >= 0.6 || ($tok['o'] ?? '') === "\n" || in_array($tok['t'] ?? '', ['punctuation', 'space'], true)) {
                        continue;
                    }
                    if (count($lowConfList) < 8) {
                        $lowConfList[] = '"' . $tok['o'] . '" (' . round($p * 100) . '%)';
                    }
                }
            }
        } catch (\Exception $e) {
            // Silently fail or let it resolve in validation panel
        }
    }
@endphp

@if($validationResult && $validationResult['status'] === 'success')
    <div style="display: flex; gap: 16px; width: 100%; margin-bottom: 16px; box-sizing: border-box;">
        <div class="relative overflow-hidden bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 shadow-sm flex flex-col justify-between" style="flex: 1; min-width: 0; height: 100px; box-sizing: border-box;">
            <div class="flex items-center justify-between">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-widest text-slate-400 dark:text-slate-500">ĐỘ ĐỒNG BỘ TIMELINE</span>
                    <div class="text-2xl font-black tracking-tight text-slate-850 dark:text-white flex items-baseline gap-0.5 mt-1 leading-none tabular-nums">
                        {{ $timelinePercent ?? $matchPercent }}<span class="text-sm text-slate-400 font-medium">%</span>
                    </div>
                </div>
                
                <div class="relative w-10 h-10">
                    <svg class="w-full h-full transform -rotate-90" viewBox="0 0 36 36">
                        <path class="text-slate-100 dark:text-slate-800" stroke-width="3" stroke="currentColor" fill="none" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                        <path class="transition-all duration-500 ease-out" stroke-dasharray="{{ $timelinePercent ?? $matchPercent }}, 100" stroke-width="3" stroke="{{ $statusColor }}" stroke-linecap="round" fill="none" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                    </svg>
                    <div class="absolute inset-0 flex items-center justify-center text-[10px] font-black text-slate-500">
                        AI
                    </div>
                </div>
            </div>

            <div class="w-full mt-2">
                <div class="w-full bg-slate-100 dark:bg-slate-800 h-1.5 rounded-full overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-500" style="width: {{ $timelinePercent ?? $matchPercent }}%; background-color: {{ $statusColor }};"></div>
                </div>
                <div class="text-[8px] font-bold text-slate-400 mt-1 truncate">{{ $advice }}</div>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 rounded-2xl flex flex-col justify-between shadow-sm" style="flex: 1; min-width: 0; height: 100px; box-sizing: border-box;">
            <div>
                <div class="text-[10px] font-black text-amber-500 uppercase tracking-widest flex items-center gap-1.5">
                    <span>Nghi ngờ nuốt âm 🟡</span>
                </div>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1 leading-none tabular-nums">
                    {{ $lowConfCount }}
                </div>
            </div>
            <div class="text-[8px] font-bold text-slate-400 leading-snug truncate">
                {{ empty($lowConfList) ? 'Không phát hiện từ bị nuốt.' : 'Ví dụ: ' . implode(', ', $lowConfList) }}
            </div>
        </div>
        
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 rounded-2xl flex flex-col justify-between shadow-sm" style="flex: 1; min-width: 0; height: 100px; box-sizing: border-box;">
            <div>
                <div class="text-[10px] font-black text-rose-500 uppercase tracking-widest flex items-center gap-1.5">
                    <span>Từ cần xem 🔴🟠</span>
                </div>
                <div class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1 leading-none tabular-nums">
                    {{ $mismatchCount }}
                </div>
            </div>
            <div class="text-[8px] font-bold text-slate-400 leading-snug truncate">
                Đỏ nội dung: {{ $contentMismatchCount ?? 0 }} · Cam timeline ước: {{ $interpolatedCount ?? 0 }}
            </div>
        </div>
    </div>
@elseif($validationResult && ($validationResult['status'] === 'pending' || !empty($aiScanRunning) || !empty($scriptWhisperPending)))
    <div style="display: flex; gap: 16px; width: 100%; margin-bottom: 16px; box-sizing: border-box;">
        <div class="bg-white dark:bg-slate-900 border border-rose-200 dark:border-rose-900/50 rounded-2xl p-4 shadow-sm flex items-center justify-between" style="flex: 1; min-width: 0; height: 100px; box-sizing: border-box;">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-rose-500/10 flex items-center justify-center">
                    <svg class="w-5 h-5 text-rose-600 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                </div>
                <div>
                    <span class="text-[10px] font-black uppercase tracking-widest text-rose-600 dark:text-rose-400">{{ \App\Filament\Support\CmsContentLabels::DANG_XU_LY_AUDIO }}</span>
                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mt-1">Chỉnh lời bên trái nếu cần, rồi bấm <strong>{{ \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI }}</strong>.</p>
                </div>
            </div>
        </div>
    </div>
@endif

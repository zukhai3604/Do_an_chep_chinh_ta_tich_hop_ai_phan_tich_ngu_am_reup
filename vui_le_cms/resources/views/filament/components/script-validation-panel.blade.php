@php
    $scriptContent = $get('content');
    $audio = isset($record) ? $record : (isset($component) ? $component->getRecord() : null);

    $validationResult = null;
    $matchPercent = 0;
    $alignedTokens = [];
    $differences = ['missing' => [], 'extra' => []];
    $statusColor = '#ef4444'; // default red
    $textColor = 'text-rose-600 dark:text-rose-400';
    $advice = 'Vui lòng nhập lời thoại ở ô bên trái.';
    $lowConfCount = 0;
    $lowConfList = [];

    if (empty(trim($scriptContent))) {
        $validationResult = [
            'status' => 'empty',
            'message' => 'Chưa có lời thoại. Hãy nhập chữ bên trái.'
        ];
    } else {
        try {
            $validator = app(\App\Services\Audio\WhisperValidationService::class);
            $validationResult = $validator->previewFromCache($audio, $scriptContent);
            
            if ($validationResult['status'] === 'success') {
                $matchPercent = $validationResult['match_percent'];
                $alignedTokens = $validationResult['aligned_tokens'] ?? [];
                $differences = $validationResult['differences'] ?? ['missing' => [], 'extra' => []];

                if ($matchPercent >= 80) {
                    $statusColor = '#10b981'; // emerald-500
                    $textColor = 'text-emerald-600 dark:text-emerald-400';
                    $advice = '🟢 HỢP LỆ HOÀN HẢO: Kịch bản và âm thanh đồng bộ cực kỳ tốt!';
                } elseif ($matchPercent >= 50) {
                    $statusColor = '#f59e0b'; // amber-500
                    $textColor = 'text-amber-600 dark:text-amber-400';
                    $advice = '⚠️ CẢNH BÁO NHẸ: Kịch bản có độ lệch nhẹ. Vui lòng kiểm tra kỹ các chữ đỏ.';
                } else {
                    $statusColor = '#ef4444'; // rose-500
                    $textColor = 'text-rose-600 dark:text-rose-400';
                    $advice = '🚨 LỆCH NGHIÊM TRỌNG: Độ khớp dưới 50%. Hãy kiểm tra lại file âm thanh hoặc kịch bản!';
                }

                // Swallowed words counting
                foreach ($alignedTokens as $tok) {
                    if (isset($tok['p']) && $tok['p'] < 0.6 && $tok['o'] !== "\n" && !in_array($tok['t'] ?? '', ['punctuation', 'space'])) {
                        $lowConfCount++;
                        if (count($lowConfList) < 8) {
                            $lowConfList[] = '"' . $tok['o'] . '" (' . round($tok['p'] * 100) . '%)';
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            $validationResult = [
                'status' => 'error',
                'message' => 'Lỗi kiểm định AI: ' . $e->getMessage()
            ];
        }
    }
@endphp

<x-dynamic-component
    :component="$field->getFieldWrapperView()"
    :field="$field"
>
    <div class="cms-script-validation-wrap">
    @if($validationResult && $validationResult['status'] === 'success')

        <div class="cms-script-panel-box cms-script-validation-panel border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
            <div id="validation_canvas_container" class="cms-script-validation-panel__body cms-script-preview custom-scrollbar text-slate-800 dark:text-slate-200 h-full">
                @include('filament.components.partials.aligned-tokens', ['alignedTokens' => $alignedTokens])
            </div>
        </div>
    @elseif($validationResult && ($validationResult['status'] === 'pending' || !empty($aiScanRunning)))
        <div class="cms-script-panel-box cms-script-validation-panel rounded-2xl border-2 border-dashed border-rose-400 dark:border-rose-800 flex flex-col items-center justify-center text-center p-6 bg-rose-50/20">
            <svg class="w-10 h-10 text-rose-600 mb-3 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
            <div class="text-xs font-black text-rose-600 uppercase tracking-widest">{{ \App\Filament\Support\CmsContentLabels::DANG_XU_LY_AUDIO }}</div>
            <p class="text-[11px] font-semibold text-slate-500 mt-1 max-w-[280px]">Bấm <strong>{{ \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI }}</strong> khi đã chỉnh xong.</p>
        </div>
    @elseif($validationResult && $validationResult['status'] === 'empty')
        <div class="cms-script-panel-box cms-script-validation-panel rounded-2xl border-2 border-dashed border-slate-200 dark:border-slate-800 flex flex-col items-center justify-center text-center p-6 bg-slate-50/20">
            <svg class="w-10 h-10 text-slate-350 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
            <div class="text-xs font-black text-slate-450 uppercase tracking-widest">Chưa có lời thoại</div>
            <p class="text-[11px] font-semibold text-slate-400 mt-1 max-w-[280px]">Nhập hoặc dán lời ở cột bên trái.</p>
        </div>
    @elseif($validationResult && $validationResult['status'] === 'error')
        <div class="cms-script-panel-box cms-script-validation-panel p-6 bg-rose-50 border border-rose-200 rounded-2xl text-center text-rose-600 font-bold flex flex-col items-center justify-center gap-3">
            <svg class="w-10 h-10 text-rose-500 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <div>🚨 Lỗi hệ thống AI:</div>
            <div class="text-xs font-normal bg-white p-3 rounded-xl border border-rose-100 text-left w-full select-all overflow-x-auto">{{ $validationResult['message'] }}</div>
        </div>
    @endif

    <script>
        (function() {
            var checkInterval = setInterval(function() {
                var textarea = document.getElementById('script_editor_textarea') || document.querySelector('.filament-forms-textarea-component textarea') || document.querySelector('textarea[name*="content"]');
                var canvas = document.getElementById('validation_canvas_container');
                if (textarea && canvas) {
                    clearInterval(checkInterval);
                    
                    var isSyncingTextarea = false;
                    var isSyncingCanvas = false;
                    
                    textarea.addEventListener('scroll', function() {
                        if (!isSyncingCanvas) {
                            isSyncingTextarea = true;
                            canvas.scrollTop = textarea.scrollTop;
                            setTimeout(function() { isSyncingTextarea = false; }, 50);
                        }
                    });
                    
                    canvas.scrollTop = textarea.scrollTop; // initial sync
                    
                    canvas.addEventListener('scroll', function() {
                        if (!isSyncingTextarea) {
                            isSyncingCanvas = true;
                            textarea.scrollTop = canvas.scrollTop;
                            setTimeout(function() { isSyncingCanvas = false; }, 50);
                        }
                    });
                }
            }, 300);
        })();
    </script>
    </div>
</x-dynamic-component>

@php
    $aiScanRunning = $aiScanRunning ?? false;
@endphp

@if($validationResult && $validationResult['status'] === 'success')
    <div class="cms-script-panel-box cms-script-panel-box--audit" style="width: 100%; height: 440px; min-height: 440px; max-height: 440px; box-sizing: border-box; overflow: hidden;">
        <div id="validation_canvas_container" class="cms-script-panel-scroll cms-script-preview custom-scrollbar" style="width: 100%; height: 100%; box-sizing: border-box; overflow-y: auto; overflow-x: hidden;">
            @include('filament.components.partials.aligned-tokens', ['alignedTokens' => $alignedTokens])
        </div>
    </div>
@elseif($validationResult && ($validationResult['status'] === 'pending' || $aiScanRunning))
    <div class="cms-script-panel-box cms-script-panel-box--audit" style="width: 100%; height: 440px; min-height: 440px; max-height: 440px; box-sizing: border-box; overflow: hidden; display: flex; align-items: center; justify-content: center; text-align: center; border: 2px dashed #f43f5e; background-color: rgba(244, 63, 94, 0.04); border-radius: 12px; padding: 24px;">
        <div class="cms-script-panel-empty flex flex-col items-center">
            <svg class="w-10 h-10 text-rose-600 mb-3 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
            <div class="text-xs font-black text-rose-600 uppercase tracking-widest">{{ \App\Filament\Support\CmsContentLabels::DANG_XU_LY_AUDIO }}</div>
            <p class="text-[11px] font-semibold text-slate-500 mt-1 max-w-[280px]">Khi xong, bản xem trước hiện ở đây. Bấm <strong>{{ \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI }}</strong> để chốt.</p>
        </div>
    </div>
@elseif($validationResult && $validationResult['status'] === 'empty')
    <div class="cms-script-panel-box cms-script-panel-box--audit cms-script-panel-box--empty" style="width: 100%; height: 440px; min-height: 440px; max-height: 440px; box-sizing: border-box; overflow: hidden;">
        <div class="cms-script-panel-empty">
            <svg class="cms-script-panel-empty__icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
            <div class="cms-script-panel-empty__title">Chưa có lời thoại</div>
            <p class="cms-script-panel-empty__text">Nhập hoặc dán lời ở cột bên trái.</p>
        </div>
    </div>
@elseif($validationResult && $validationResult['status'] === 'error')
    <div class="cms-script-panel-box cms-script-panel-box--audit cms-script-panel-box--error" style="width: 100%; height: 440px; min-height: 440px; max-height: 440px; box-sizing: border-box; overflow: hidden;">
        <div class="cms-script-panel-error flex flex-col items-center justify-center h-full gap-3 p-6 text-center">
            <div class="text-sm font-bold text-rose-600">🚨 Lỗi xử lý audio</div>
            <div class="cms-script-panel-error__message text-xs text-left w-full max-w-md">{{ $validationResult['message'] }}</div>
            <button
                type="button"
                wire:click="recheckScriptLyric"
                class="mt-2 inline-flex items-center gap-2 rounded-lg bg-rose-600 px-4 py-2 text-xs font-bold uppercase tracking-wide text-white hover:bg-rose-700"
            >
                Thử quét lại
            </button>
        </div>
    </div>
@endif

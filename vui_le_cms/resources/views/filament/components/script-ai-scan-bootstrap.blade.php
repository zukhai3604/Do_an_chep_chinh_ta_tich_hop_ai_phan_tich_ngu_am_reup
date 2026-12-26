@if($scriptWhisperPending ?? false)
    <div wire:poll.5s="pollScriptWhisperStatus" class="hidden" aria-hidden="true"></div>
@endif

<div
    wire:loading.flex
    wire:target="startScriptAiScan,recheckScriptLyric"
    class="mb-4 w-full items-center justify-center gap-3 rounded-2xl border border-rose-300 bg-rose-50/90 p-4 dark:border-rose-900/60 dark:bg-rose-950/30"
>
    <svg class="h-5 w-5 animate-spin text-rose-600" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
    </svg>
    <div>
        <div class="text-[10px] font-black uppercase tracking-widest text-rose-600 dark:text-rose-400">{{ \App\Filament\Support\CmsContentLabels::DANG_XU_LY_AUDIO }}</div>
        <p class="text-[11px] font-semibold text-slate-600 dark:text-slate-400">Hệ thống đang nghe file audio và chuẩn bị bản xem trước (có thể mất vài phút với file dài).</p>
    </div>
</div>

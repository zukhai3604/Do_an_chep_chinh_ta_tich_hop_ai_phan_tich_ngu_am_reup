@php
    use App\Filament\Support\CmsContentLabels;

    $record = $record ?? (isset($getRecord) ? $getRecord() : null);
    if (!$record) {
        return;
    }

    $snapshot = $record->current_snapshot_id
        ? \App\Models\AudioSnapshot::where('id', $record->current_snapshot_id)
            ->where('audio_id', $record->id)
            ->first()
        : null;

    if (!$snapshot) {
        $snapshot = $record->resolvedSnapshot();
    }

    $isPublishedOnApp = $snapshot && $snapshot->status === 'published';
@endphp

@if (! $isPublishedOnApp)
    <div class="cms-audio-context-banner flex flex-wrap items-center gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900/40">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-gray-200 bg-white text-gray-500 dark:border-gray-600 dark:bg-gray-800">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        <div class="min-w-0">
            <p class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400">Phiên bản trên app</p>
            <p class="mt-0.5 text-sm font-bold text-gray-700 dark:text-gray-200">Chưa có phiên bản đang phát hành cho học viên.</p>
        </div>
    </div>
@else
    <div
        wire:key="published-banner-{{ $record->id }}-{{ $snapshot->id }}"
        class="cms-audio-context-banner flex flex-wrap items-center gap-3 rounded-2xl border bg-gradient-to-r from-emerald-600 to-teal-600 border-emerald-300/30 p-4 shadow-sm"
    >
        <div class="flex min-w-0 flex-1 items-center gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-white/25 bg-white/15 text-white">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[10px] font-black uppercase tracking-widest text-white/75">Phiên bản đang phát hành</span>
                    <span class="rounded-full border border-white/25 bg-white/15 px-2 py-0.5 text-[10px] font-black uppercase tracking-wide text-white">Trên app</span>
                    @if($snapshot->is_verified)
                        <span class="rounded-full border border-white/20 bg-white/10 px-2 py-0.5 text-[10px] font-bold text-white">✅ {{ CmsContentLabels::DA_KHOP_AUDIO }}</span>
                    @else
                        <span class="rounded-full border border-white/20 bg-white/10 px-2 py-0.5 text-[10px] font-bold text-white">⚠️ {{ CmsContentLabels::CHUA_KHOP_AUDIO }}</span>
                    @endif
                </div>
                <p class="mt-0.5 text-lg font-black leading-tight text-white">
                    Phiên bản <span class="tabular-nums">v{{ $snapshot->version }}</span>
                </p>
            </div>
        </div>

        <p class="w-full text-[11px] font-semibold text-white/90 sm:max-w-md sm:text-right lg:w-auto lg:flex-1">
            📱 Học viên trên app đang học phiên bản này.
        </p>
    </div>
@endif

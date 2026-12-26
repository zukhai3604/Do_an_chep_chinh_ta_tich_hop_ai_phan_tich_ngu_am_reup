@php
    $record = $record ?? (isset($getRecord) ? $getRecord() : null);
    $livewire = $livewire ?? $this ?? null;
    $workingId = ($livewire && property_exists($livewire, 'workingSnapshotId') ? $livewire->workingSnapshotId : null)
        ?? session('audio_working_snap_' . ($record?->id ?? ''))
        ?? $record?->current_snapshot_id;

    $scriptService = app(\App\Services\Audio\ScriptSnapshotService::class);
    $snapshot = $record ? $scriptService->resolveWorkingSnapshot($record, $workingId) : null;
    $content = $record ? $scriptService->getScriptContent($record, $workingId) : '';
    $isEditable = $snapshot && $record ? $scriptService->isEditable($record, $snapshot) : false;
    $isLive = $snapshot && $record && $snapshot->id === $record->current_snapshot_id && $snapshot->status === 'published';
    $uniqueId = $record?->id ?? 'new';

    $hasDirtyScript = $record && $snapshot
        ? $record->hasDirtyScriptForSnapshot($snapshot)
        : false;
    $existingCloze = $snapshot?->clozeExercises()->first();
    $isClozeOutOfSync = $existingCloze?->isOutOfSyncWithSnapshot() ?? false;
    $clozeDesignUrl = ($record && $snapshot)
        ? \App\Filament\Resources\AudioResource::getUrl('cloze', ['record' => $record->id]) . '?snapshot=' . $snapshot->id
        : null;
@endphp

<div
    class="cms-audio-script-preview flex flex-col gap-3"
    wire:key="script-preview-{{ $uniqueId }}-{{ $workingId ?? 'none' }}"
    x-data="{ scriptModalOpen: false }"
    @keydown.escape.window="scriptModalOpen = false"
>
    @if($hasDirtyScript)
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-100">
            ⚠️ Kịch bản gốc khác nội dung phiên bản v{{ $snapshot->version }} — hãy lưu kịch bản hoặc chọn đúng phiên bản.
        </div>
    @endif

    @if($isClozeOutOfSync)
        @include('filament.components.partials.cloze-stale-warning', [
            'clozeUrl' => $clozeDesignUrl,
            'compact' => true,
        ])
    @endif

    @if($snapshot && !$isEditable && !$isLive)
        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-600">
            🔒 Phiên bản chỉ đọc — nhân bản thành bản nháp để chỉnh sửa.
        </div>
    @endif

    <div
        id="script_box_view_{{ $uniqueId }}"
        class="script-preview-scroll overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/80 dark:border-slate-800 dark:bg-slate-900/30"
        style="max-height: 280px; scrollbar-gutter: stable;"
    >
        <div class="p-4 sm:p-5">
            @if(filled(trim($content)))
                <article class="cms-script-preview max-w-none text-[15px] leading-relaxed text-slate-800 dark:text-slate-200" style="white-space: pre-wrap; word-break: break-word; text-align: left !important;">{{ $content }}</article>
            @else
                <p class="py-6 text-center text-sm italic text-slate-400">Chưa có nội dung kịch bản cho phiên bản này.</p>
            @endif
        </div>
    </div>

    @if(filled(trim($content)))
        <div class="flex justify-end">
            <button
                type="button"
                @click="scriptModalOpen = true"
                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide text-slate-600 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
            >
                Xem toàn bộ
            </button>
        </div>

        <template x-teleport="body">
        <div
            x-show="scriptModalOpen"
            x-cloak
            x-transition.opacity
            class="cms-script-modal-overlay"
            @click.self="scriptModalOpen = false"
        >
            <div
                class="cms-script-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="cms-script-modal-title-{{ $uniqueId }}"
            >
                <div class="cms-script-modal__header">
                    <div>
                        <h3 id="cms-script-modal-title-{{ $uniqueId }}" class="cms-script-modal__title">Toàn bộ kịch bản</h3>
                        <p class="cms-script-modal__subtitle">
                            @if($snapshot)
                                Phiên bản v{{ $snapshot->version }}
                                @if($snapshot->status)
                                    · {{ \App\Filament\Support\CmsContentLabels::trangThaiPhienBan($snapshot->status) }}
                                @endif
                            @else
                                Bản nháp
                            @endif
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="scriptModalOpen = false"
                        class="cms-script-modal__close"
                        aria-label="Đóng"
                    >
                        ✕
                    </button>
                </div>
                <div class="cms-script-modal__body">
                    <article class="cms-script-preview cms-script-preview--modal max-w-none text-[16px] leading-[1.75] text-slate-800 dark:text-slate-200" style="white-space: pre-wrap; word-break: break-word; text-align: left !important;">{{ $content }}</article>
                </div>
            </div>
        </div>
        </template>
    @endif
</div>

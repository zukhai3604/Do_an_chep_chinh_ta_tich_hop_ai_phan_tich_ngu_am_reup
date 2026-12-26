@php
    $audioTitle = $audioTitle ?? null;
@endphp

<div class="mb-2 flex flex-wrap items-center justify-between gap-4">
    @if($audioTitle)
        <div class="min-w-0">
            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Chỉnh bài tập điền từ</p>
            <p class="truncate text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $audioTitle }}</p>
        </div>
    @endif
    @include('filament.components.partials.snapshot-version-badge', [
        'snapshotVersion' => $snapshotVersion ?? null,
        'snapshotStatus' => $snapshotStatus ?? null,
    ])
</div>

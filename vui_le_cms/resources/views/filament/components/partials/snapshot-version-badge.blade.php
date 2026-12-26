@php
    $snapshotVersion = $snapshotVersion ?? null;
    $snapshotStatus = $snapshotStatus ?? null;
@endphp

<div class="flex shrink-0 items-center gap-3 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="flex flex-col items-center justify-center rounded-xl border border-slate-100 bg-slate-50 px-4 py-1.5 dark:border-slate-700 dark:bg-slate-800">
        <div class="mb-1 text-[8px] font-black uppercase leading-none tracking-[0.15em] text-slate-400">Phiên bản</div>
        <div class="text-lg font-black leading-none text-slate-800 dark:text-slate-100" style="font-variant-numeric: tabular-nums;">v{{ $snapshotVersion ?? '?' }}</div>
    </div>

    @if($snapshotStatus === 'draft')
        <div class="flex flex-col items-center justify-center rounded-xl border border-amber-100 bg-amber-50 px-4 py-1.5 ring-1 ring-amber-200/30">
            <div class="mb-1 flex items-center gap-1 text-[8px] font-black uppercase leading-none tracking-[0.15em] text-amber-500">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-400"></span> Trạng thái
            </div>
            <div class="text-xs font-black uppercase leading-none tracking-wider text-amber-700" style="font-variant-numeric: tabular-nums;">Bản nháp</div>
        </div>
    @elseif($snapshotStatus === 'published')
        <div class="flex flex-col items-center justify-center rounded-xl border border-emerald-100 bg-emerald-50 px-4 py-1.5 ring-1 ring-emerald-200/30">
            <div class="mb-1 flex relative items-center gap-1 text-[8px] font-black uppercase leading-none tracking-[0.15em] text-emerald-500">
                <span class="absolute h-1.5 w-1.5 animate-ping rounded-full bg-emerald-500"></span>
                <span class="relative h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Trạng thái
            </div>
            <div class="text-xs font-black uppercase leading-none tracking-wider text-emerald-700" style="font-variant-numeric: tabular-nums;">Đã phát hành</div>
        </div>
    @elseif($snapshotStatus === 'pending_publish')
        <div class="flex flex-col items-center justify-center rounded-xl border border-orange-100 bg-orange-50 px-4 py-1.5 ring-1 ring-orange-200/30">
            <div class="mb-1 text-[8px] font-black uppercase leading-none tracking-[0.15em] text-orange-500">Trạng thái</div>
            <div class="text-xs font-black uppercase leading-none tracking-wider text-orange-700" style="font-variant-numeric: tabular-nums;">Chờ phát hành</div>
        </div>
    @else
        <div class="flex flex-col items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-4 py-1.5 opacity-80">
            <div class="mb-1 text-[8px] font-black uppercase leading-none tracking-[0.15em] text-slate-400">Trạng thái</div>
            <div class="text-xs font-black uppercase leading-none text-slate-600" style="font-variant-numeric: tabular-nums;">
                {{ strtoupper(match($snapshotStatus ?? 'unknown') {
                    'archived' => 'Đã lưu trữ',
                    default => $snapshotStatus ?? 'Không rõ',
                }) }}
            </div>
        </div>
    @endif
</div>

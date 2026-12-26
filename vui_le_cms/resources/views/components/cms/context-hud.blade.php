@props([
    'snapshot' => null,
    'linesCount' => 0,
    'clozeCount' => 0,
])

@php
    if (!$snapshot) return;

    $isDraft = $snapshot->status === 'draft';
    $statusLabel = match($snapshot->status) {
        'draft' => 'SANDBOX: Draft',
        'published' => 'LIVE: Production',
        default => 'ARCHIVED',
    };

    $baseClass = $isDraft 
        ? 'bg-amber-50/60 border-amber-200 dark:bg-amber-900/10 dark:border-amber-800' 
        : 'bg-teal-50/60 border-teal-200 dark:bg-teal-900/10 dark:border-teal-800';

    $badgeClass = $isDraft 
        ? 'bg-amber-100 text-amber-700 border-amber-200 dark:bg-amber-900/40 dark:text-amber-400 dark:border-amber-700' 
        : 'bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-900/40 dark:text-emerald-400 dark:border-emerald-700';
@endphp

<div {{ $attributes->merge(['class' => "p-4 border rounded-xl shadow-sm transition-all $baseClass"]) }}>
    <div class="flex flex-wrap items-center justify-between gap-4">
        
        <div class="flex items-center gap-4">
            <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg font-black text-xs uppercase tracking-wide border shadow-sm {{ $badgeClass }}">
                <div class="w-2 h-2 rounded-full {{ $isDraft ? 'bg-amber-500 animate-pulse' : 'bg-emerald-500' }}"></div>
                {{ $statusLabel }} v{{ $snapshot->version }}
            </div>
            
            <div class="hidden md:block h-5 w-px bg-gray-300 dark:bg-gray-700"></div>

            <div class="flex gap-4 text-sm font-medium text-slate-600 dark:text-slate-300">
                <div class="flex items-center gap-1">
                    <x-filament::icon icon="heroicon-m-clock" class="w-4 h-4 text-slate-400" />
                    <span><b>{{ $linesCount }}</b> lines</span>
                </div>
                <div class="flex items-center gap-1">
                    <x-filament::icon icon="heroicon-m-puzzle-piece" class="w-4 h-4 text-slate-400" />
                    <span><b>{{ $clozeCount }}</b> exercises</span>
                </div>
            </div>
        </div>

        <div class="flex-1 md:flex-none text-right">
            @if($isDraft)
                <div class="flex items-center gap-2 justify-end text-amber-600 dark:text-amber-500 font-bold text-xs uppercase tracking-widest">
                    MÔI TRƯỜNG SANDBOX (Nội bộ)
                </div>
                <div class="text-[10px] text-slate-500 dark:text-slate-400 text-right mt-0.5">
                    Khách hàng trên App di động KHÔNG nhìn thấy các thay đổi này.
                </div>
            @else
                <div class="flex items-center gap-2 justify-end text-emerald-600 dark:text-emerald-400 font-bold text-xs uppercase tracking-widest">
                    DỮ LIỆU ĐÃ KHÓA (Immutable)
                </div>
                <div class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400 text-right mt-0.5 uppercase tracking-wide animate-pulse">
                    Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác.
                </div>
            @endif
        </div>
    </div>
</div>

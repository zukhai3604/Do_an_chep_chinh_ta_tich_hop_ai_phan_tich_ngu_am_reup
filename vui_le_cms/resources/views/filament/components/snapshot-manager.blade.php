@php
    $history = $getRecord()->snapshots()
        ->with(['clozeExercises', 'createdByUser:id,name', 'publishedByUser:id,name'])
        ->withCount(['lines', 'clozeExercises'])
        ->orderByDesc('version')
        ->get();
    
    $currentId = $getRecord()->current_snapshot_id;
    $liveSnapshot = $currentId ? $history->firstWhere('id', $currentId)?->loadMissing(['publishedByUser:id,name']) : null;
    $pendingPublishSnapshot = $history->firstWhere('status', 'pending_publish');
    $isReadOnlyView = $this instanceof \App\Filament\Resources\AudioResource\Pages\ViewAudio;

    $workingSnapId = (property_exists($this, 'workingSnapshotId') ? $this->workingSnapshotId : null)
        ?? session('audio_working_snap_' . $getRecord()->id)
        ?? $getRecord()->current_snapshot_id;
@endphp

<div class="space-y-6" wire:key="snapshot-manager-{{ $getRecord()->id }}-{{ $workingSnapId ?? 'none' }}" x-data="{
    openPreviewModal: false, 
    previewText: '', 
    previewLines: [],
    previewClozes: [],
    activeViewTab: 'transcript',
    activeClozeIdx: 0,
    activeClozeLevel: 'easy',
    openConfirmPublish: false, 
    targetPublishId: '', 
    targetPublishVer: '' 
}" @keydown.escape.window="openPreviewModal = false; openConfirmPublish = false">
    
    <div class="relative rounded-xl border border-teal-200 bg-teal-50/50 dark:border-teal-800/40 dark:bg-teal-900/10 p-5 shadow-sm overflow-hidden">
        <div class="absolute inset-0 bg-gradient-to-br from-teal-50 via-white to-emerald-50/30 dark:from-teal-950 dark:via-gray-900 dark:to-emerald-950/50 pointer-events-none"></div>
        <div class="relative z-10">
            <div class="flex items-center justify-between">
                <div>
                    <div class="flex items-center gap-2 text-xs font-semibold text-teal-600 uppercase select-none mb-1">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                        </span>
                        Đang phát hành trên app
                    </div>
                    <h3 class="text-2xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        @if($liveSnapshot)
                            v{{ $liveSnapshot->version }}
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal text-lg">Chưa phát hành</span>
                        @endif
                    </h3>
                </div>
                
                <div class="text-right">
                    @if($liveSnapshot)
                        <div class="flex gap-3 text-xs text-slate-500 dark:text-slate-400 items-center font-semibold">
                            <div class="bg-white dark:bg-gray-800 px-3 py-1.5 rounded-xl shadow-sm border border-slate-100 dark:border-gray-700">
                                🎵 <b>{{ $liveSnapshot->lines_count }}</b> dòng lời
                            </div>
                            <div class="bg-white dark:bg-gray-800 px-3 py-1.5 rounded-xl shadow-sm border border-slate-100 dark:border-gray-700">
                                🧩 <b>{{ $liveSnapshot->cloze_exercises_count }}</b> bài tập
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            @if($liveSnapshot)
                @if(!$isReadOnlyView)
                <p class="mt-3 text-xs text-slate-500 dark:text-slate-400 font-medium leading-relaxed">
                    🔒 Phiên bản này đang được khóa (chỉ đọc). Mọi thay đổi cần thực hiện trên bản nháp rồi phát hành lại.
                    @if($liveSnapshot->publishedByUser)
                        <span class="block mt-1 text-emerald-700 dark:text-emerald-400">Phát hành bởi <strong>{{ $liveSnapshot->publishedByUser->name }}</strong>@if($liveSnapshot->published_at) · {{ $liveSnapshot->published_at->format('d/m/Y H:i') }}@endif</span>
                    @endif
                </p>
                @endif
            @else
                <p class="mt-3 text-xs text-amber-600 dark:text-amber-400 font-medium bg-amber-50 dark:bg-amber-900/20 inline-block px-3 py-1 rounded-lg">
                    ⚠️ Cảnh báo: Người dùng mobile hiện không xem được lời của bài nghe này.
                </p>
            @endif
        </div>
    </div>

    @if(!$isReadOnlyView)
    @if($pendingPublishSnapshot)
        <div class="flex items-center gap-4 p-4 bg-orange-50 border-2 border-orange-300 rounded-2xl shadow-sm animate-pulse">
            <div class="shrink-0 w-10 h-10 rounded-full bg-orange-100 text-orange-600 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
            <div class="flex-1">
                <div class="font-black text-orange-800 text-sm uppercase tracking-tight">📦 Phiên bản v{{ $pendingPublishSnapshot->version }} đang chờ phát hành</div>
                <div class="text-orange-600 text-xs font-semibold mt-0.5">Bấm <span class="font-black underline">Lưu thay đổi</span> ở đầu trang để đưa lên app — hoặc hủy chờ phát hành nếu cần chỉnh thêm.</div>
            </div>
            <div class="shrink-0 px-3 py-1.5 bg-orange-500 text-white text-[10px] font-black rounded-xl uppercase tracking-wider shadow-sm">CHỜ XÁC NHẬN</div>
        </div>
    @endif

    <div class="flex gap-3">
        <x-filament::button 
            wire:click="generateDraftFromScript"
            wire:confirm="Tạo bản nháp mới từ kịch bản hiện tại?"
            color="success" 
            icon="heroicon-m-plus-circle"
        >
            Tạo bản nháp từ kịch bản
        </x-filament::button>

        @if($liveSnapshot)
            <x-filament::button 
                wire:click="duplicateToDraft('{{ $liveSnapshot->id }}')"
                wire:confirm="Nhân bản phiên bản đang phát hành thành bản nháp mới để chỉnh sửa?"
                color="gray"
                outlined
                icon="heroicon-m-document-duplicate" 
                class="bg-white"
            >
                Nhân bản bản đang phát hành
            </x-filament::button>
        @endif
    </div>

    <div class="bg-white dark:bg-gray-900 ring-1 ring-gray-950/5 dark:ring-white/10 rounded-xl overflow-hidden shadow-sm">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-white/10 bg-gray-50/50 dark:bg-white/5 flex justify-between items-center">
            <h4 class="text-base font-semibold text-gray-950 dark:text-white">Lịch sử phiên bản nội dung</h4>
            <span class="text-xs text-gray-500 dark:text-gray-400">Nhật ký cố định</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm border-collapse">
                <thead>
                    <tr class="bg-gray-50/50 dark:bg-white/5 text-gray-500 dark:text-gray-400 text-xs font-semibold border-b border-gray-200 dark:border-white/10">
                        <th class="px-4 py-3 w-12 text-center bg-slate-50 dark:bg-gray-800 border-r border-slate-100/50 dark:border-gray-700">🎯</th>
                        <th class="px-6 py-3 w-16">Phiên bản</th>
                        <th class="px-6 py-3">Trạng thái</th>
                        <th class="px-6 py-3">Kịch bản</th>
                        <th class="px-6 py-3">Bài tập</th>
                        <th class="px-6 py-3">Quản trị viên</th>
                        <th class="px-6 py-3">Ngày tạo</th>
                        <th class="px-6 py-3 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-gray-800">
                    @forelse($history as $snap)
                        @php 
                            // ⭐ COMPUTED UNIFIED TRUTH: Define state solely by reference & state, no fuzzy lines.
                            $emptyText = empty(trim($snap->transcript_text));
                            $noLines = $snap->lines_count === 0;
                            $isLive = $currentId === $snap->id && $snap->status === 'published';
                            $isPendingPublish = ! $isLive && ($snap->status === 'pending_publish');
                            $isDraft = ! $isLive && ! $isPendingPublish && ($snap->status === 'draft');
                            $canPublish = $isDraft && ! $emptyText && $snap->is_verified && ! $noLines;
                            // Everything else is archived implicitly or explicitly
                            $isArchived = !$isLive && !$isPendingPublish && !$isDraft;
                            $isWorking = $workingSnapId === $snap->id;
                        @endphp
                                      <tr class="{{ $isLive ? 'bg-emerald-50/10 dark:bg-emerald-950/5 border-l-4 border-l-emerald-500' : ($isPendingPublish ? 'bg-amber-50/10 dark:bg-amber-950/5 border-l-4 border-l-amber-500' : 'hover:bg-slate-50/50 dark:hover:bg-slate-800/30') }} {{ $isWorking ? 'bg-teal-50/5 dark:bg-teal-950/5' : '' }} border-b border-slate-100 dark:border-slate-800/60 transition-all duration-200">
                            
                            <td class="px-4 py-4 text-center border-r border-slate-100 dark:border-slate-800/60 w-12">
                                @if($isWorking)
                                    <div class="flex items-center justify-center" title="Phiên bản đang được chọn">
                                        <div class="w-7 h-7 rounded-full bg-gradient-to-br from-teal-400 to-emerald-500 flex items-center justify-center text-white shadow-md ring-4 ring-teal-100 dark:ring-teal-900/30 animate-in zoom-in duration-300">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
                                        </div>
                                    </div>
                                @elseif(!$isReadOnlyView)
                                    <button type="button" 
                                        wire:click="setWorkingSnapshot('{{ $snap->id }}')"
                                        wire:confirm="Chọn phiên bản v{{ $snap->version }} làm bản đang chỉnh sửa?"
                                        class="group w-7 h-7 mx-auto rounded-full border-2 border-slate-200 dark:border-slate-700 hover:border-teal-400 dark:hover:border-teal-500 bg-white dark:bg-slate-900 flex items-center justify-center text-slate-200 dark:text-slate-700 hover:text-teal-500 dark:hover:text-teal-400 hover:bg-teal-50/50 dark:hover:bg-teal-900/10 transition-all duration-300 shadow-sm cursor-pointer"
                                        title="Chọn để làm việc"
                                    >
                                        <div class="w-2.5 h-2.5 rounded-full bg-current group-hover:scale-125 transition-transform"></div>
                                    </button>
                                @else
                                    <div class="w-2.5 h-2.5 mx-auto rounded-full bg-slate-200 dark:bg-slate-700"></div>
                                @endif
                            </td>
                            
                            <td class="px-6 py-4">
                                <span class="font-black tracking-tight font-mono {{ $isLive ? 'text-emerald-600 dark:text-emerald-400 text-lg' : 'text-slate-800 dark:text-slate-200' }}">
                                    v{{ $snap->version }}
                                </span>
                            </td>
 
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-2 select-none">
                                    @if($isLive)
                                        <span class="flex items-center gap-1.5 px-3 py-1 rounded-full text-[9px] font-black bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-400 border border-emerald-200/50 dark:border-emerald-800/50 uppercase tracking-wider shadow-sm">
                                            <span class="relative flex h-2 w-2">
                                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                                <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                                            </span>
                                            Đang phát hành
                                        </span>
                                    @elseif($isPendingPublish)
                                        <span class="flex items-center gap-1.5 px-3 py-1 rounded-full text-[9px] font-black bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-400 border border-amber-200/50 dark:border-amber-800/50 uppercase tracking-wider shadow-sm">
                                            <span class="relative flex h-2 w-2">
                                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                                                <span class="relative inline-flex rounded-full h-2 w-2 bg-amber-500"></span>
                                            </span>
                                            Chờ phát hành
                                        </span>
                                    @elseif($isDraft)
                                        <span class="px-3 py-1 rounded-full text-[9px] font-black bg-slate-100 dark:bg-slate-800/80 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700/60 uppercase tracking-wider shadow-sm">
                                            Bản nháp
                                        </span>
                                    @else
                                        <span class="px-3 py-1 rounded-full text-[9px] font-black bg-slate-50 dark:bg-slate-900/30 text-slate-400 dark:text-slate-500 border border-slate-200/30 dark:border-slate-800/30 uppercase tracking-wider">
                                            Đã lưu trữ
                                        </span>
                                    @endif
                                </div>
                            </td>
 
                            <td class="px-6 py-4">
                                <div class="flex flex-col gap-1.5 select-none">
                                    @php
                                        $noTokens = empty($snap->tokens);
                                    @endphp
 
                                    @if($emptyText)
                                        <span class="flex items-center gap-1 text-[9px] font-black text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/20 px-2 py-0.5 rounded border border-rose-100 dark:border-rose-900/50 uppercase w-max">
                                            ⚠️ Trống kịch bản
                                        </span>
                                    @elseif($noTokens)
                                        <span class="flex items-center gap-1 text-[9px] font-black text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/20 px-2 py-0.5 rounded border border-rose-100 dark:border-rose-900/50 uppercase w-max">
                                            ⚠️ Chưa có Token
                                        </span>
                                    @elseif(!$snap->is_verified)
                                        <span class="flex items-center gap-1 text-[9px] font-black text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/20 px-2 py-0.5 rounded border border-amber-100 dark:border-amber-900/50 uppercase w-max" title="Cần sửa và lưu lời thoại trước">
                                            ⚠️ {{ \App\Filament\Support\CmsContentLabels::CHUA_KHOP_AUDIO }}
                                        </span>
                                    @elseif($noLines && !$snap->is_verified)
                                        <span class="flex items-center gap-1 text-[9px] font-black text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/20 px-2 py-0.5 rounded border border-amber-100 dark:border-amber-900/50 uppercase w-max">
                                            ⚠️ Chưa có dòng lời
                                        </span>
                                    @elseif($noLines)
                                        <span class="flex items-center gap-1 text-[9px] font-black text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/20 px-2 py-0.5 rounded border border-amber-100 dark:border-amber-900/50 uppercase w-max" title="Mở {{ \App\Filament\Support\CmsContentLabels::TACH_DONG_LOI }} → {{ \App\Filament\Support\CmsContentLabels::TAO_CAC_DOAN_LOI }}">
                                            ⚠️ Chưa đồng bộ lời với âm thanh
                                        </span>
                                    @else
                                        <span class="flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-extrabold text-[10px] bg-emerald-50/50 dark:bg-emerald-950/10 px-2.5 py-0.5 rounded-full border border-emerald-100/50 dark:border-emerald-900/30 w-max">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
                                            Hợp lệ ({{ $snap->lines_count }} dòng)
                                        </span>
                                    @endif
                                </div>
                            </td>
 
                            <td class="px-6 py-4">
                                @php
                                    $clozeCount = count($snap->clozeExercises);
                                @endphp
                                <span class="inline-flex items-center gap-1 text-slate-700 dark:text-slate-300 font-bold text-xs bg-slate-50 dark:bg-slate-800 px-2.5 py-1 rounded-lg border border-slate-100 dark:border-slate-700">
                                    🧩 <span class="font-extrabold font-mono text-indigo-600 dark:text-indigo-400">{{ $clozeCount }}</span> <span class="font-semibold text-slate-400 dark:text-slate-500 text-[10px] uppercase tracking-wider">bài tập</span>
                                </span>
                            </td>

                            <td class="px-6 py-4 text-xs text-slate-600 dark:text-slate-300">
                                <div class="space-y-1">
                                    @if($snap->createdByUser)
                                        <div><span class="font-semibold text-slate-400">Tạo:</span> {{ $snap->createdByUser->name }}</div>
                                    @endif
                                    @if($snap->publishedByUser)
                                        <div><span class="font-semibold text-emerald-600">Phát hành:</span> {{ $snap->publishedByUser->name }}</div>
                                        @if($snap->published_at)
                                            <div class="text-[10px] text-slate-400 font-mono">{{ $snap->published_at->format('d/m/Y H:i') }}</div>
                                        @endif
                                    @endif
                                    @if(!$snap->createdByUser && !$snap->publishedByUser)
                                        <span class="text-slate-400 italic">—</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-6 py-4 text-xs font-semibold text-slate-400 dark:text-slate-500 font-mono">
                                {{ $snap->created_at->format('d/m/Y H:i') }}
                            </td>
 
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-2.5">
                                    
                                    @php
                                        $clozesPayload = $snap->clozeExercises->map(function($c) use ($snap) {
                                            $tokenData = collect($snap->getCachedTokens());
                                            $wordsList = $tokenData->pluck('o')->toArray();
                                            
                                            $genMask = function($idxArr) use ($wordsList) {
                                                $wCopy = $wordsList;
                                                foreach ($wCopy as $ix => $val) {
                                                    if (in_array($ix, $idxArr)) {
                                                        $wCopy[$ix] = preg_match('/^(.*?)([.,!?;:]+)$/', $val, $m) ? '[____]' . $m[2] : '[____]';
                                                    }
                                                }
                                                return str_replace(' \n ', "\n", implode(' ', $wCopy));
                                            };
                                            
                                            $easies = array_map('intval', $c->blank_map['easy'] ?? $c->blank_map['hint'] ?? []);
                                            $hards = array_map('intval', $c->blank_map['hard'] ?? []);
 
                                            return [
                                                'id' => $c->id,
                                                'easy_masked' => $genMask($easies),
                                                'hard_masked' => $genMask($hards),
                                                'easy_count' => count($easies),
                                                'hard_count' => count($hards),
                                                'url' => \App\Filament\Resources\ClozeExerciseResource::getUrl('preview', ['record' => $c->id]),
                                                'created' => $c->created_at?->format('d/m/Y')
                                            ];
                                        })->values()->toArray();
                                    @endphp
                                    @php
                                        // Maintain direct DB query for live verification accuracy
                                        $currentLines = $snap->lines()->orderBy('order_index')->get();
                                    @endphp
                                    <button type="button" 
                                        @click.stop.prevent="
                                            previewText = {{ \Illuminate\Support\Js::from($snap->transcript_text) }};
                                            previewLines = {{ \Illuminate\Support\Js::from($currentLines->map(fn($l) => ['s'=>$l->start_time_ms, 'e'=>$l->end_time_ms, 't'=>$l->text])) }};
                                            previewClozes = {{ \Illuminate\Support\Js::from($clozesPayload) }};
                                            activeViewTab = 'transcript';
                                            activeClozeLevel = 'easy';
                                            activeClozeIdx = 0;
                                            openPreviewModal = true;
                                        "
                                        class="px-3.5 py-1.5 text-[11px] font-bold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/80 active:scale-95 transition-all select-none shadow-sm cursor-pointer"
                                    >
                                        Kiểm tra
                                    </button>
                                        
                                        @if($isLive)
                                            <button type="button" 
                                                wire:click="duplicateToDraft('{{ $snap->id }}')"
                                                wire:confirm="Nhân bản phiên bản v{{ $snap->version }} thành bản nháp mới?"
                                                class="px-3.5 py-1.5 text-[11px] font-black text-white bg-slate-800 hover:bg-slate-700 rounded-xl active:scale-95 transition-all select-none shadow-sm cursor-pointer uppercase tracking-wider"
                                            >
                                                Nhân bản nháp
                                            </button>
                                        @elseif($isPendingPublish)
                                            <button type="button"
                                                wire:click="cancelPendingPublish('{{ $snap->id }}')"
                                                wire:confirm="Hủy chờ phát hành và chuyển về bản nháp?"
                                                class="px-3.5 py-1.5 text-[10px] font-black text-orange-700 bg-orange-50 hover:bg-orange-100 border border-orange-200 rounded-xl transition shadow-sm uppercase tracking-wider cursor-pointer"
                                            >
                                                ↩ Hủy chờ phát hành
                                            </button>
                                            <div class="px-3 py-1.5 text-[9px] font-black text-orange-600 bg-orange-50/50 border border-orange-200/50 rounded-xl uppercase tracking-widest cursor-default select-none">
                                                Chờ Lưu thay đổi
                                            </div>
                                        @elseif($isDraft)
                                            <button type="button"
                                                @click="targetPublishId = '{{ $snap->id }}'; targetPublishVer = '{{ $snap->version }}'; openConfirmPublish = true;"
                                                class="px-3.5 py-1.5 text-[10px] font-black text-white bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 rounded-xl active:scale-95 transition-all select-none shadow-md uppercase tracking-wider cursor-pointer"
                                                @if(! $canPublish) disabled style="opacity: 0.5; cursor: not-allowed; background: #94a3b8;" title="{{ $emptyText ? 'Phiên bản chưa có kịch bản!' : (!$snap->is_verified ? 'Vui lòng biên tập và lưu kịch bản trước!' : 'Mở ' . \App\Filament\Support\CmsContentLabels::TACH_DONG_LOI . ' → ' . \App\Filament\Support\CmsContentLabels::TAO_CAC_DOAN_LOI . ' trước khi phát hành!') }}" @endif
                                            >
                                                🚀 PHÁT HÀNH
                                            </button>
                                        @else
                                            <button type="button" 
                                                wire:click="duplicateToDraft('{{ $snap->id }}')"
                                                wire:confirm="Khôi phục phiên bản v{{ $snap->version }} thành bản nháp mới?"
                                                class="px-3.5 py-1.5 text-[11px] font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:border-slate-400 rounded-xl transition uppercase cursor-pointer"
                                            >
                                                Khôi phục nháp
                                            </button>
                                        @endif
 
                                    @if(!$isLive && !$isArchived && !$isPendingPublish)
                                        <button type="button" 
                                            wire:click="archiveSnapshot('{{ $snap->id }}')"
                                            wire:confirm="Xác nhận lưu trữ (Archive) bản ghi này?"
                                            class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/20 rounded-lg transition-colors cursor-pointer"
                                            title="Lưu trữ phiên bản"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"></path></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-20 text-center text-slate-400 dark:text-slate-600 italic text-sm">
                                Chưa có phiên bản nào.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <template x-teleport="body">
    <div x-cloak x-show="openPreviewModal" class="fixed inset-0 z-[120] overflow-y-auto" x-transition.opacity>
        <div class="flex items-center justify-center min-h-screen p-4 text-center">
            <div class="fixed inset-0 bg-gray-900/50 dark:bg-gray-900/80 backdrop-blur-sm transition-opacity" @click="openPreviewModal = false"></div>
            <div class="relative bg-white dark:bg-gray-900 rounded-xl text-left shadow-xl w-full max-w-6xl transform transition-all ring-1 ring-gray-950/5 dark:ring-white/10 flex flex-col h-[85vh] overflow-hidden">
                <div class="flex flex-col h-full p-6">
                    <div class="flex justify-between items-center border-b border-slate-200/60 dark:border-slate-700 pb-5 mb-6 shrink-0">
                        <div class="flex items-center gap-4">
                            <div class="bg-teal-500 p-2.5 rounded-2xl shadow-sm text-white">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-lg text-slate-800 dark:text-white leading-none">
                                    Chi tiết phiên bản nội dung
                                </h3>
                                <p class="text-xs text-slate-500 mt-1">Xem trước nội dung, lời bài hát và các bài tập điền từ.</p>
                            </div>
                        </div>
                        <button type="button" @click.stop.prevent="openPreviewModal = false" class="w-10 h-10 flex items-center justify-center bg-slate-100 hover:bg-red-50 text-slate-400 hover:text-red-500 rounded-full transition-all duration-200 border border-transparent hover:border-red-100 group">
                            <svg class="w-5 h-5 group-hover:rotate-90 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </button>
                    </div>
                    
                    <div class="flex items-center gap-2.5 bg-slate-100/80 dark:bg-slate-800/50 p-1.5 rounded-2xl mb-6 shrink-0 w-max border border-slate-200/50 overflow-x-auto max-w-full">
                        <button type="button" @click.stop.prevent="activeViewTab = 'transcript'" 
                            :class="activeViewTab === 'transcript' ? 'bg-white text-teal-700 shadow-[0_4px_12px_rgba(0,0,0,0.05)] font-bold ring-1 ring-slate-200' : 'text-slate-500 hover:text-slate-900 hover:bg-white/50'"
                            class="px-5 py-2 text-[13px] rounded-xl transition-all duration-200 flex items-center gap-2 whitespace-nowrap"
                        >
                            <svg class="w-4 h-4" :class="activeViewTab === 'transcript' ? 'text-teal-500' : 'text-slate-400'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"></path></svg>
                            Kịch bản gốc
                        </button>

                        <button type="button" @click.stop.prevent="activeViewTab = 'lines'" 
                            :class="activeViewTab === 'lines' ? 'bg-white text-emerald-700 shadow-[0_4px_12px_rgba(0,0,0,0.05)] font-bold ring-1 ring-slate-200' : 'text-slate-500 hover:text-slate-900 hover:bg-white/50'"
                            class="px-5 py-2 text-[13px] rounded-xl transition-all duration-200 flex items-center gap-2 whitespace-nowrap"
                        >
                            <svg class="w-4 h-4" :class="activeViewTab === 'lines' ? 'text-emerald-500' : 'text-slate-400'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3"></path></svg>
                            Lưới timeline
                        </button>
                        
                        <div class="w-px h-6 bg-slate-300/50 mx-1"></div>

                        <template x-for="(cloze, idx) in previewClozes" :key="idx">
                            <button type="button" @click.stop.prevent="activeViewTab = 'cloze'; activeClozeIdx = idx; activeClozeLevel = 'easy';"
                                :class="(activeViewTab === 'cloze' && activeClozeIdx === idx) ? 'bg-white text-indigo-700 shadow-[0_4px_12px_rgba(0,0,0,0.05)] font-bold ring-1 ring-slate-200' : 'text-slate-500 hover:text-slate-900 hover:bg-white/50'"
                                class="px-5 py-2 text-[13px] rounded-xl transition-all duration-200 flex items-center gap-2 whitespace-nowrap"
                            >
                                <svg class="w-4 h-4" :class="(activeViewTab === 'cloze' && activeClozeIdx === idx) ? 'text-indigo-500' : 'text-slate-400'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                Bài chép chính tả <span x-text="idx + 1"></span>
                            </button>
                        </template>

                        <template x-if="previewClozes.length === 0">
                            <button type="button" @click.stop.prevent="activeViewTab = 'cloze_empty'" 
                                :class="activeViewTab === 'cloze_empty' ? 'bg-white text-amber-600 shadow font-bold ring-1 ring-amber-100' : 'text-slate-400 hover:text-slate-600 hover:bg-white/50'"
                                class="px-5 py-2 text-[13px] rounded-xl transition-all duration-200 flex items-center gap-2 whitespace-nowrap opacity-80"
                            >
                                <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                Chưa có bài chép chính tả
                            </button>
                        </template>
                    </div>

                    <div class="bg-gray-50 dark:bg-gray-900/50 rounded-xl border border-gray-200 dark:border-gray-700 flex-1 flex flex-col min-h-0 overflow-hidden relative ring-1 ring-gray-950/5 dark:ring-white/10">
                        
                        <div x-show="activeViewTab === 'transcript'" class="flex flex-col h-full" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0">
                            <div class="p-6 flex-1 overflow-y-auto custom-scrollbar">
                                <div class="bg-white dark:bg-gray-900 p-8 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 max-w-4xl mx-auto">
                                    <h4 class="text-[10px] font-black text-teal-600 uppercase mb-6 tracking-[0.2em] flex items-center gap-2">
                                        <span class="w-5 h-0.5 bg-teal-500 rounded-full"></span>
                                        Nguồn kịch bản gốc
                                    </h4>
                                    <p x-text="previewText" class="cms-script-preview leading-[2.2] text-xl md:text-2xl text-slate-700 dark:text-slate-200 select-text text-left" style="white-space: pre-wrap !important; word-break: break-word; text-align: left !important;"></p>
                                </div>
                            </div>
                        </div>

                        <div x-show="activeViewTab === 'lines'" class="flex flex-col h-full bg-slate-50/50 dark:bg-slate-950/30" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4">
                            <div class="px-8 py-4 bg-white dark:bg-slate-900 border-b border-slate-200/60 flex justify-between items-center z-10 shadow-sm">
                                <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider flex items-center gap-2">
                                    <span class="relative flex h-2.5 w-2.5">
                                      <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                      <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                                    </span>
                                    Mốc thời gian từng đoạn
                                </h4>
                                <span class="text-xs font-black bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300 px-3 py-1 rounded-full ring-1 ring-emerald-200" x-text="previewLines.length + ' mốc'"></span>
                            </div>
                            
                            <div class="flex-1 overflow-y-auto p-8 space-y-4 custom-scrollbar">
                                <template x-for="(line, index) in previewLines" :key="index">
                                    <div class="group flex gap-6 bg-white dark:bg-slate-800 p-5 rounded-2xl shadow-sm hover:shadow-xl hover:shadow-emerald-900/5 border border-slate-200/60 hover:border-emerald-400 transition-all duration-300 transform hover:-translate-y-0.5 relative overflow-hidden">
                                        <div class="absolute left-0 top-0 bottom-0 w-1 bg-emerald-500 scale-y-0 group-hover:scale-y-100 transition-transform duration-300 origin-top"></div>
                                        
                                        <div class="flex flex-col shrink-0 w-32">
                                            <div class="bg-slate-50 dark:bg-slate-900 p-3 rounded-xl border border-slate-100 dark:border-slate-700 text-center shadow-inner relative group-hover:border-emerald-100 transition-colors">
                                                <div class="text-[10px] uppercase font-bold text-slate-400 tracking-widest mb-1">BẮT ĐẦU</div>
                                                <span class="text-sm font-mono font-black text-emerald-600 dark:text-emerald-400" x-text="(line.s / 1000).toFixed(3) + 's'"></span>
                                                <div class="h-px bg-gradient-to-r from-transparent via-slate-200 to-transparent my-2"></div>
                                                <div class="text-[10px] uppercase font-bold text-slate-400 tracking-widest mb-1">KẾT THÚC</div>
                                                <span class="text-xs font-mono font-bold text-slate-500 dark:text-slate-400" x-text="(line.e / 1000).toFixed(3) + 's'"></span>
                                            </div>
                                        </div>
                                        <div class="flex-1 flex items-center">
                                            <p class="text-slate-800 dark:text-slate-200 font-medium text-lg leading-relaxed select-text group-hover:text-emerald-900 dark:group-hover:text-white transition-colors" x-text="line.t"></p>
                                        </div>
                                    </div>
                                </template>
                                <template x-if="previewLines.length === 0">
                                    <div class="flex flex-col items-center justify-center h-full py-32 text-slate-400">
                                        <div class="p-6 bg-slate-100 rounded-full mb-4 shadow-inner text-slate-300">
                                            <svg class="w-16 h-16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3"></path></svg>
                                        </div>
                                        <span class="font-bold uppercase tracking-widest text-xs">Chưa có mốc thời gian</span>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div x-show="activeViewTab === 'cloze'" class="flex flex-col h-full bg-indigo-50/30 dark:bg-slate-950/40" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4">
                            <template x-if="previewClozes[activeClozeIdx]">
                                <div class="flex flex-col h-full">
                                    <div class="px-8 py-5 bg-white dark:bg-slate-900 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-4 shrink-0 z-10 shadow-sm">
                                        <div class="flex items-center gap-3 bg-slate-100/80 p-1.5 rounded-2xl shadow-inner border border-slate-200/50">
                                            <button type="button" @click.stop.prevent="activeClozeLevel = 'easy'" 
                                                :class="activeClozeLevel === 'easy' ? 'bg-white text-teal-700 shadow-[0_4px_12px_rgba(0,0,0,0.05)] font-bold ring-1 ring-slate-200 scale-105' : 'text-slate-500 hover:text-slate-800 hover:bg-white/50'"
                                                class="px-5 py-2 text-xs rounded-xl transition-all duration-300 transform flex items-center gap-2">
                                                <span class="w-2 h-2 rounded-full" :class="activeClozeLevel === 'easy' ? 'bg-teal-500' : 'bg-slate-300'"></span>
                                                DỄ
                                                <span class="bg-slate-100 text-[10px] px-1.5 py-0.5 rounded border font-mono text-slate-500" x-text="previewClozes[activeClozeIdx].easy_count"></span>
                                            </button>
                                            <button type="button" @click.stop.prevent="activeClozeLevel = 'hard'" 
                                                :class="activeClozeLevel === 'hard' ? 'bg-white text-red-700 shadow-[0_4px_12px_rgba(0,0,0,0.05)] font-bold ring-1 ring-slate-200 scale-105' : 'text-slate-500 hover:text-slate-800 hover:bg-white/50'"
                                                class="px-5 py-2 text-xs rounded-xl transition-all duration-300 transform flex items-center gap-2">
                                                <span class="w-2 h-2 rounded-full" :class="activeClozeLevel === 'hard' ? 'bg-red-500 animate-pulse' : 'bg-slate-300'"></span>
                                                KHÓ
                                                <span class="bg-slate-100 text-[10px] px-1.5 py-0.5 rounded border font-mono text-slate-500" x-text="previewClozes[activeClozeIdx].hard_count"></span>
                                            </button>
                                        </div>
                                        
                                        <div class="flex items-center gap-4">
                                            <div class="hidden md:block text-right">
                                                <div class="text-[10px] text-slate-400 font-black uppercase tracking-wider">Ngày tạo</div>
                                                <div class="text-xs font-bold text-slate-700" x-text="previewClozes[activeClozeIdx].created"></div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex-1 overflow-y-auto p-12 relative flex flex-col items-center">
                                        <div class="bg-white dark:bg-gray-900 p-8 md:p-12 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 max-w-4xl w-full relative z-10">
                                            <div class="w-12 h-1.5 bg-indigo-200 rounded-full mb-8 mx-auto opacity-50"></div>
                                            
                                            <div class="relative">
                                                <p x-show="activeClozeLevel === 'easy'" x-text="previewClozes[activeClozeIdx].easy_masked" 
                                                    class="cms-script-preview leading-[2.5] text-xl md:text-2xl text-slate-700 dark:text-slate-200 tracking-wide text-left"
                                                    style="white-space: pre-wrap !important; word-break: break-word; text-align: left !important;"
                                                    x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="opacity-0 filter blur-sm">
                                                </p>
                                                <p x-show="activeClozeLevel === 'hard'" x-text="previewClozes[activeClozeIdx].hard_masked" 
                                                    class="cms-script-preview leading-[2.5] text-xl md:text-2xl text-slate-700 dark:text-slate-200 tracking-wide text-left"
                                                    style="white-space: pre-wrap !important; word-break: break-word; text-align: left !important;"
                                                    x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="opacity-0 filter blur-sm">
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div x-show="activeViewTab === 'cloze_empty'" class="flex flex-col h-full items-center justify-center bg-gray-50 dark:bg-gray-900" x-transition:enter="transition duration-300">
                            <div class="relative mb-8">
                                <div class="absolute inset-0 bg-indigo-100 rounded-full scale-150 blur-3xl opacity-40"></div>
                                <div class="relative w-24 h-24 bg-white rounded-xl shadow-sm flex items-center justify-center text-indigo-500 border border-indigo-50 rotate-6 hover:rotate-0 transition-transform duration-500">
                                    <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                                </div>
                            </div>
                            <h3 class="text-2xl font-bold text-slate-800 tracking-tight">Không có bài tập</h3>
                            <p class="text-slate-500 max-w-md text-center mt-2 mb-10 leading-relaxed text-sm">
                                Phiên bản này chưa có bài chép chính tả. Hãy tạo từ trang chỉnh sửa bài nghe.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </template>

    <template x-teleport="body">
    <div x-cloak x-show="openConfirmPublish" class="fixed inset-0 z-[130] overflow-y-auto" x-transition.opacity>
        <div class="flex items-center justify-center min-h-screen p-4 text-center">
            <div class="fixed inset-0 bg-gray-900/50 dark:bg-gray-900/80 backdrop-blur-sm transition-opacity"></div>
            <div class="relative bg-white dark:bg-gray-900 rounded-xl p-8 text-center shadow-xl max-w-md w-full transform transition-all ring-1 ring-gray-950/5 dark:ring-white/10" @click.away="openConfirmPublish = false">
                
                <div class="w-20 h-20 rounded-[2rem] bg-amber-50 text-amber-500 flex items-center justify-center mx-auto mb-6 shadow-inner relative group">
                    <div class="absolute inset-0 bg-amber-200 rounded-[2rem] animate-ping opacity-20 group-hover:opacity-40"></div>
                    <svg class="w-10 h-10 relative z-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                </div>

                <h3 class="text-2xl font-black text-slate-900 tracking-tight mb-3">Đánh dấu chờ phát hành?</h3>
                
                <div class="bg-slate-50 p-5 rounded-2xl border border-slate-100 text-left mb-8 relative overflow-hidden shadow-inner">
                    <div class="absolute top-0 right-0 w-16 h-16 bg-emerald-50 rounded-bl-full flex items-center justify-center text-emerald-500 font-black text-xl pt-2 pr-2 translate-x-2 -translate-y-2">v<span x-text="targetPublishVer"></span></div>
                    <div class="text-xs font-medium text-slate-500 leading-relaxed space-y-3">
                        <div class="flex gap-2"><span class="text-amber-500">📦</span> <span>Phiên bản chuyển sang <strong>chờ phát hành</strong> — chưa lên app.</span></div>
                        <div class="flex gap-2"><span class="text-emerald-500">✅</span> <span>Bạn có thể chỉnh VP, bật hiển thị app, metadata trước khi chốt.</span></div>
                        <div class="flex gap-2"><span class="text-slate-400">🔒</span> <span>Bấm <strong>Lưu thay đổi</strong> để đưa phiên bản này lên app.</span></div>
                    </div>
                </div>

                <div class="space-y-3">
                    <button type="button"
                        @click="$wire.stageDraftForPublish(targetPublishId); openConfirmPublish = false;"
                        style="width: 100%; padding: 16px; background: linear-gradient(135deg, #f97316 0%, #ea580c 100%); color: #ffffff; font-weight: 900; border-radius: 16px; box-shadow: 0 10px 15px -3px rgba(234, 88, 12, 0.3); border: none; text-transform: uppercase; letter-spacing: 0.05em; font-size: 14px; cursor: pointer; transition: all 0.3s ease;"
                        onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 15px 20px -3px rgba(234, 88, 12, 0.4)';"
                        onmouseout="this.style.transform='none'; this.style.boxShadow='0 10px 15px -3px rgba(234, 88, 12, 0.3)';"
                    >
                        📦 Xác nhận chờ phát hành
                    </button>
                    <div style="font-size: 12px; color: #9a3412; font-weight: 600; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 12px; padding: 12px; margin-top: 12px; text-align: left; line-height: 1.5;">
                        ℹ️ Sau bước này, bấm <strong>Lưu thay đổi</strong> ở đầu trang để phát hành lên app. Học viên chỉ thấy bản mới sau khi lưu.
                    </div>
                    <button type="button" 
                        @click="openConfirmPublish = false" 
                        style="width: 100%; padding: 12px; color: #64748b; font-weight: 700; border-radius: 12px; background: transparent; border: 1px solid #e2e8f0; font-size: 14px; cursor: pointer; transition: all 0.2s;"
                        onmouseover="this.style.background='#f8fafc'; this.style.color='#334155';"
                        onmouseout="this.style.background='transparent'; this.style.color='#64748b';"
                    >
                        Hủy thao tác
                    </button>
                </div>
            </div>
        </div>
    </div>
    </template>
    @endif
</div>


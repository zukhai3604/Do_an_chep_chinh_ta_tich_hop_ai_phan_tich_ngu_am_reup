@php

    use App\Filament\Support\CmsContentLabels;



    $record = $record ?? (isset($getRecord) ? $getRecord() : null);

    if (!$record) {

        return;

    }



    $livewire = $livewire ?? $this ?? null;

    $workingId = ($livewire && property_exists($livewire, 'workingSnapshotId') ? $livewire->workingSnapshotId : null)

        ?? session('audio_working_snap_' . $record->id)

        ?? $record->current_snapshot_id;



    $snapshot = $workingId

        ? \App\Models\AudioSnapshot::where('id', $workingId)->where('audio_id', $record->id)->first()

        : null;



    if (!$snapshot) {

        $snapshot = $record->resolvedSnapshot();

    }



    if (!$snapshot) {

        return;

    }



    $liveSnapshot = $record->current_snapshot_id

        ? \App\Models\AudioSnapshot::where('id', $record->current_snapshot_id)

            ->where('audio_id', $record->id)

            ->first()

        : null;



    $isLive = $liveSnapshot

        && $snapshot->id === $liveSnapshot->id

        && $snapshot->status === 'published';



    $isPending = $snapshot->status === 'pending_publish';

    $isWorkingDifferentFromApp = $liveSnapshot && $snapshot->id !== $liveSnapshot->id;

    $hasDirtyScript = $record->hasDirtyScriptForSnapshot($snapshot);



    $containerClass = $isLive

        ? 'from-emerald-600 to-teal-600 border-emerald-300/30'

        : ($isPending ? 'from-amber-500 to-orange-500 border-amber-300/30' : 'from-indigo-600 to-violet-600 border-violet-300/30');

    $badgeLabel = $isLive ? 'Đang phát hành' : ($isPending ? 'Chờ phát hành' : 'Bản nháp');

@endphp



<div class="flex flex-col gap-2" wire:key="working-banner-wrap-{{ $record->id }}-{{ $snapshot->id }}">

    <div

        wire:key="working-banner-{{ $record->id }}-{{ $snapshot->id }}"

        class="cms-audio-context-banner flex flex-wrap items-center gap-3 rounded-2xl border bg-gradient-to-r p-4 shadow-sm {{ $containerClass }}"

    >

        <div class="flex min-w-0 flex-1 items-center gap-3">

            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-white/25 bg-white/15 text-white">

                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>

            </div>

            <div class="min-w-0">

                <div class="flex flex-wrap items-center gap-2">

                    <span class="text-[10px] font-black uppercase tracking-widest text-white/75">Bối cảnh làm việc</span>

                    <span class="rounded-full border border-white/25 bg-white/15 px-2 py-0.5 text-[10px] font-black uppercase tracking-wide text-white">{{ $badgeLabel }}</span>

                    @if($snapshot->is_verified)

                        <span class="rounded-full border border-white/20 bg-white/10 px-2 py-0.5 text-[10px] font-bold text-white">✅ {{ \App\Filament\Support\CmsContentLabels::DA_KHOP_AUDIO }}</span>

                    @else

                        <span class="rounded-full border border-white/20 bg-white/10 px-2 py-0.5 text-[10px] font-bold text-white">⚠️ {{ \App\Filament\Support\CmsContentLabels::CHUA_KHOP_AUDIO }}</span>

                    @endif

                </div>

                <p class="mt-0.5 text-lg font-black leading-tight text-white">

                    Phiên bản <span class="tabular-nums">v{{ $snapshot->version }}</span>

                </p>

            </div>

        </div>



        @if($isLive)

            <p class="w-full text-[11px] font-semibold text-white/90 sm:max-w-md sm:text-right lg:w-auto lg:flex-1">

                📱 Học viên trên app đang học phiên bản này.

            </p>

        @elseif($isWorkingDifferentFromApp && $liveSnapshot)

            <div class="w-full rounded-xl border border-white/20 bg-white/10 px-3 py-2 text-[11px] font-medium text-white sm:ml-auto sm:max-w-lg lg:w-auto lg:flex-1">

                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">

                    <span>

                        📱 <strong>App đang dùng:</strong>

                        v{{ $liveSnapshot->version }}

                        <span class="opacity-80">({{ CmsContentLabels::trangThaiPhienBan($liveSnapshot->status) }})</span>

                    </span>

                    <span class="hidden text-white/40 sm:inline">|</span>

                    <span>

                        ✏️ <strong>Bạn đang sửa:</strong>

                        v{{ $snapshot->version }}

                        <span class="opacity-80">({{ CmsContentLabels::trangThaiPhienBan($snapshot->status) }})</span>

                    </span>

                </div>

                <p class="mt-1 text-[10px] text-white/70">Thay đổi chưa lên app cho đến khi bấm phát hành và lưu form.</p>

            </div>

        @else

            <p class="w-full text-[11px] font-medium text-white/75 sm:max-w-md sm:text-right lg:w-auto lg:flex-1">

                Chưa phát hành lên app — chọn phiên bản ở bảng bên dưới để biên tập.

            </p>

        @endif

    </div>



    @if($hasDirtyScript)

        <div

            wire:key="dirty-script-{{ $record->id }}-{{ $snapshot->id }}"

            class="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-amber-950 shadow-sm dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100"

        >

            <x-heroicon-o-exclamation-triangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" />

            <div class="min-w-0 flex-1 space-y-1 text-sm">

                <p class="font-black uppercase tracking-wide">Kịch bản gốc lệch phiên bản đang chọn</p>

                <p class="leading-relaxed">

                    Nội dung trong <strong>kịch bản gốc</strong> khác với phiên bản <strong>v{{ $snapshot->version }}</strong>.

                    Mở <strong>{{ \App\Filament\Support\CmsContentLabels::SUA_LOI_THOAI }}</strong> → bấm <strong>{{ \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI }}</strong> để đồng bộ,

                    hoặc chọn đúng phiên bản trong bảng quản lý bên dưới.

                </p>

            </div>

        </div>

    @endif

</div>


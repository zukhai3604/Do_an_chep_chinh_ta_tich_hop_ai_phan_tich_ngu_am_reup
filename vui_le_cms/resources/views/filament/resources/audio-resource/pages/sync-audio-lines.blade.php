<x-filament-panels::page>
    <div class="ls-wrapper">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
        <script src="https://unpkg.com/wavesurfer.js@7/dist/wavesurfer.min.js"></script>

        <style>
            :root {
                --p-500: var(--primary-500, #6366f1);
                --p-600: var(--primary-600, #4f46e5);
                --bg: var(--gray-50, #f9fafb);
                --surf: #ffffff;
                --brd: var(--gray-200, #e5e7eb);
                --txt: var(--gray-900, #111827);
                --txt-m: var(--gray-500, #6b7280);
            }

            .dark :root {
                --bg: #09090b;
                --surf: var(--gray-900, #18181b);
                --brd: var(--gray-800, #27272a);
                --txt: var(--gray-100, #f9fafb);
                --txt-m: var(--gray-400, #a1a1aa);
            }

            .ls-container {
                font-family: var(--cms-font, var(--font-family, Inter)), ui-sans-serif, system-ui;
                color: var(--txt);
            }

            .ls-mono {
                font-family: inherit;
                font-variant-numeric: tabular-nums;
            }

            .ls-card {
                background: var(--surf);
                border: 1px solid var(--brd);
                border-radius: 0.75rem;
                box-shadow: var(--shadow-sm, 0 1px 2px 0 rgba(0, 0, 0, 0.05));
            }

            .ls-player-section {
                padding: 1.25rem 1.5rem;
                display: flex;
                align-items: center;
                gap: 1.5rem;
                background: var(--surf);
                position: sticky;
                top: 0;
                z-index: 20;
                border-bottom: 1px solid var(--brd);
            }

            .ls-play-circle {
                width: 3.5rem;
                height: 3.5rem;
                border-radius: 9999px;
                background: var(--p-600);
                color: white;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: all 0.2s;
                box-shadow: 0 4px 12px rgba(var(--primary-600-rgb, 79, 70, 229), 0.3);
                flex-shrink: 0;
                border: none;
                cursor: pointer;
            }

            .ls-play-circle:hover {
                transform: scale(1.05);
                filter: brightness(1.1);
            }

            .ls-time-display {
                font-size: 2.25rem;
                font-weight: 800;
                font-variant-numeric: tabular-nums;
                letter-spacing: -0.05em;
                color: var(--p-600);
                min-width: 140px;
            }

            .ls-wave-container {
                flex: 1;
                min-width: 0;
                height: 60px;
                background: rgba(var(--gray-500-rgb, 107, 114, 128), 0.05);
                border-radius: 0.5rem;
                padding: 4px;
            }

            .ls-btn-group {
                display: flex;
                background: rgba(var(--gray-500-rgb, 107, 114, 128), 0.05);
                border-radius: 0.6rem;
                padding: 0.25rem;
                gap: 0.25rem;
                border: 1px solid var(--brd);
            }

            .ls-btn-group-item {
                flex: 1;
                padding: 0.35rem 0.75rem;
                font-size: 0.75rem;
                font-weight: 700;
                color: var(--txt-m);
                background: transparent;
                border: none;
                border-radius: 0.4rem;
                cursor: pointer;
                transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
                white-space: nowrap;
                text-align: center;
            }

            .ls-btn-group-item:hover {
                color: var(--txt);
                background: rgba(var(--gray-500-rgb, 107, 114, 128), 0.05);
            }

            .ls-btn-group-item.active {
                background: var(--surf);
                color: var(--p-600);
                box-shadow: 0 1px 3px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
                border: 1px solid var(--brd);
            }

            .ls-main-grid {
                display: grid;
                grid-template-columns: 450px 1fr;
                gap: 2rem;
                margin-top: 1.5rem;
            }

            @media (max-width: 1023px) {
                .ls-main-grid {
                    grid-template-columns: 1fr;
                    gap: 1.25rem;
                }

                .ls-timeline-card {
                    min-height: 360px;
                }
            }

            .ls-sidebar-item {
                margin-bottom: 1.5rem;
            }

            .ls-sidebar-label {
                font-size: 0.7rem;
                font-weight: 800;
                color: var(--txt-m);
                text-transform: uppercase;
                letter-spacing: 0.1em;
                margin-bottom: 0.75rem;
                display: flex;
                align-items: center;
                gap: 0.5rem;
            }

            .ls-timeline-card {
                flex: 1;
                display: flex;
                flex-direction: column;
                overflow: hidden;
                min-height: 500px;
            }

            .ls-timeline-header {
                padding: 1rem 1.5rem;
                background: rgba(var(--gray-500-rgb, 107, 114, 128), 0.02);
                border-bottom: 1px solid var(--brd);
                display: flex;
                align-items: center;
                justify-content: space-between;
            }

            .ls-line-row {
                display: flex;
                align-items: flex-start;
                gap: 1rem;
                padding: 1rem 1.5rem;
                border-bottom: 1px solid var(--brd);
                transition: all 0.2s;
                position: relative;
            }

            .ls-line-row:hover {
                background: rgba(var(--primary-500-rgb, 99, 102, 241), 0.03);
            }

            .ls-line-row.selected {
                background: rgba(var(--primary-500-rgb, 99, 102, 241), 0.08);
            }

            .ls-input-text {
                width: 100%;
                border: none;
                background: transparent;
                padding: 0;
                font-size: 0.95rem;
                line-height: 1.6;
                font-weight: 500;
                outline: none;
                color: var(--txt);
                resize: none;
                font-family: inherit;
            }

            .ls-time-badge {
                padding: 0.2rem 0.5rem;
                border-radius: 0.375rem;
                background: rgba(var(--gray-500-rgb, 107, 114, 128), 0.08);
                font-variant-numeric: tabular-nums;
                font-size: 0.7rem;
                font-weight: 700;
                cursor: pointer;
                border: 1px solid transparent;
                transition: all 0.2s;
            }

            .ls-time-badge:hover {
                background: var(--p-600);
                color: white;
            }

            .ls-btn-ghost {
                padding: 0.4rem;
                border-radius: 0.375rem;
                color: var(--txt-m);
                transition: all 0.2s;
                background: transparent;
                border: none;
                cursor: pointer;
            }

            .ls-btn-ghost:hover {
                background: var(--brd);
                color: var(--txt);
            }

            .ls-btn-primary {
                background: var(--p-600);
                color: white;
                padding: 0.6rem 1rem;
                border-radius: 0.5rem;
                font-weight: 700;
                font-size: 0.8rem;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                transition: all 0.2s;
                border: none;
                cursor: pointer;
            }

            .ls-btn-primary:hover {
                filter: brightness(1.1);
                transform: translateY(-1px);
            }

            .ls-scroll {
                overflow-y: auto;
            }

            .ls-scroll::-webkit-scrollbar {
                width: 5px;
            }

            .ls-scroll::-webkit-scrollbar-thumb {
                background: var(--brd);
                border-radius: 10px;
            }

            .ls-empty {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                padding: 4rem 2rem;
                color: var(--txt-m);
                opacity: 0.5;
            }

            [x-cloak] {
                display: none !important;
            }
        </style>

        <div x-data="lyricEditor($wire)" x-init="init()" class="ls-container flex flex-col"
            style="height: calc(100vh - 120px);"
            @if($this->isWhisperProcessing()) wire:poll.5s="checkWhisperStatus" @endif>

            @if($this->isReadOnly)
                <div class="mb-4 p-4 bg-rose-50 border-2 border-rose-200 dark:bg-rose-950/30 dark:border-rose-900 rounded-2xl flex items-center gap-4 shadow-sm animate-in slide-in-from-top-4 duration-500">
                    <div class="shrink-0 w-12 h-12 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center shadow-inner">
                        <svg class="w-6 h-6 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <div>
                        <div class="text-rose-800 dark:text-rose-300 font-black text-lg uppercase tracking-tight leading-tight">CHẾ ĐỘ CHỈ XEM (READ-ONLY)</div>
                        <div class="text-rose-600 dark:text-rose-400 text-sm font-bold">⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!</div>
                    </div>
                </div>
            @endif

            <div class="ls-card ls-player-section shrink-0">
                <button class="ls-play-circle" @click="togglePlay">
                    <template x-if="!isPlaying"><svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M8 5v14l11-7z" />
                        </svg></template>
                    <template x-if="isPlaying"><svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z" />
                        </svg></template>
                </button>

                <div class="shrink-0">
                    <div class="ls-sidebar-label ls-mono" style="margin-bottom: 2px;">Vị trí hiện tại</div>
                    <div class="ls-time-display" x-text="format(currentTime * 1000)">00:00.0</div>
                </div>

                <div class="ls-wave-container" wire:ignore>
                    <template x-if="waveformSkipped">
                        <div class="ls-mono" style="font-size: 12px; color: var(--txt-m); padding: 12px 0;">
                            Sóng âm tắt cho bài dài (&gt;10 phút) để tránh treo trình duyệt. Dùng nút phát và timeline bên dưới.
                        </div>
                    </template>
                    <div x-show="!waveformSkipped" x-ref="waveform"></div>
                </div>

                <div class="flex flex-col gap-2 shrink-0">
                    <div class="flex items-center gap-2">
                        <span class="ls-mono" style="font-size: 10px; font-weight: 700; color: var(--txt-m);">THU
                            PHÓNG</span>
                        <input type="range" min="0" max="600" x-model="zoomLevel" @input="updateZoom()"
                            class="w-24 accent-indigo-600">
                    </div>
                    <div class="ls-btn-group">
                        @foreach([0.5, 1.0, 1.5] as $rate)
                            <button class="ls-btn-group-item" :class="playbackRate == {{ $rate }} ? 'active' : ''"
                                @click="setSpeed({{ $rate }})">{{ $rate }}x</button>
                        @endforeach
                    </div>
                </div>

                <div class="shrink-0 flex items-center gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-2 rounded-2xl shadow-sm ml-auto">
                    <div class="flex flex-col px-4 py-1.5 bg-slate-50 dark:bg-slate-800 border border-slate-100 dark:border-slate-700 rounded-xl items-center justify-center">
                        <div class="text-[8px] font-black text-slate-400 tracking-[0.15em] uppercase leading-none mb-1">BẢN CHỤP</div>
                        <div class="text-lg font-black text-slate-800 dark:text-slate-100 ls-mono leading-none">v{{ $snapshotVersion ?? '?' }}</div>
                    </div>
                    
                    @if($snapshotStatus === 'draft')
                        <div class="flex flex-col px-4 py-1.5 bg-amber-50 border border-amber-100 rounded-xl items-center justify-center ring-1 ring-amber-200/30 animate-pulse">
                            <div class="text-[8px] font-black text-amber-500 tracking-[0.15em] uppercase leading-none mb-1 flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span> STATE
                            </div>
                            <div class="text-xs font-black text-amber-700 ls-mono uppercase leading-none tracking-wider">BẢN NHÁP</div>
                        </div>
                    @elseif($snapshotStatus === 'published')
                        <div class="flex flex-col px-4 py-1.5 bg-emerald-50 border border-emerald-100 rounded-xl items-center justify-center ring-1 ring-emerald-200/30">
                            <div class="text-[8px] font-black text-emerald-500 tracking-[0.15em] uppercase leading-none mb-1 flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping absolute"></span>
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 relative"></span> STATE
                            </div>
                            <div class="text-xs font-black text-emerald-700 ls-mono uppercase leading-none tracking-wider">ĐÃ PHÁT HÀNH</div>
                        </div>
                    @else
                        <div class="flex flex-col px-4 py-1.5 bg-slate-50 border border-slate-200 rounded-xl items-center justify-center opacity-60">
                            <div class="text-[8px] font-black text-slate-400 tracking-[0.15em] uppercase leading-none mb-1">TRẠNG THÁI</div>
                            <div class="text-xs font-black text-slate-600 ls-mono uppercase leading-none">{{ strtoupper(match($snapshotStatus ?? 'unknown') {
                                'draft' => 'bản nháp',
                                'published', 'live' => 'live',
                                'archived' => 'đã lưu trữ',
                                'pending_publish' => 'chờ phát hành',
                                default => $snapshotStatus ?? 'không rõ',
                            }) }}</div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="ls-main-grid flex-1 min-h-0">

                <div class="ls-sidebar ls-scroll">


                    <button class="ls-btn-primary w-full justify-center mb-4 disabled:opacity-50 disabled:cursor-not-allowed"
                        wire:click="runWhisper"
                        @if($this->isReadOnly) disabled @endif
                        wire:loading.attr="disabled">
                        <span wire:loading.remove class="flex items-center gap-2 justify-center w-full">
                            <svg width="18" height="18" class="text-white animate-pulse" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M5 2a1 1 0 011 1v1h1a1 1 0 010 2H6v1a1 1 0 01-2 0V6H3a1 1 0 010-2h1V3a1 1 0 011-1zm0 10a1 1 0 011 1v1h1a1 1 0 110 2H6v1a1 1 0 11-2 0v-1H3a1 1 0 110-2h1v-1a1 1 0 011-1zM12 2a1 1 0 01.967.744L14.146 7.2 18.5 8.375a1 1 0 010 1.93l-4.353 1.176-1.18 4.453a1 1 0 01-1.934 0l-1.18-4.452L5.5 10.306a1 1 0 010-1.93l4.353-1.176 1.18-4.453A1 1 0 0112 2z" clip-rule="evenodd"/>
                            </svg>
                            {{ \App\Filament\Support\CmsContentLabels::TAO_CAC_DOAN_LOI }}
                        </span>
                        <span wire:loading class="flex items-center gap-2 justify-center w-full">
                            <svg class="animate-spin" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            Đang tạo đoạn...
                        </span>
                    </button>

                    <button class="ls-btn-primary w-full justify-center mb-6 bg-slate-600 hover:bg-slate-700"
                        @click="addLine()"
                        :disabled="isReadOnly"
                        :style="isReadOnly ? 'opacity: 0.5; cursor: not-allowed;' : ''">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="3"
                            viewBox="0 0 24 24">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        THÊM DÒNG MỚI
                    </button>

                    <div class="ls-sidebar-item">
                        <div class="ls-sidebar-label">
                            <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5"
                                viewBox="0 0 24 24">
                                <path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            Hướng dẫn
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-[11px] leading-relaxed text-slate-600 dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-300">
                            <p class="font-bold text-slate-800 dark:text-slate-100 mb-2">Bước 2 — Đồng bộ lời với âm thanh</p>
                            <p><strong>Kịch bản là nguồn sự thật</strong> — mỗi đoạn hiển thị = một dòng xuống dòng trong kịch bản đã lưu.</p>
                            <p class="mt-2"><strong>Bước 1</strong> ({{ \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI }}) ghi mốc thời gian <strong>từng từ</strong>. Bấm <strong>{{ \App\Filament\Support\CmsContentLabels::TAO_CAC_DOAN_LOI }}</strong> để chia các đoạn — không sửa từ đỏ; nếu còn từ đỏ hãy quay lại bước 1.</p>
                        </div>
                    </div>

                    <div class="ls-sidebar-item">
                        <div class="ls-sidebar-label">
                            <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5"
                                viewBox="0 0 24 24">
                                <path
                                    d="M9 12h6M9 16h6M9 8h6M5 4h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V5a1 1 0 011-1z" />
                            </svg>
                            Kịch bản gốc
                        </div>
                        <div
                            class="ls-card p-5 text-[13px] font-medium leading-relaxed text-slate-600 bg-slate-50/50 border-dashed max-h-[500px] overflow-y-auto ls-scroll shadow-inner" style="white-space: pre-line !important;">
                            {{ trim($snapshotTranscript) ?: 'Chưa có nội dung kịch bản gốc.' }}
                        </div>
                    </div>
                </div>

                <div class="ls-card ls-timeline-card">
                    <div class="ls-timeline-header">
                        <div class="flex items-center gap-4">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" @click="toggleSelectAll($event.target.checked)"
                                    class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-600">
                                <span class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Chọn tất
                                    cả</span>
                            </label>
                            <div class="h-4 w-[1px] bg-slate-200 dark:bg-slate-700"></div>
                            <span class="ls-mono text-[10px] font-black text-indigo-500"
                                x-text="lines.length + ' DÒNG'"></span>
                        </div>

                        <div class="flex items-center gap-2">
                            <div x-show="hasUnsavedChanges" x-cloak
                                class="flex items-center gap-1.5 px-2 py-1 bg-orange-100 border border-orange-300 text-orange-700 rounded-lg text-[10px] font-black uppercase tracking-wider animate-pulse">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                Chưa lưu
                            </div>

                            <div x-show="selectedIds.length > 0" x-cloak>
                                <button type="button" class="ls-btn-primary bg-rose-500 hover:bg-rose-600 py-1 px-3 text-[10px]"
                                    @click="deleteSelected()">
                                    XÓA ĐÃ CHỌN (<span x-text="selectedIds.length"></span>)
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex-1 ls-scroll">
                        <template x-for="(line, index) in lines" :key="line.id">
                            <div class="ls-line-row group" :class="selectedIds.includes(line.id) ? 'selected' : ''">
                                <div class="pt-1.5">
                                    <input type="checkbox" :value="line.id" x-model="selectedIds"
                                        class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-600">
                                </div>

                                <div class="w-8 text-right text-[10px] font-bold text-slate-300 ls-mono pt-2"
                                    x-text="index + 1"></div>

                                <div class="flex-1 min-w-0">
                                    <textarea class="ls-input-text" x-model="line.content"
                                        :readonly="isReadOnly"
                                        @input="trackChange(line)"
                                        placeholder="Nhập lời bài hát tại đây..."
                                        rows="1"></textarea>

                                    <div class="flex items-center gap-4 mt-2">
                                        <div class="flex items-center gap-1.5">
                                            <div class="ls-time-badge text-emerald-600"
                                                @click="setStartTime(line.id, Math.floor(currentTime * 1000))">BẮT ĐẦU
                                            </div>
                                            <input type="text" x-model="line.start_time_formatted"
                                                :readonly="isReadOnly"
                                                @blur="validateTime(line, 'start')"
                                                class="ls-mono text-[11px] font-bold bg-transparent border-none p-0 w-16 text-emerald-600 focus:ring-0">
                                        </div>
                                        <div class="w-4 h-[1px] bg-slate-200 dark:bg-slate-700"></div>
                                        <div class="flex items-center gap-1.5">
                                            <div class="ls-time-badge text-rose-600"
                                                @click="setEndTime(line.id, Math.floor(currentTime * 1000))">KẾT THÚC
                                            </div>
                                            <input type="text" x-model="line.end_time_formatted"
                                                :readonly="isReadOnly"
                                                @blur="validateTime(line, 'end')"
                                                class="ls-mono text-[11px] font-bold bg-transparent border-none p-0 w-16 text-rose-600 focus:ring-0">
                                        </div>
                                    </div>
                                </div>

                                <div
                                    class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <button type="button" @click.stop="seekTo(line.start_ms)" class="ls-btn-ghost" title="Nghe thử">
                                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"
                                            viewBox="0 0 24 24">
                                            <path
                                                d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                                            <path d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </button>
                                    <button type="button" @click.stop="deleteLine(line.id)" class="ls-btn-ghost hover:text-rose-600"
                                        title="Xóa dòng">
                                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"
                                            viewBox="0 0 24 24">
                                            <path
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </template>

                        <template x-if="lines.length === 0">
                            <div class="ls-empty">
                                <svg width="48" height="48" fill="none" stroke="currentColor" stroke-width="1"
                                    viewBox="0 0 24 24">
                                    <path
                                        d="M9 12h6M9 16h6M9 8h6M5 4h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V5a1 1 0 011-1z" />
                                </svg>
                                <p class="mt-4 font-bold text-xs tracking-widest uppercase">Chưa có dòng lời bài hát nào
                                </p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <script>
            function lyricEditor(wire) {
                return {
                    lines: wire.entangle('lines'),
                    currentTime: 0,
                    isPlaying: false,
                    zoomLevel: 100,
                    playbackRate: 1.0,
                    selectedIds: [],
                    wavesurfer: null,
                    initialized: false,
                    waveformSkipped: false,
                    audioDurationSec: @js((int) ($this->record->duration ?? 0)),
                    maxWaveformSeconds: 600,
                    fallbackAudio: null,
                    isReadOnly: @js($this->isReadOnly),
                    hasUnsavedChanges: @entangle('hasUnsavedChanges'),
                    changedLineIds: new Set(),

                    init() {
                        if (this.initialized) return;
                        if (this.audioDurationSec > this.maxWaveformSeconds) {
                            this.waveformSkipped = true;
                            this.fallbackAudio = new Audio('{{ $this->getAudioUrl() }}');
                            this.fallbackAudio.addEventListener('timeupdate', () => {
                                this.currentTime = this.fallbackAudio.currentTime;
                            });
                            this.fallbackAudio.addEventListener('play', () => this.isPlaying = true);
                            this.fallbackAudio.addEventListener('pause', () => this.isPlaying = false);
                            this.initialized = true;
                            return;
                        }
                        try {
                            const barWidth = this.audioDurationSec > 300 ? 1 : 2;
                            const barGap = this.audioDurationSec > 300 ? 1 : 3;
                            this.wavesurfer = WaveSurfer.create({
                                container: this.$refs.waveform,
                                waveColor: '#94a3b8',
                                progressColor: '#4f46e5',
                                cursorColor: '#4f46e5',
                                barWidth,
                                barGap,
                                barRadius: 3,
                                height: 52,
                                url: '{{ $this->getAudioUrl() }}',
                            });
                            this.wavesurfer.on('timeupdate', (time) => { this.currentTime = time; });
                            this.wavesurfer.on('play', () => this.isPlaying = true);
                            this.wavesurfer.on('pause', () => this.isPlaying = false);
                        } catch (err) {
                            console.error('WaveSurfer initialization failed:', err);
                        }
                        window.addEventListener('keydown', (e) => {
                            if (e.target.tagName === 'TEXTAREA' || e.target.tagName === 'INPUT') return;
                            if (e.code === 'Space') { e.preventDefault(); this.togglePlay(); }
                        });
                        window.addEventListener('beforeunload', (e) => {
                            if (this.hasUnsavedChanges) {
                                e.preventDefault();
                                e.returnValue = 'Bạn có thay đổi chưa lưu. Bạn có chắc muốn rời khỏi trang?';
                            }
                        });
                        this._navGuard = (e) => {
                            if (!this.hasUnsavedChanges) return;
                            if (!window.confirm('Bạn có thay đổi dòng lời chưa lưu. Rời khỏi trang?')) {
                                e.preventDefault();
                            }
                        };
                        document.addEventListener('livewire:navigate', this._navGuard);
                        this.initialized = true;
                    },

                    destroy() {
                        if (this._navGuard) {
                            document.removeEventListener('livewire:navigate', this._navGuard);
                        }
                    },

                    format(ms) {
                        if (isNaN(ms) || ms < 0) return '00:00.0';
                        const totalSec = Math.floor(ms / 1000);
                        const m = Math.floor(totalSec / 60);
                        const s = totalSec % 60;
                        const t = Math.floor((ms % 1000) / 100);
                        return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}.${t}`;
                    },

                    parseTime(formatted) {
                        const parts = formatted.split(':');
                        if (parts.length !== 2) return null;
                        const m = parseInt(parts[0]);
                        const secParts = parts[1].split('.');
                        const s = parseInt(secParts[0]);
                        const t = secParts.length > 1 ? parseInt(secParts[1]) : 0;
                        if (isNaN(m) || isNaN(s)) return null;
                        return (m * 60 + s) * 1000 + t * 100;
                    },

                    validateTime(line, type) {
                        const val = type === 'start' ? line.start_time_formatted : line.end_time_formatted;
                        const ms = this.parseTime(val);
                        if (ms !== null) {
                            if (type === 'start') line.start_ms = ms; else line.end_ms = ms;
                            this.trackChange(line);
                        } else {
                            line[type + '_time_formatted'] = this.format(line[type + '_ms']);
                        }
                    },

                    togglePlay() {
                        if (this.waveformSkipped) {
                            if (!this.fallbackAudio) return;
                            if (this.isPlaying) this.fallbackAudio.pause();
                            else this.fallbackAudio.play();
                            return;
                        }
                        this.wavesurfer.playPause();
                    },
                    setSpeed(rate) {
                        this.playbackRate = rate;
                        if (this.waveformSkipped && this.fallbackAudio) {
                            this.fallbackAudio.playbackRate = rate;
                            return;
                        }
                        this.wavesurfer.setPlaybackRate(rate);
                    },
                    updateZoom() { if (!this.waveformSkipped) this.wavesurfer.zoom(this.zoomLevel); },
                    seekTo(ms) {
                        if (this.waveformSkipped && this.fallbackAudio) {
                            this.fallbackAudio.currentTime = ms / 1000;
                            this.fallbackAudio.play();
                            return;
                        }
                        this.wavesurfer.setTime(ms / 1000);
                        this.wavesurfer.play();
                    },

                    setStartTime(id, ms) {
                        const line = this.lines.find(l => l.id === id);
                        if (line) {
                            line.start_ms = ms;
                            line.start_time_formatted = this.format(ms);
                            this.trackChange(line);
                        }
                    },

                    setEndTime(id, ms) {
                        const line = this.lines.find(l => l.id === id);
                        if (line) {
                            line.end_ms = ms;
                            line.end_time_formatted = this.format(ms);
                            this.trackChange(line);
                        }
                    },

                    addLine() {
                        if (this.isReadOnly) return alert('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!');
                        const ms = Math.floor(this.currentTime * 1000);
                        this.$wire.addLineAtCurrentTime(ms);
                    },

                    // Track local changes (no server call yet)
                    trackChange(line) {
                        if (this.isReadOnly) return;
                        this.changedLineIds.add(line.id);
                        this.$wire.updateLine(line.id, {
                            content: line.content,
                            start_ms: line.start_ms,
                            end_ms: line.end_ms
                        });
                    },

                    // Flush all pending changes to DB
                    saveAll() {
                        if (this.isReadOnly) return;
                        if (!this.hasUnsavedChanges) return;
                        this.changedLineIds.clear();
                        this.$wire.savePendingChanges();
                    },

                    deleteLine(id) {
                        if (this.isReadOnly) return alert('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!');
                        console.log('deleteLine triggered with ID:', id);
                        if (window.confirm('Xác nhận xóa dòng này?')) {
                            this.$wire.deleteLine(id);
                        }
                    },

                    toggleSelectAll(checked) {
                        this.selectedIds = checked ? this.lines.map(l => l.id) : [];
                    },

                    deleteSelected() {
                        if (this.isReadOnly) return alert('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!');
                        console.log('deleteSelected triggered with IDs:', this.selectedIds);
                        if (window.confirm(`Xác nhận xóa ${this.selectedIds.length} dòng đã chọn?`)) {
                            this.$wire.deleteMultipleLines(this.selectedIds);
                            this.selectedIds = [];
                        }
                    }
                }
            }
        </script>
    </div>
</x-filament-panels::page>
@props([
    'audioUrl' => null,
    'lines' => []
])

@php
    $hasLines = count($lines) > 0;
    // Chuẩn hóa dữ liệu lines để pass vào AlpineJS an toàn
    $safeLines = collect($lines)->map(function ($line) {
        return [
            'id' => $line->id ?? uniqid(),
            'start' => (int) $line->start_time_ms,
            'end' => (int) $line->end_time_ms,
            'text' => $line->content,
        ];
    })->values()->toJson();
@endphp

<div 
    x-data="audioPlayer({
        audioUrl: '{{ $audioUrl }}',
        lines: {{ $safeLines }}
    })" 
    x-init="initPlayer()"
    class="bg-gray-900 rounded-3xl p-6 sm:p-8 shadow-2xl overflow-hidden relative max-w-4xl mx-auto border border-gray-800"
>
    <div class="absolute top-0 left-0 w-full h-full opacity-20 pointer-events-none">
        <div class="absolute -top-24 -left-24 w-64 h-64 rounded-full bg-blue-500 blur-3xl"></div>
        <div class="absolute -bottom-24 -right-24 w-64 h-64 rounded-full bg-purple-500 blur-3xl"></div>
    </div>

    <div class="relative z-10 flex flex-col md:flex-row gap-8 items-center md:items-stretch">
        
        <div class="w-full md:w-1/3 flex flex-col items-center justify-center space-y-6">
            <div class="w-40 h-40 sm:w-48 sm:h-48 rounded-2xl shadow-xl bg-gray-800 border border-gray-700 flex items-center justify-center relative overflow-hidden group">
                <div class="absolute inset-0 bg-gradient-to-br from-indigo-500/20 to-purple-600/20 group-hover:scale-110 transition-transform duration-700"></div>
                <svg class="w-16 h-16 text-gray-600 drop-shadow-md" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zm0 13a4 4 0 1 1 0-8 4 4 0 0 1 0 8z" />
                    <circle cx="12" cy="12" r="1.5" fill="currentColor" class="text-gray-900"/>
                </svg>
            </div>

            <div class="flex items-center space-x-6">
                <button @click="seek(-5)" class="text-gray-400 hover:text-white transition-colors focus:outline-none focus:scale-95">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"></path>
                    </svg>
                </button>
                
                <button @click="togglePlay()" class="w-16 h-16 flex items-center justify-center bg-white text-gray-900 rounded-full hover:scale-105 shadow-[0_0_20px_rgba(255,255,255,0.3)] transition-all duration-300 focus:outline-none focus:ring-4 focus:ring-gray-300">
                    <template x-if="!isPlaying">
                        <svg class="w-8 h-8 ml-1" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                    </template>
                    <template x-if="isPlaying">
                        <svg class="w-8 h-8" fill="currentColor" viewBox="0 0 24 24"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
                    </template>
                </button>

                <button @click="seek(5)" class="text-gray-400 hover:text-white transition-colors focus:outline-none focus:scale-95">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 5l7 7-7 7M5 5l7 7-7 7"></path>
                    </svg>
                </button>
            </div>

            <div class="w-full px-4 text-xs font-semibold text-gray-400 font-mono flex items-center space-x-3">
                <span x-text="formatTime(currentTime)">0:00</span>
                <div 
                    class="relative flex-1 h-2 bg-gray-700 rounded-full cursor-pointer group"
                    @click="seekToPosition($event)"
                    x-ref="progressBarContainer"
                >
                    <div 
                        class="absolute top-0 left-0 h-full bg-white rounded-full group-hover:bg-blue-400 transition-colors"
                        :style="`width: ${progressPercent}%`"
                    ></div>
                    <div 
                        class="absolute top-1/2 -mt-2 -ml-2 w-4 h-4 bg-white rounded-full shadow-md opacity-0 group-hover:opacity-100 transition-opacity"
                        :style="`left: ${progressPercent}%`"
                    ></div>
                </div>
                <span x-text="formatTime(duration)">0:00</span>
            </div>
        </div>

        <div class="w-full md:w-2/3 flex flex-col h-64 md:h-80 relative">
            @if(!$hasLines)
                <div class="flex-1 flex flex-col items-center justify-center text-center px-4 bg-gray-800/50 rounded-2xl border border-gray-700/50">
                    <svg class="w-12 h-12 text-gray-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                    </svg>
                    <p class="text-gray-400 font-bold tracking-wide">Chưa có lyric sync</p>
                    <p class="text-sm text-gray-500 mt-1">Timeline chưa được đồng bộ với Snapshot này.</p>
                </div>
            @else
                <div class="absolute top-0 left-0 w-full h-8 bg-gradient-to-b from-gray-900 to-transparent z-20 pointer-events-none"></div>
                <div class="absolute bottom-0 left-0 w-full h-12 bg-gradient-to-t from-gray-900 to-transparent z-20 pointer-events-none"></div>

                <div 
                    x-ref="lyricContainer" 
                    class="flex-1 overflow-y-auto no-scrollbar py-12 px-2 scroll-smooth"
                    style="mask-image: linear-gradient(to bottom, transparent, black 10%, black 90%, transparent);"
                >
                    <template x-for="(line, index) in lines" :key="line.id">
                        <div 
                            class="lyric-line px-4 py-3 my-2 rounded-xl text-center md:text-left transition-all duration-300 ease-out cursor-pointer font-bold text-xl leading-relaxed"
                            :class="activeIndex === index ? 'text-white scale-[1.02] bg-white/5 drop-shadow-[0_2px_10px_rgba(255,255,255,0.1)]' : 'text-gray-500 hover:text-gray-300'"
                            @click="playLine(line.start)"
                            :data-index="index"
                        >
                            <span x-text="line.text"></span>
                        </div>
                    </template>
                </div>
            @endif
        </div>
    </div>
    
    <audio x-ref="audioEl" @timeupdate="onTimeUpdate()" @loadedmetadata="onLoadedMetadata()" @ended="isPlaying = false">
        <source :src="audioUrl" type="audio/mpeg">
    </audio>
</div>

<style>
    .no-scrollbar::-webkit-scrollbar {
        display: none;
    }
    .no-scrollbar {
        -ms-overflow-style: none;
        scrollbar-width: none;
    }
</style>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('audioPlayer', (config) => ({
            audioUrl: config.audioUrl,
            lines: config.lines,
            isPlaying: false,
            currentTime: 0,
            duration: 0,
            activeIndex: -1,
            isScrolling: false, // Ngăn chặn auto-scroll khi user đang tương tác

            initPlayer() {
                if (this.audioUrl && this.$refs.audioEl) {
                    this.$refs.audioEl.load();
                }
            },

            togglePlay() {
                if (!this.audioUrl) return;
                
                if (this.isPlaying) {
                    this.$refs.audioEl.pause();
                } else {
                    this.$refs.audioEl.play();
                }
                this.isPlaying = !this.isPlaying;
            },

            seek(seconds) {
                if (!this.$refs.audioEl) return;
                this.$refs.audioEl.currentTime = Math.max(0, Math.min(this.$refs.audioEl.currentTime + seconds, this.duration));
            },

            seekToPosition(event) {
                const rect = this.$refs.progressBarContainer.getBoundingClientRect();
                const pos = (event.clientX - rect.left) / rect.width;
                this.$refs.audioEl.currentTime = pos * this.duration;
            },

            playLine(startTimeMs) {
                if (!this.$refs.audioEl) return;
                this.$refs.audioEl.currentTime = startTimeMs / 1000;
                if (!this.isPlaying) this.togglePlay();
            },

            onTimeUpdate() {
                this.currentTime = this.$refs.audioEl.currentTime;
                this.syncLyric();
            },

            onLoadedMetadata() {
                this.duration = this.$refs.audioEl.duration;
            },

            syncLyric() {
                if (!this.lines || this.lines.length === 0) return;

                const currentMs = this.currentTime * 1000;
                let newIndex = -1;

                // Tối ưu: Nếu vẫn ở trong line hiện tại, không cần loop
                if (this.activeIndex !== -1 && this.lines[this.activeIndex]) {
                    const active = this.lines[this.activeIndex];
                    if (currentMs >= active.start && currentMs <= active.end) {
                        return; // Vẫn thuộc line cũ
                    }
                }

                // Tìm line tương ứng
                for (let i = 0; i < this.lines.length; i++) {
                    if (currentMs >= this.lines[i].start && currentMs <= this.lines[i].end) {
                        newIndex = i;
                        break;
                    }
                }

                if (newIndex !== this.activeIndex) {
                    this.activeIndex = newIndex;
                    this.scrollToActive();
                }
            },

            scrollToActive() {
                if (this.activeIndex === -1 || !this.$refs.lyricContainer) return;
                
                this.$nextTick(() => {
                    const container = this.$refs.lyricContainer;
                    const activeEl = container.querySelector(`[data-index="${this.activeIndex}"]`);
                    
                    if (activeEl) {
                        // Tính toán vị trí center
                        const containerHeight = container.clientHeight;
                        const elOffsetTop = activeEl.offsetTop;
                        const elHeight = activeEl.offsetHeight;
                        
                        container.scrollTo({
                            top: elOffsetTop - (containerHeight / 2) + (elHeight / 2),
                            behavior: 'smooth'
                        });
                    }
                });
            },

            get progressPercent() {
                if (this.duration === 0) return 0;
                return (this.currentTime / this.duration) * 100;
            },

            formatTime(seconds) {
                if (isNaN(seconds)) return '0:00';
                const m = Math.floor(seconds / 60);
                const s = Math.floor(seconds % 60);
                return `${m}:${s.toString().padStart(2, '0')}`;
            }
        }));
    });
</script>

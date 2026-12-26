<div class="p-1" x-data="{ 
    playing: false, 
    audio: null,
    currentTime: 0,
    duration: 0,
    formatTime(time) {
        if (isNaN(time)) return '00:00';
        const minutes = Math.floor(time / 60);
        const seconds = Math.floor(time % 60);
        return `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
    }
}" x-init="
    audio = $refs.player;
    audio.addEventListener('loadedmetadata', () => { duration = audio.duration; });
    audio.addEventListener('timeupdate', () => { currentTime = audio.currentTime; });
    audio.addEventListener('ended', () => { playing = false; currentTime = 0; });
">
    <div class="bg-white rounded-3xl border border-gray-100 p-4 shadow-xl shadow-gray-200/40 transition-all hover:shadow-2xl hover:border-red-100 group">
        <div class="flex items-center gap-5">
            <div class="flex-shrink-0">
                <button 
                    type="button"
                    @click="playing ? audio.pause() : audio.play(); playing = !playing"
                    class="relative w-14 h-14 flex items-center justify-center rounded-2xl bg-red-600 text-white shadow-lg shadow-red-200 transition-all hover:bg-red-700 hover:scale-110 active:scale-95 group-hover:rotate-3"
                >
                    <template x-if="!playing">
                        <svg class="w-7 h-7 fill-current ml-1" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                    </template>
                    <template x-if="playing">
                        <svg class="w-7 h-7 fill-current" viewBox="0 0 24 24"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
                    </template>
                </button>
                <audio x-ref="player" src="{{ $audioUrl }}" class="hidden" preload="metadata"></audio>
            </div>

            <div class="flex-grow space-y-2">
                <div class="flex justify-between items-end">
                    <div class="space-y-0.5">
                        <span class="text-[10px] font-black text-red-600 uppercase tracking-[0.2em]">Nghe thử audio</span>
                        <h4 class="text-xs font-bold text-gray-400 group-hover:text-gray-600 transition-colors">Hệ thống phát âm thanh chuyên nghiệp</h4>
                    </div>
                    <div class="text-right">
                        <span class="text-xs font-black font-mono text-gray-900" x-text="formatTime(currentTime)">00:00</span>
                        <span class="text-[10px] font-bold text-gray-300 mx-1">/</span>
                        <span class="text-[10px] font-bold text-gray-400" x-text="formatTime(duration)">00:00</span>
                    </div>
                </div>
                
                <div class="relative w-full h-3 flex items-center group/bar cursor-pointer" 
                    @click="const rect = $el.getBoundingClientRect(); const pos = ($event.clientX - rect.left) / rect.width; audio.currentTime = pos * duration;">
                    <div class="absolute w-full h-1.5 bg-gray-100 rounded-full transition-all group-hover/bar:h-2"></div>
                    <div class="absolute h-1.5 bg-red-500 rounded-full transition-all group-hover/bar:h-2" :style="`width: ${(currentTime / duration) * 100}%`">
                        <div class="absolute right-0 top-1/2 -translate-y-1/2 w-3 h-3 bg-white border-2 border-red-500 rounded-full shadow-sm scale-0 group-hover/bar:scale-100 transition-transform"></div>
                    </div>
                </div>
            </div>

            <div class="flex flex-col gap-2 border-l border-gray-50 pl-4">
                <a href="{{ $audioUrl }}" download class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-xl transition-all" title="Tải về">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a2 2 0 002 2h12a2 2 0 002-2v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                </a>
            </div>
        </div>
    </div>
</div>

<style>
    [x-cloak] { display: none !important; }
</style>

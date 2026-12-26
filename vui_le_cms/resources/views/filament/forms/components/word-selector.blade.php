@php
    $livewire = $getLivewire();
    // Đồng bộ state ban đầu từ Livewire
    $activeLevel = $livewire->activeLevel ?? 'easy';
    $selectedByLevel = $livewire->selectedByLevel ?? ['easy' => [], 'hard' => []];
@endphp

<div x-data="{ 
    selectedByLevel: @entangle('selectedByLevel'),
    activeLevel: @entangle('activeLevel').live,
    isOutdated: @js($livewire->isSnapshotOutdated ?? false),
    
    init() {
        // Fix: Đảm bảo selectedByLevel luôn là một object hợp lệ chứa các mảng hint và hard để tránh TypeError
        if (!this.selectedByLevel || typeof this.selectedByLevel !== 'object' || Array.isArray(this.selectedByLevel)) {
            this.selectedByLevel = { hint: [], hard: [] };
        }
        if (!this.selectedByLevel.hint) this.selectedByLevel.hint = [];
        if (!this.selectedByLevel.hard) this.selectedByLevel.hard = [];

        // Force deep reactive updates of the UI upon activeLevel change (break reference deeply)
        this.$watch('activeLevel', value => {
            this.selectedByLevel = JSON.parse(JSON.stringify(this.selectedByLevel));
        });
    },

    toggle(index) {
        if (this.isOutdated) {
            alert('⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!');
            return;
        }

        if (!this.selectedByLevel[this.activeLevel]) this.selectedByLevel[this.activeLevel] = [];
        
        let current = [...this.selectedByLevel[this.activeLevel]];
        if (current.includes(index)) {
            current = current.filter(i => i !== index);
        } else {
            current.push(index);
        }
        this.selectedByLevel[this.activeLevel] = current;
        
        // Fix Lỗi 4: Force Livewire state update instantly to avoid race condition/missed state
        $wire.set('selectedByLevel', JSON.parse(JSON.stringify(this.selectedByLevel)));
    },

    isSelected(index) {
        if (!this.selectedByLevel || !this.selectedByLevel[this.activeLevel]) return false;
        return this.selectedByLevel[this.activeLevel].includes(index);
    }
}" @cloze-generated.window="selectedByLevel = $event.detail">

    @if($livewire->isSnapshotOutdated ?? false)
        <div class="mb-6 p-4 border-l-4 border-rose-500 bg-rose-50 text-rose-700 rounded-r-lg shadow-sm animate-pulse">
            <div class="flex items-center gap-3">
                <x-heroicon-o-exclamation-triangle class="h-6 w-6" />
                <div>
                    <p class="font-black uppercase tracking-widest">CHẾ ĐỘ CHỈ XEM</p>
                    <p class="text-sm font-bold">⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!</p>
                </div>
            </div>
        </div>
    @endif

    <div class="flex gap-3 mb-6">
        <button type="button" @click="activeLevel = 'easy'" class="px-4 py-2 text-sm rounded-lg font-bold transition" :class="activeLevel === 'easy' ? 'bg-emerald-100 text-emerald-800 border-2 border-emerald-500' : 'bg-gray-100 text-gray-500 hover:bg-gray-200'">🟢 Dễ</button>
        <button type="button" @click="activeLevel = 'hard'" class="px-4 py-2 text-sm rounded-lg font-bold transition" :class="activeLevel === 'hard' ? 'bg-red-100 text-red-800 border-2 border-red-500' : 'bg-gray-100 text-gray-500 hover:bg-gray-200'">🔴 Khó</button>
    </div>

    <div class="flex items-center justify-between mb-4">
        <h3 class="text-sm font-black text-gray-700 uppercase tracking-widest">Tạo bài chép chính tả</h3>
        
        <button type="button" 
            wire:click="generateBlanks"
            wire:confirm="Tự động đục lỗ sẽ thay thế lựa chọn ô trống hiện tại. Tiếp tục?"
            wire:loading.attr="disabled"
            :disabled="isOutdated"
            :style="isOutdated ? 'opacity: 0.5; cursor: not-allowed;' : ''"
            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold rounded-lg shadow-sm transition disabled:opacity-50 flex items-center gap-2">
            <span wire:loading.remove wire:target="generateBlanks">Tự động đục lỗ</span>
            <span wire:loading wire:target="generateBlanks">Đang xử lý...</span>
        </button>
    </div>

    @if($snapshotMismatch ?? false)
        <div class="mb-4 p-3 border-l-4 border-orange-400 bg-orange-50 text-orange-700 text-sm">
            ⚠️ Phiên bản đã thay đổi. Không thể chỉnh sửa bài chép chính tả này.
        </div>
    @endif

    <div class="grid grid-cols-1 gap-8" wire:ignore.self>
        <div>
            <div class="mb-2 flex items-center gap-2">
                <span class="flex h-2 w-2 rounded-full bg-blue-500"></span>
                <span class="text-xs font-bold text-gray-500 uppercase">Chế độ chỉnh sửa (Click để đục lỗ)</span>
            </div>
            <div class="cms-cloze-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm min-h-[200px]">
                @include('filament.components.partials.cloze-token-flow', [
                    'tokens' => $tokens,
                    'mode' => 'edit',
                ])
            </div>
        </div>

        <div>
            <div class="mb-2 flex items-center gap-2">
                <span class="flex h-2 w-2 rounded-full bg-emerald-500"></span>
                <span class="text-xs font-bold text-gray-500 uppercase">Xem trước bài tập (Kết quả cuối cùng)</span>
            </div>
            <div class="cms-cloze-panel rounded-xl border border-gray-200 bg-gray-50 p-5 min-h-[200px]">
                @include('filament.components.partials.cloze-token-flow', [
                    'tokens' => $tokens,
                    'mode' => 'preview',
                ])
            </div>
        </div>
    </div>
</div>
<x-filament-panels::page>
    <div x-data="{ 
        selectedByLevel: @entangle('selectedByLevel'),
        activeLevel: @entangle('activeLevel').live,
        isOutdated: @js($isSnapshotOutdated ?? false),
        
        init() {
            if (!this.selectedByLevel || typeof this.selectedByLevel !== 'object' || Array.isArray(this.selectedByLevel)) {
                this.selectedByLevel = { easy: [], hard: [] };
            }
            if (!this.selectedByLevel.easy) this.selectedByLevel.easy = [];
            if (!this.selectedByLevel.hard) this.selectedByLevel.hard = [];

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
            
            $wire.set('selectedByLevel', JSON.parse(JSON.stringify(this.selectedByLevel)));
        },

        isSelected(index) {
            if (!this.selectedByLevel || !this.selectedByLevel[this.activeLevel]) return false;
            return this.selectedByLevel[this.activeLevel].includes(index);
        }
    }" @cloze-generated.window="selectedByLevel = $event.detail">

        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0">
                <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Thiết kế bài tập điền từ</p>
                <p class="truncate text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $record->title }}</p>
            </div>
            @include('filament.components.partials.snapshot-version-badge', [
                'snapshotVersion' => $snapshotVersion,
                'snapshotStatus' => $snapshotStatus,
            ])
        </div>

        @if($isSnapshotOutdated)
            <div class="mb-6 p-4 border-l-4 border-rose-500 bg-rose-50 text-rose-700 rounded-r-lg shadow-sm animate-pulse">
                <div class="flex items-center gap-3">
                    <x-heroicon-o-exclamation-triangle class="h-6 w-6" />
                    <div>
                        <p class="font-black uppercase tracking-widest">CHẾ ĐỘ CHỈ XEM</p>
                        <p class="text-sm font-bold">⚠️ Phiên bản này đang chạy, vui lòng chỉnh sửa phiên bản khác!</p>
                    </div>
                </div>
            </div>
        @elseif($existingExercise?->isOutOfSyncWithSnapshot())
            @include('filament.components.partials.cloze-stale-warning', [
                'clozeUrl' => null,
            ])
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

        <div class="grid grid-cols-1 gap-8" wire:ignore.self>
            
            <div>
                <div class="mb-2 flex items-center gap-2">
                    <span class="flex h-2 w-2 rounded-full bg-blue-500"></span>
                    <span class="text-xs font-bold text-gray-500 uppercase">Chế độ chỉnh sửa (Click để đục lỗ)</span>
                </div>
                <div class="cms-cloze-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm min-h-[200px] select-none">
                    @if(empty($tokens))
                        <p class="text-gray-400 italic text-sm">Chưa nạp được dữ liệu từ. Hãy sửa và lưu lời thoại trước.</p>
                    @else
                        @include('filament.components.partials.cloze-token-flow', [
                            'tokens' => $tokens,
                            'mode' => 'edit',
                        ])
                    @endif
                </div>
            </div>

            <div>
                <div class="mb-2 flex items-center gap-2">
                    <span class="flex h-2 w-2 rounded-full bg-emerald-500"></span>
                    <span class="text-xs font-bold text-gray-500 uppercase">Xem trước bài tập (Kết quả cuối cùng)</span>
                </div>
                <div class="cms-cloze-panel rounded-xl border border-gray-200 bg-gray-50 p-5 min-h-[200px]">
                    @if(empty($tokens))
                        <p class="text-gray-400 italic text-sm">Đang chờ nạp dữ liệu...</p>
                    @else
                        @include('filament.components.partials.cloze-token-flow', [
                            'tokens' => $tokens,
                            'mode' => 'preview',
                        ])
                    @endif
                </div>
            </div>
        </div>

        @if(!$isSnapshotOutdated)
            <div class="mt-8 pt-6 border-t border-gray-200 flex items-center gap-3">
                <button type="button" 
                    wire:click="save"
                    wire:confirm="Lưu cấu hình bài chép chính tả cho phiên bản này?"
                    class="px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold rounded-lg shadow-sm transition transform hover:-translate-y-0.5 duration-150">
                    Lưu cấu hình
                </button>
                
                <a href="{{ \App\Filament\Resources\AudioResource::getUrl('edit', ['record' => $record]) }}" 
                    class="px-6 py-3 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-50 shadow-sm transition">
                    Hủy
                </a>
            </div>
        @endif

    </div>
</x-filament-panels::page>

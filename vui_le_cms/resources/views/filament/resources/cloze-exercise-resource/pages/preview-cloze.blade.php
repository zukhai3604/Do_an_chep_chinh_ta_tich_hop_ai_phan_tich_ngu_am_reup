<x-filament-panels::page>
    <div class="min-h-screen bg-gray-50 dark:bg-transparent -m-8">
        <div class="max-w-7xl mx-auto px-4 py-12 space-y-12" x-data="{
            answers: @entangle('answers'),
            accuracy: null,
            wrong_indexes: [],
            
            init() {
                this.$wire.on('exercise-completed', (data) => {
                    this.accuracy = data[0].accuracy;
                    this.wrong_indexes = data[0].wrong_indexes;
                });
            },

            focusNext(e, index) {
                if (e.target.value.length >= e.target.maxLength) {
                    let next = document.querySelector(`[data-index='${index + 1}']`);
                    if (next) next.focus();
                }
            },

            focusPrev(e, index) {
                if (e.key === 'Backspace' && e.target.value.length === 0) {
                    let prev = document.querySelector(`[data-index='${index - 1}']`);
                    if (prev) prev.focus();
                }
            },

            isWrong(index) {
                return this.wrong_indexes.includes(index);
            }
        }">

            <div class="flex items-center justify-between bg-white dark:bg-gray-900 p-10 rounded-[3rem] shadow-2xl border border-gray-100 dark:border-gray-800">
                <div>
                    <h2 class="text-4xl font-black text-gray-900 dark:text-white tracking-tight leading-none">
                        {{ $record->title }}
                    </h2>
                    <div class="flex gap-4 mt-4">
                        <span class="px-4 py-1.5 bg-primary-50 text-primary-600 rounded-full text-[10px] font-black uppercase tracking-widest border border-primary-100">
                            {{ strtoupper($record->level) }} — chế độ
                        </span>
                    </div>
                </div>

                <template x-if="accuracy !== null">
                    <div class="flex items-center gap-8 animate-in fade-in zoom-in duration-700">
                        <div class="text-right">
                            <div class="text-[10px] font-black text-gray-400 uppercase tracking-[0.2em] mb-1">Độ chính xác tổng</div>
                            <div :class="accuracy > 80 ? 'text-green-500' : 'text-orange-500'" class="text-6xl font-black tracking-tighter leading-none" x-text="accuracy + '%'"></div>
                        </div>
                        <button @click="window.location.reload()" class="p-5 bg-gray-50 hover:bg-gray-100 rounded-[1.5rem] transition-all active:scale-90 border border-gray-200 shadow-sm">
                            <x-heroicon-o-arrow-path class="w-7 h-7 text-gray-600" />
                        </button>
                    </div>
                </template>
            </div>

            <div class="p-16 bg-white dark:bg-gray-950 rounded-[4rem] shadow-2xl border border-gray-100 dark:border-gray-900 relative overflow-hidden ring-1 ring-black/[0.03]">
                <div class="absolute top-0 right-0 -mt-20 -mr-20 w-80 h-80 bg-primary-500/5 rounded-full blur-[100px]"></div>
                
                <div class="relative text-3xl font-medium leading-[4.5rem] tracking-tight text-gray-800 dark:text-gray-200 text-justify">
                    @php
                        $snapshot = $record->audioSnapshot;
                        
                        // Dynamically calculate visual tokens with correct blanks from frozen map
                        $tokenData = $snapshot ? $snapshot->getCachedTokens() : [];
                        $blankMap = [
                            'easy' => array_map('intval', $record->blank_map['easy'] ?? $record->blank_map['hint'] ?? []),
                            'hard' => array_map('intval', $record->blank_map['hard'] ?? []),
                        ];
                        $activeLevel = $record->level ?? 'easy';
                        $blankIndices = $blankMap[$activeLevel] ?? [];
                        
                        $tokens = [];
                        foreach ($tokenData as $idx => $t) {
                            $tokens[] = [
                                'o' => $t['o'],
                                'is_blank' => in_array((int)$idx, $blankIndices)
                            ];
                        }
                        $blankCounter = 0;
                    @endphp

                    @foreach($tokens as $token)
                        @if($token['is_blank'])
                            @php $index = $blankCounter++; @endphp
                            <div class="relative group inline-block mx-1 align-middle h-14">
                                <input 
                                    type="text" 
                                    x-model="answers[{{ $index }}]"
                                    data-index="{{ $index }}"
                                    @input="focusNext($event, {{ $index }})"
                                    @keydown="focusPrev($event, {{ $index }})"
                                    :class="isWrong({{ $index }}) ? 'border-red-500 bg-red-50 text-red-600 focus:ring-red-500' : 'border-gray-200 dark:border-gray-800 bg-gray-50/50 focus:border-primary-500 focus:ring-primary-500'"
                                    class="w-36 h-full px-4 text-center text-2xl font-black rounded-2xl border-2 transition-all outline-none focus:ring-8 focus:scale-110 z-10 shadow-sm placeholder-gray-300"
                                    placeholder="?"
                                />
                                <div class="absolute -bottom-8 left-0 w-full text-center opacity-0 group-hover:opacity-100 transition-opacity">
                                    <span class="text-[10px] font-black text-primary-400 uppercase tracking-widest">
                                        Ô trống #{{ $index + 1 }}
                                    </span>
                                </div>
                            </div>
                        @elseif($token['o'] === "\n")
                            <br/>
                        @else
                            {{ $token['o'] }}
                        @endif
                    @endforeach
                </div>
            </div>

            <div class="flex justify-center pb-20">
                <button 
                    type="button"
                    wire:click="submitAnswers(answers)"
                    wire:loading.attr="disabled"
                    class="group relative inline-flex items-center px-16 py-7 bg-gray-900 dark:bg-white text-white dark:text-gray-900 rounded-[2.5rem] font-black text-2xl tracking-tight hover:scale-105 hover:-translate-y-1 transition-all active:scale-95 disabled:opacity-50 shadow-[0_20px_50px_rgba(0,0,0,0.3)] dark:shadow-[0_20px_50px_rgba(255,255,255,0.1)]"
                >
                    <span wire:loading.remove class="flex items-center gap-4">
                        Kiểm tra kết quả
                        <x-heroicon-o-sparkles class="w-8 h-8 text-primary-400 group-hover:rotate-12 transition-transform" />
                    </span>
                    <span wire:loading class="flex items-center gap-4">
                        <svg class="animate-spin h-7 w-7 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        Đang xử lý...
                    </span>
                </button>
            </div>
        </div>
    </div>
</x-filament-panels::page>

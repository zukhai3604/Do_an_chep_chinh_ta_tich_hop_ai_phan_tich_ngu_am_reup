<div class="space-y-5">

    <div class="relative rounded-2xl border border-gray-100 bg-white shadow-sm overflow-hidden">

        <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-red-500 via-rose-500 to-pink-500"></div>

        <div class="p-5">
            <div class="flex items-center justify-between">

                <div>
                    <p class="text-[11px] font-bold tracking-widest text-gray-400 uppercase">
                        Active Version
                    </p>
                    <h2 class="text-3xl font-black text-gray-900 leading-none mt-1">
                        v{{ $active->version ?? '—' }}
                    </h2>
                </div>

                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>
                    <span class="text-[10px] font-bold text-red-600 uppercase tracking-widest">
                        LIVE
                    </span>
                </div>

            </div>

            <div class="mt-4 grid grid-cols-2 gap-4 text-xs text-gray-500">
                <div>
                    <p class="text-[10px] uppercase tracking-wider text-gray-400">Ngày cập nhật</p>
                    <p class="font-semibold text-gray-800">
                        {{ $active?->created_at?->format('d/m/Y H:i') ?? '—' }}
                    </p>
                </div>

                <div class="text-right">
                    <p class="text-[10px] uppercase tracking-wider text-gray-400">Số dòng</p>
                    <p class="font-semibold text-gray-800">
                        {{ $active?->lines()?->count() ?? 0 }}
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="rounded-2xl border border-gray-100 bg-gray-50 p-4 space-y-3">

        <p class="text-[11px] font-bold text-gray-400 uppercase tracking-widest">
            Tác vụ nhanh
        </p>

        <div class="grid grid-cols-1 gap-2">

            <x-filament::button 
                wire:click="mountAction('publish_new', [], { schemaComponent: 'snapshot_center' })" 
                color="danger" 
                icon="heroicon-m-cloud-arrow-up" 
                class="w-full shadow-sm"
            >
                XUẤT BẢN PHIÊN BẢN MỚI
            </x-filament::button>

            <div class="grid grid-cols-2 gap-2">

                <x-filament::button 
                    wire:click="mountAction('clone_current', [], { schemaComponent: 'snapshot_center' })" 
                    color="gray" 
                    outlined
                    class="bg-white"
                >
                    CLONE
                </x-filament::button>

                <x-filament::button 
                    wire:click="mountAction('rollback_version', [], { schemaComponent: 'snapshot_center' })" 
                    color="gray"
                >
                    ROLLBACK
                </x-filament::button>

            </div>
        </div>
    </div>

    <div class="rounded-2xl border border-gray-100 bg-white">

        <div class="p-4 border-b border-gray-100">
            <p class="text-[11px] font-bold text-gray-400 uppercase tracking-widest">
                Lịch sử phiên bản
            </p>
        </div>

        <div class="max-h-72 overflow-y-auto divide-y divide-gray-100">

            @foreach($history as $item)
                @php $isCurrent = $active && $active->id === $item->id; @endphp

                <div class="flex items-center justify-between px-4 py-3 hover:bg-gray-50 transition">

                    <div class="flex items-center gap-3">

                        <div class="w-9 h-9 rounded-xl flex items-center justify-center font-black text-xs
                                {{ $isCurrent ? 'bg-red-500 text-white' : 'bg-gray-100 text-gray-600' }}">
                            v{{ $item->version }}
                        </div>

                        <div>
                            <p class="text-sm font-semibold text-gray-900">
                                {{ $item->created_at?->format('d/m/Y H:i') }}
                            </p>
                            <p class="text-[11px] text-gray-400">
                                {{ $item->lines_count ?? $item->lines()->count() }} lines
                            </p>
                        </div>

                    </div>

                    <div class="flex items-center gap-2">

                        @if(!$isCurrent)
                            <x-filament::button 
                                size="xs" 
                                color="gray" 
                                wire:click="mountAction('rollback_version', { sid: '{{ $item->id }}' }, { schemaComponent: 'snapshot_center' })"
                            >
                                Restore
                            </x-filament::button>
                        @else
                            <span class="text-[10px] font-bold text-red-500 uppercase">
                                Active
                            </span>
                        @endif

                    </div>

                </div>
            @endforeach

        </div>
    </div>

</div>
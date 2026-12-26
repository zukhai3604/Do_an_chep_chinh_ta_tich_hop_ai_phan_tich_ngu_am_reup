<x-filament-panels::page>
    <div class="space-y-6">

        <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h3 class="text-lg font-bold text-gray-900 dark:text-white">🔍 Chọn phiên bản</h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Chọn phiên bản nội dung để kiểm tra dữ liệu</p>
                </div>
                <div class="w-80">
                    <select
                        wire:model.live="selectedSnapshotId"
                        class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-sm"
                    >
                        <option value="">-- Chọn phiên bản --</option>
                        @foreach($this->getSnapshotOptions() as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        @if(!empty($snapshotInfo))
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">

            <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
                <h3 class="text-base font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-indigo-100 dark:bg-indigo-900 text-indigo-600 dark:text-indigo-400 text-sm font-bold">1</span>
                    Thông tin phiên bản
                </h3>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <dt class="font-medium text-gray-500 dark:text-gray-400">Mã</dt>
                    <dd class="font-mono text-xs text-gray-900 dark:text-white break-all">{{ $snapshotInfo['id'] }}</dd>

                    <dt class="font-medium text-gray-500 dark:text-gray-400">Phiên bản</dt>
                    <dd>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300">
                            v{{ $snapshotInfo['version'] }}
                        </span>
                    </dd>

                    <dt class="font-medium text-gray-500 dark:text-gray-400">Ngày tạo</dt>
                    <dd class="text-gray-900 dark:text-white">{{ $snapshotInfo['created_at'] }}</dd>

                    <dt class="font-medium text-gray-500 dark:text-gray-400">Trạng thái</dt>
                    <dd>
                        @if($snapshotInfo['is_current'])
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300">⭐ Đang phát hành</span>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400">Đã lưu trữ</span>
                        @endif
                    </dd>

                    <dt class="font-medium text-gray-500 dark:text-gray-400">Phiên bản gốc</dt>
                    <dd class="font-mono text-xs text-gray-900 dark:text-white break-all">
                        {{ $snapshotInfo['parent_snapshot_id'] ?? '—' }}
                    </dd>

                    <dt class="font-medium text-gray-500 dark:text-gray-400">Độ dài kịch bản</dt>
                    <dd class="text-gray-900 dark:text-white">{{ number_format($snapshotInfo['transcript_length']) }} ký tự</dd>

                    <dt class="font-medium text-gray-500 dark:text-gray-400">Số từ</dt>
                    <dd class="text-gray-900 dark:text-white font-bold">{{ number_format($snapshotInfo['token_count']) }}</dd>
                </dl>
            </div>

            <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
                <h3 class="text-base font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-amber-100 dark:bg-amber-900 text-amber-600 dark:text-amber-400 text-sm font-bold">4</span>
                    Kiểm tra file âm thanh
                </h3>
                <div class="space-y-3">
                    <div>
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Đường dẫn âm thanh</span>
                        <p class="font-mono text-xs text-gray-900 dark:text-white break-all bg-gray-50 dark:bg-gray-800 rounded-lg p-2 mt-1">{{ $audioUrl }}</p>
                    </div>
                    @if($audioUrl)
                        <audio controls class="w-full rounded-lg" preload="metadata">
                            <source src="{{ $audioUrl }}">
                        </audio>
                    @endif
                </div>
            </div>
        </div>

        <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
            <h3 class="text-base font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-emerald-100 dark:bg-emerald-900 text-emerald-600 dark:text-emerald-400 text-sm font-bold">2</span>
                Dòng lời theo thời gian
                <span class="ml-auto text-xs font-normal text-gray-500 dark:text-gray-400">{{ count($audioLines) }} dòng</span>
            </h3>

            @if(count($audioLines) > 0)
            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-3 py-2 text-left font-semibold text-gray-600 dark:text-gray-300 w-16">#</th>
                            <th class="px-3 py-2 text-left font-semibold text-gray-600 dark:text-gray-300 w-28">Bắt đầu</th>
                            <th class="px-3 py-2 text-left font-semibold text-gray-600 dark:text-gray-300 w-28">Kết thúc</th>
                            <th class="px-3 py-2 text-left font-semibold text-gray-600 dark:text-gray-300">Nội dung</th>
                            <th class="px-3 py-2 text-left font-semibold text-gray-600 dark:text-gray-300 w-28">Phạm vi từ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($audioLines as $line)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                            <td class="px-3 py-2 font-mono text-xs text-gray-500">{{ $line['order_index'] }}</td>
                            <td class="px-3 py-2 font-mono text-xs text-emerald-600 dark:text-emerald-400">{{ number_format($line['start_time_ms']) }}ms</td>
                            <td class="px-3 py-2 font-mono text-xs text-red-600 dark:text-red-400">{{ number_format($line['end_time_ms']) }}ms</td>
                            <td class="px-3 py-2 text-gray-900 dark:text-white max-w-md truncate">{{ $line['text'] }}</td>
                            <td class="px-3 py-2 font-mono text-xs text-gray-500">
                                {{ $line['start_index'] ?? '—' }} → {{ $line['end_index'] ?? '—' }}
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($snapshotInfo['has_more_lines'] ?? false)
            <div class="mt-4 text-center">
                <button wire:click="loadAllLines" type="button" class="inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-500 focus:ring-4 focus:ring-primary-300">
                    <svg wire:loading wire:target="loadAllLines" class="w-4 h-4 mr-2 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                    Tải toàn bộ dòng lời (bỏ giới hạn 200 dòng)
                </button>
            </div>
            @endif
            
            @else
                <div class="text-center py-8 text-gray-400 dark:text-gray-500 italic">
                    Chưa có dòng lời cho phiên bản này. Hãy {{ \App\Filament\Support\CmsContentLabels::LUU_LOI_THOAI }} rồi mở <strong>{{ \App\Filament\Support\CmsContentLabels::TACH_DONG_LOI }}</strong> → <strong>{{ \App\Filament\Support\CmsContentLabels::TAO_CAC_DOAN_LOI }}</strong>.
                </div>
            @endif
        </div>

        <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-6">
            <h3 class="text-base font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-purple-100 dark:bg-purple-900 text-purple-600 dark:text-purple-400 text-sm font-bold">3</span>
                Kiểm tra từng từ (gỡ lỗi chép chính tả)
                <span class="ml-auto text-xs font-normal text-gray-500 dark:text-gray-400">{{ count($tokens) }} từ</span>
            </h3>

            @if(count($tokens) > 0)
                <div class="mb-4">
                    <h4 class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Bản đồ từ trực quan</h4>
                    <div class="flex flex-wrap gap-1 p-3 bg-gray-50 dark:bg-gray-800 rounded-lg">
                        @foreach($tokens as $index => $token)
                            @if(($token['o'] ?? '') === "\n")
                                <div class="w-full h-0"></div>
                            @else
                                <span
                                    class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-mono cursor-default
                                        bg-indigo-50 text-indigo-700 border border-indigo-200
                                        dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800
                                        hover:bg-indigo-100 dark:hover:bg-indigo-900/50 transition-colors"
                                    title="[{{ $index }}] id={{ $token['id'] ?? '?' }} | t={{ $token['t'] ?? '?' }}"
                                >{{ $token['o'] ?? '?' }}</span>
                            @endif
                        @endforeach
                    </div>
                </div>

                <details class="group">
                    <summary class="cursor-pointer text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider hover:text-gray-700 dark:hover:text-gray-300 transition-colors">
                        ▶ Dữ liệu JSON thô (bấm để mở rộng)
                    </summary>
                    <pre class="mt-2 p-4 bg-gray-900 text-green-400 text-xs font-mono rounded-lg overflow-auto max-h-96 leading-relaxed">{{ json_encode($tokens, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </details>
            @else
                <div class="text-center py-8 text-gray-400 dark:text-gray-500 italic">
                    Phiên bản này chưa có dữ liệu từ. Hãy lưu và đối soát kịch bản trước.
                </div>
            @endif
        </div>

        @else
            <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 p-12 text-center">
                <div class="text-4xl mb-3">📭</div>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">Chưa có phiên bản</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Bài nghe này chưa có phiên bản nội dung. Hãy lưu kịch bản và tạo phiên bản nháp trước.</p>
            </div>
        @endif
    </div>
</x-filament-panels::page>

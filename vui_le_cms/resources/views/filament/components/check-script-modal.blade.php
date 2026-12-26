<div class="p-6 space-y-6">
    <div class="p-5 rounded-2xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm relative overflow-hidden flex flex-col items-center text-center">
        <div class="text-[10px] font-black text-slate-400 dark:text-slate-500 uppercase tracking-[0.2em] mb-2">ĐỘ TƯƠNG ĐỒNG KỊCH BẢN</div>
        
        <div class="text-5xl font-black tracking-tight mb-4 flex items-baseline gap-1" style="color: {{ $textColor }} !important;">
            {{ $matchPercent }}<span class="text-xl font-bold opacity-80">%</span>
        </div>

        <div class="w-full h-3 bg-slate-200 dark:bg-slate-800 rounded-full overflow-hidden mb-4 border border-slate-100 dark:border-slate-700/50">
            <div class="h-full rounded-full transition-all duration-500" style="width: {{ $matchPercent }}%; background-color: {{ $statusColor }} !important;"></div>
        </div>

        <div class="text-xs font-bold text-slate-600 dark:text-slate-300 px-4 leading-relaxed">
            {{ $advice }}
        </div>
    </div>

    @if($matchPercent >= 50)
        <div class="grid grid-cols-2 gap-4">
            <div class="p-4 rounded-xl border flex flex-col" style="background-color: rgba(254, 243, 199, 0.2); border-color: rgba(251, 191, 36, 0.3);">
                <span class="text-[9px] font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider mb-1">ÂM THANH MỜ / NUỐT ÂM</span>
                <span class="text-2xl font-black text-amber-600 dark:text-amber-400 mb-2">{{ $lowConfCount }} từ</span>
                <span class="text-[10px] text-slate-500 dark:text-slate-400 font-semibold leading-relaxed">
                    {{ $lowConfString }}
                </span>
            </div>

            <div class="p-4 rounded-xl border flex flex-col justify-between" style="background-color: rgba(241, 245, 249, 0.4); border-color: rgba(226, 232, 240, 0.6);">
                <div>
                    <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-1">TÌNH TRẠNG CHỐT CHẶN</span>
                    <span class="text-sm font-black text-slate-700 dark:text-slate-300 block mt-1">
                        @if($matchPercent >= 80)
                            🟢 BẢO VỆ CHẶT CHẼ
                        @else
                            🟡 CHỜ XÁC NHẬN
                        @endif
                    </span>
                </div>
                <span class="text-[10px] text-slate-400 mt-2 font-medium">Bấm <b>Áp dụng</b> để mở khóa các chốt chặn chất lượng.</span>
            </div>
        </div>

        @if(!empty($missingWords) || !empty($extraWords))
            <div class="p-4 rounded-xl border border-slate-100 dark:border-slate-800/60 bg-slate-50/20 space-y-3">
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">CHI TIẾT LỆCH TỪ VỰNG NHẸ</div>
                
                @if(!empty($missingWords))
                    <div class="text-xs">
                        <span class="font-extrabold text-red-500">❌ Omitted (Trong Script nhưng loa không nói):</span>
                        <span class="text-slate-600 dark:text-slate-300 font-medium pl-1">{{ $missingWords }}</span>
                    </div>
                @endif

                @if(!empty($extraWords))
                    <div class="text-xs">
                        <span class="font-extrabold text-emerald-500">➕ Extra (Loa nói nhưng không có trong Script):</span>
                        <span class="text-slate-600 dark:text-slate-300 font-medium pl-1">{{ $extraWords }}</span>
                    </div>
                @endif
            </div>
        @endif

        @if(!empty($alignedTokens))
            <div class="p-5 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3" style="display: flex; justify-content: space-between; align-items: center;">
                    <span class="text-[10px] font-extrabold text-slate-400 dark:text-slate-500 uppercase tracking-wider">🔍 BẢN ĐỐI SOÁT AI INLINE TRỰC QUAN</span>
                    <span class="text-[9px] font-black px-2 py-0.5 rounded-full uppercase tracking-wider" style="background-color: #e0e7ff; color: #4338ca;">Tự động so khớp</span>
                </div>
                
                <div class="flex flex-wrap gap-x-4 gap-y-2 text-[10px] font-bold text-slate-500 dark:text-slate-400" style="display: flex; flex-wrap: wrap; gap: 12px;">
                    <div class="flex items-center gap-1.5" style="display: flex; align-items: center; gap: 6px;">
                        <span style="display: inline-block; width: 10px; height: 10px; border-radius: 9999px; background-color: #ef4444; border: 1px solid #dc2626;"></span>
                        <span>Đỏ: Lệch kịch bản (Không có trong audio)</span>
                    </div>
                    <div class="flex items-center gap-1.5" style="display: flex; align-items: center; gap: 6px;">
                        <span style="display: inline-block; width: 10px; height: 10px; border-radius: 9999px; background-color: #fbbf24; border: 1px solid #d97706;"></span>
                        <span>Vàng: Nghi ngờ nuốt âm (< 60%)</span>
                    </div>
                    <div class="flex items-center gap-1.5" style="display: flex; align-items: center; gap: 6px;">
                        <span style="display: inline-block; width: 10px; height: 10px; border-radius: 9999px; background-color: #94a3b8; border: 1px solid #64748b;"></span>
                        <span>Đen/Trắng: Khớp tốt</span>
                    </div>
                </div>

                <div class="cms-script-preview bg-slate-50/50 dark:bg-slate-950/30 border border-slate-200/60 dark:border-slate-800/80 rounded-xl p-5 overflow-y-auto custom-scrollbar" style="text-align: left !important; max-height: 300px; line-height: 1.75; font-size: 15px; color: #334155; word-spacing: 2px;">
                    @php
                        $isAtStartOfLine = true;
                    @endphp
                    @foreach($alignedTokens as $tok)
                        @if($tok['o'] === "\n")
                            <br />
                            @php $isAtStartOfLine = true; @endphp
                        @else
                            @if(!$isAtStartOfLine)
                                {{ ' ' }}
                            @endif
                            @php $isAtStartOfLine = false; @endphp
                            
                            @if(isset($tok['is_mismatch']) && $tok['is_mismatch'])
                                <span class="inline cursor-help" style="display: inline !important; background-color: #fee2e2; color: #b91c1c; border-bottom: 2px solid #ef4444; border-radius: 4px; padding: 2px 5px; font-weight: bold; margin: 0 1px; white-space: normal !important;" title="Kịch bản lệch so với audio (Admin viết nhưng loa không nói)">{{ $tok['o'] }}</span>
                            @elseif(isset($tok['p']) && $tok['p'] < 0.6)
                                <span class="inline cursor-help" style="display: inline !important; background-color: #fef3c7; color: #92400e; border-bottom: 2px solid #fbbf24; border-radius: 4px; padding: 2px 5px; font-weight: bold; margin: 0 1px; white-space: normal !important;" title="Nghi ngờ nuốt âm / Phát âm mờ (Độ tự tin: {{ round($tok['p'] * 100) }}%)">{{ $tok['o'] }}</span>
                            @else
                                <span class="text-slate-800 dark:text-slate-200" style="display: inline !important; color: inherit; white-space: normal !important;" title="Khớp tốt (Độ tự tin: {{ round($tok['p'] * 100) }}%)">{{ $tok['o'] }}</span>
                            @endif
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    @else
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 dark:bg-red-950/10 dark:border-red-900/30 flex gap-3">
            <div class="shrink-0 text-red-500">
                <svg class="w-6 h-6 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            </div>
            <div class="text-xs text-red-700 dark:text-red-400 font-semibold leading-relaxed">
                <b>🚨 CẢNH BÁO BẢO VỆ:</b> Hệ thống phát hiện độ tương đồng quá thấp. Việc lưu bài tập lệch hoàn toàn sẽ làm hỏng chức năng chép chính tả của học sinh và AI Coach. Nút "Áp dụng" đã bị vô hiệu hóa. Vui lòng đóng modal và sửa đổi Script hoặc file Audio!
            </div>
        </div>
    @endif
</div>

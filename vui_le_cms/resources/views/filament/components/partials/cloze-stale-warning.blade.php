@php
    $clozeUrl = $clozeUrl ?? null;
    $compact = $compact ?? false;
@endphp

@if($compact)
    <div class="flex flex-wrap items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-100">
        <x-heroicon-o-exclamation-triangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
        <p class="min-w-0 flex-1 leading-relaxed">
            <strong>Bài chép chính tả có thể lỗi thời.</strong>
            Kịch bản đã đổi — hãy mở thiết kế bài chép chính tả và lưu lại các ô trống.
            @if($clozeUrl)
                <a href="{{ $clozeUrl }}" class="ml-1 font-bold underline underline-offset-2">Mở thiết kế →</a>
            @endif
        </p>
    </div>
@else
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900 shadow-sm dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-100">
        <div class="flex items-start gap-3">
            <x-heroicon-o-exclamation-triangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" />
            <div class="min-w-0 flex-1 space-y-1">
                <p class="text-sm font-black uppercase tracking-wide">Bài chép chính tả có thể lỗi thời</p>
                <p class="text-sm leading-relaxed">
                    Kịch bản và bài chép chính tả dùng chung phiên bản nhưng lưu riêng. Nếu kịch bản đã đổi (thêm/xóa/sửa từ), các ô trống có thể trỏ sai vị trí.
                    Hãy mở <strong>thiết kế bài chép chính tả</strong>, kiểm tra ô trống và <strong>lưu lại</strong>.
                </p>
                @if($clozeUrl)
                    <a
                        href="{{ $clozeUrl }}"
                        class="inline-flex items-center gap-1.5 pt-1 text-xs font-black uppercase tracking-wider text-amber-800 underline decoration-amber-400 underline-offset-2 hover:text-amber-950 dark:text-amber-200 dark:hover:text-white"
                    >
                        Mở thiết kế bài chép chính tả →
                    </a>
                @endif
            </div>
        </div>
    </div>
@endif

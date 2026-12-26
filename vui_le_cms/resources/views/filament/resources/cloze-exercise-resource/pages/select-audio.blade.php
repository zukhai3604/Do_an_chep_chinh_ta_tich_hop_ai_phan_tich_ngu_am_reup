<x-filament-panels::page>
    <div class="space-y-4">
        <div class="p-4 bg-blue-50 dark:bg-blue-900/20 border-l-4 border-blue-500 rounded-r-lg">
            <div class="flex">
                <div class="flex-shrink-0">
                    <x-heroicon-s-information-circle class="h-5 w-5 text-blue-500" />
                </div>
                <div class="ml-3">
                    <p class="text-sm text-blue-700 dark:text-blue-300">
                        Vui lòng chọn một Audio từ danh sách bên dưới để bắt đầu xây dựng bài tập điền từ. 
                        Hệ thống sẽ tự động lấy nội dung transcript của Audio làm phôi cho bài tập.
                    </p>
                </div>
            </div>
        </div>

        {{ $this->table }}
    </div>
</x-filament-panels::page>

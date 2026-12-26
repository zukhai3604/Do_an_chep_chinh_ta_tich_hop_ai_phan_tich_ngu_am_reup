@php
    $type = $record->typeKey();
    $contentOptions = match ($type) {
        'comment' => [
            'hide' => 'Tạm ẩn bình luận',
            'delete' => 'Xóa bình luận hoàn toàn',
        ],
        'audio' => [
            'hide' => 'Tắt hiển thị bài nghe',
            'none' => 'Không thay đổi bài nghe',
        ],
        'playlist' => [
            'hide' => 'Chuyển playlist về riêng tư',
            'delete' => 'Xóa playlist',
        ],
        default => [
            'none' => 'Không thay đổi nội dung',
        ],
    };
@endphp

@if(! $record->isPending())
    <div class="cms-cloze-review__hint">Báo cáo đã được xử lý.</div>
    <div class="cms-cloze-review__label cms-cloze-review__label--spaced">Ghi chú admin</div>
    @if(filled($record->resolution_note))
        @include('filament.components.feedback-quote', ['text' => $record->resolution_note])
    @else
        <div class="cms-text-muted">Không có ghi chú admin.</div>
    @endif
@elseif(! $canProcess)
    <div class="cms-cloze-review__hint">Bạn chỉ có quyền xem — cần quyền cập nhật báo cáo để xử lý.</div>
@else
    <div class="cms-cloze-review__hint">Chọn hành động xử lý nội dung vi phạm, sau đó xác nhận bên dưới.</div>

    <div class="cms-report-moderation">
        <div class="cms-cloze-review__label cms-cloze-review__label--spaced">Xử lý nội dung</div>
        <div class="cms-report-moderation__options">
            @foreach($contentOptions as $value => $label)
                <label class="cms-report-moderation__option">
                    <input
                        type="radio"
                        name="moderation_content_action"
                        value="{{ $value }}"
                        wire:model.live="moderation_content_action"
                    />
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </div>

        <label class="cms-report-moderation__check">
            <input type="checkbox" wire:model.live="moderation_ban_user" />
            <span>Khóa tài khoản vi phạm</span>
        </label>

        <label class="cms-report-moderation__check">
            <input type="checkbox" wire:model.live="moderation_notify_violator" />
            <span>Gửi cảnh báo Firebase cho người vi phạm</span>
        </label>

        <div class="cms-cloze-review__label cms-cloze-review__label--spaced">Ghi chú xử lý</div>
        <textarea
            wire:model.defer="moderation_note"
            class="cms-report-moderation__textarea"
            rows="3"
            placeholder="Ví dụ: đã ẩn bình luận, cảnh báo người dùng..."
        ></textarea>

        <div class="cms-cloze-review__actions cms-cloze-review__actions--stack">
            <button
                type="button"
                class="cms-cloze-review__action-btn cms-cloze-review__action-btn--brand"
                wire:click="submitReportResolution"
                wire:confirm="Bạn có chắc chắn muốn thực hiện các hành động kiểm duyệt này không (bao gồm khả năng khóa tài khoản học viên)?"
                wire:loading.attr="disabled"
                wire:target="submitReportResolution"
            >
                <span wire:loading.remove wire:target="submitReportResolution">Hoàn thành xử lý</span>
                <span wire:loading wire:target="submitReportResolution">Đang xử lý…</span>
            </button>
        </div>

        <details class="cms-report-moderation__dismiss">
            <summary>Bác bỏ báo cáo (không vi phạm)</summary>
            <div class="cms-cloze-review__label cms-cloze-review__label--spaced">Lý do bác bỏ</div>
            <textarea
                wire:model.defer="dismiss_note"
                class="cms-report-moderation__textarea"
                rows="2"
                placeholder="Nhập lý do từ chối báo cáo..."
            ></textarea>
            <div class="cms-cloze-review__actions">
                <button
                    type="button"
                    class="cms-cloze-review__action-btn cms-cloze-review__action-btn--danger"
                    wire:click="submitReportDismissal"
                    wire:confirm="Bạn có chắc chắn muốn bác bỏ báo cáo này không?"
                    wire:loading.attr="disabled"
                    wire:target="submitReportDismissal"
                >
                    Xác nhận bác bỏ
                </button>
            </div>
        </details>
    </div>
@endif

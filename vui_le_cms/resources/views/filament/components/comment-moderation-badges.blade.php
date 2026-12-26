@if(($comment->reports_count ?? 0) > 0)
    <span class="cms-badge cms-badge--danger cms-text-7" style="padding: 1px 4px; font-weight: bold;" title="Có {{ $comment->reports_count }} báo cáo vi phạm">
        ⚠️ {{ $comment->reports_count }} báo cáo
    </span>
@endif
@if(!$comment->is_approved)
    <span class="cms-badge cms-badge--warning cms-text-7" style="padding: 1px 4px;">Tạm ẩn</span>
@endif

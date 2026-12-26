<?php

namespace App\Services\Report;

use App\Models\Audio;
use App\Models\Comment;
use App\Models\Playlist;
use App\Models\Report;
use App\Models\User;
use App\Services\Comment\CommentService;
use App\Services\Notification\NotificationService;
use App\Support\Notification\AppNotificationTypes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ReportService
{
    public const ALLOWED_TYPES = ['audio', 'comment', 'playlist'];


    public const REASON_LABELS = [
        'spam' => 'Spam / quảng cáo',
        'inappropriate' => 'Nội dung không phù hợp',
        'other' => 'Khác',
    ];

    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly CommentService $commentService,
    ) {}

    public static function reasonLabel(?string $reason): string
    {
        if ($reason === null || $reason === '') {
            return '—';
        }

        return self::REASON_LABELS[$reason] ?? $reason;
    }


    public function createReport(array $data): Report
    {
        $userId = Auth::id();
        $reportableType = $this->mapReportableType($data['reportable_type']);
        $reportableId = $data['reportable_id'];

        $existingReport = Report::where('user_id', $userId)
            ->where('reportable_type', $reportableType)
            ->where('reportable_id', $reportableId)
            ->where('status', 'pending')
            ->first();

        if ($existingReport) {
            return $existingReport;
        }

        $report = Report::create([
            'user_id' => $userId,
            'reportable_type' => $reportableType,
            'reportable_id' => $reportableId,
            'reason' => $data['reason'],
            'description' => $data['description'] ?? null,
            'status' => 'pending',
        ]);

        $report->load('reportable');
        $this->notifySubmitted($report);

        return $report;
    }

    public function resolveReport(Report $report, ?string $resolutionNote = null): Report
    {
        return $this->resolveReportWithOptions($report, $resolutionNote, [
            'content_action' => $report->typeKey() === 'comment' ? 'delete' : 'hide',
            'ban_user' => false,
            'notify_violator' => false,
        ]);
    }


    public function resolveReportWithOptions(Report $report, ?string $resolutionNote = null, array $options = []): Report
    {
        $contentAction = $options['content_action'] ?? 'hide';
        $banUser = (bool) ($options['ban_user'] ?? false);
        $notifyViolator = (bool) ($options['notify_violator'] ?? false);

        $report->loadMissing('reportable');
        $this->applyContentAction($report, $contentAction);

        if ($banUser) {
            $this->banReportedUser($report);
        }

        $resolvedReports = $this->resolveDuplicatePendingReports($report, $resolutionNote);

        if ($notifyViolator) {
            try {
                $this->notifyViolator($report, $resolutionNote);
            } catch (\Throwable $exception) {
                Log::warning('Failed to notify report violator', [
                    'report_id' => $report->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        foreach ($resolvedReports as $resolvedReport) {
            $this->notifyProcessed($resolvedReport);
        }

        return $report->fresh(['reportable']);
    }

    public function dismissReport(Report $report, string $resolutionNote): Report
    {
        $report->update([
            'status' => 'ignored',
            'resolution_note' => $resolutionNote,
        ]);

        $report = $report->fresh(['reportable']);
        $this->notifyProcessed($report);

        return $report;
    }

    public function removeReportedCommentIfResolved(Report $report): void
    {
        if ($report->status !== 'resolved' || $report->typeKey() !== 'comment') {
            return;
        }

        $comment = $report->reportable;
        if ($comment instanceof Comment) {
            $this->commentService->deleteComment($comment);
        }
    }


    private function resolveDuplicatePendingReports(Report $report, ?string $resolutionNote): Collection
    {
        $pendingReports = Report::query()
            ->where('reportable_type', $report->reportable_type)
            ->where('reportable_id', $report->reportable_id)
            ->where('status', 'pending')
            ->get();

        Report::query()
            ->whereIn('id', $pendingReports->pluck('id'))
            ->update([
                'status' => 'resolved',
                'resolution_note' => $resolutionNote,
                'updated_at' => now(),
            ]);

        return $pendingReports->map(fn (Report $pendingReport): Report => $pendingReport->fresh(['reportable']));
    }

    private function applyContentAction(Report $report, string $action): void
    {
        if ($action === 'none') {
            return;
        }

        $reportable = $report->reportable;
        if ($reportable === null) {
            return;
        }

        match ($report->typeKey()) {
            'comment' => match ($action) {
                'hide' => $reportable->update(['is_approved' => false]),
                'delete' => $this->commentService->deleteComment($reportable),
                default => null,
            },
            'audio' => match ($action) {
                'hide' => $reportable->update(['is_enabled' => false]),
                default => null,
            },
            'playlist' => match ($action) {
                'hide' => $reportable->update(['is_public' => false]),
                'delete' => $reportable->delete(),
                default => null,
            },
            default => null,
        };
    }

    private function banReportedUser(Report $report): void
    {
        $user = $this->violatorForReport($report);
        if ($user === null || $user->isProtectedFromManagement()) {
            return;
        }

        $user->lockAccount();
    }

    private function violatorForReport(Report $report): ?User
    {
        $reportable = $report->reportable;
        if ($reportable === null) {
            return null;
        }

        return match ($report->typeKey()) {
            'comment' => $reportable instanceof Comment ? $reportable->user : null,
            'audio' => $reportable instanceof Audio ? $reportable->user : null,
            'playlist' => $reportable instanceof Playlist ? $reportable->user : null,
            default => null,
        };
    }

    private function notifyViolator(Report $report, ?string $resolutionNote): void
    {
        $user = $this->violatorForReport($report);
        if ($user === null) {
            return;
        }

        $content = 'Tài khoản của bạn đã vi phạm quy tắc cộng đồng VuiLe. Admin đã thực hiện xử lý.';
        if (filled($resolutionNote)) {
            $content .= ' Ghi chú: ' . $resolutionNote;
        }

        $this->notificationService->notifyUser($user->id, [
            'title' => 'Cảnh báo vi phạm',
            'content' => $content,
            'type' => AppNotificationTypes::MODERATION_WARNING,
            'metadata' => [
                'report_id' => $report->id,
                'reportable_type' => $report->typeKey(),
                'reportable_id' => $report->reportable_id,
            ],
        ]);
    }

    public function notifyProcessed(Report $report): void
    {
        $report->loadMissing('reportable');

        $subject = $report->subjectLabel();
        $typeLabel = $report->typeLabel();
        $statusMessage = match ($report->status) {
            'resolved' => 'đã được Admin VuiLe xem xét và xử lý',
            'ignored' => 'đã được Admin VuiLe xem xét',
            default => 'đã được Admin VuiLe cập nhật',
        };

        $content = sprintf(
            'Báo cáo %s "%s" (lý do: %s) %s. Cảm ơn sự đóng góp của bạn!',
            $typeLabel,
            $subject,
            $report->reasonLabel(),
            $statusMessage,
        );

        if (filled($report->resolution_note)) {
            $content .= ' Ghi chú: ' . $report->resolution_note;
        }

        $this->notificationService->notifyUser($report->user_id, [
            'title' => 'Admin VuiLe đã tiếp nhận báo cáo',
            'content' => $content,
            'type' => AppNotificationTypes::REPORT_RESOLVED,
            'metadata' => $this->metadataFor($report),
        ]);
    }

    protected function notifySubmitted(Report $report): void
    {
        $subject = $report->subjectLabel();
        $typeLabel = $report->typeLabel();
        $reasonLabel = $report->reasonLabel();

        $content = sprintf(
            'Bạn đã gửi báo cáo %s "%s". Lý do: %s.',
            $typeLabel,
            $subject,
            $reasonLabel,
        );

        if (filled($report->description)) {
            $content .= ' Mô tả: ' . $report->description;
        }

        $content .= ' Chúng tôi sẽ xem xét sớm nhất.';

        $this->notificationService->notifyUser($report->user_id, [
            'title' => 'Gửi báo cáo thành công',
            'content' => $content,
            'type' => AppNotificationTypes::REPORT_SUBMITTED,
            'metadata' => $this->metadataFor($report),
        ]);
    }


    protected function metadataFor(Report $report): array
    {
        return [
            'report_id' => $report->id,
            'reportable_type' => $report->typeKey(),
            'reportable_id' => $report->reportable_id,
            'subject' => $report->subjectLabel(),
            'type_label' => $report->typeLabel(),
            'reason' => $report->reason,
            'reason_label' => $report->reasonLabel(),
            'description' => $report->description,
            'status' => $report->status,
        ];
    }

    public function mapReportableType(string $type): string
    {
        $type = strtolower(trim($type));

        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            throw new \InvalidArgumentException("Invalid reportable type: {$type}");
        }

        return $type;
    }

    public static function tableForType(string $type): ?string
    {
        return match ($type) {
            'audio' => 'audios',
            'comment' => 'comments',
            'playlist' => 'playlists',
            default => null,
        };
    }

    public static function modelClassForType(string $type): ?string
    {
        return match ($type) {
            'audio' => \App\Models\Audio::class,
            'comment' => \App\Models\Comment::class,
            'playlist' => \App\Models\Playlist::class,
            default => null,
        };
    }
}

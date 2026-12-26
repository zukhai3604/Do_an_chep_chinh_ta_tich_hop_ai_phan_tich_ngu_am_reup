<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Filament\Pages\CmsViewRecord;
use App\Filament\Resources\Reports\ReportResource;
use App\Services\Report\ReportService;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;

class ViewReport extends CmsViewRecord
{
    protected static string $resource = ReportResource::class;

    public ?string $moderation_note = null;

    public string $moderation_content_action = 'hide';

    public bool $moderation_ban_user = false;

    public bool $moderation_notify_violator = false;

    public ?string $dismiss_note = null;

    public function mount(int | string $record): void
    {
        parent::mount($record);

        $this->moderation_content_action = match ($this->record->typeKey()) {
            'comment', 'audio', 'playlist' => 'hide',
            default => 'none',
        };
    }

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Chi tiết báo cáo';
    }

    public function submitReportResolution(): void
    {
        if (! ReportResource::cmsAllows('update')) {
            Notification::make()->title('Không có quyền')->danger()->send();

            return;
        }

        if (! $this->record->isPending()) {
            Notification::make()->title('Báo cáo đã được xử lý')->warning()->send();

            return;
        }

        app(ReportService::class)->resolveReportWithOptions(
            $this->record,
            filled($this->moderation_note) ? $this->moderation_note : null,
            [
                'content_action' => $this->moderation_content_action,
                'ban_user' => $this->moderation_ban_user,
                'notify_violator' => $this->moderation_notify_violator,
            ],
        );

        Notification::make()
            ->title('Đã xử lý báo cáo thành công')
            ->success()
            ->send();

        $this->redirect(ReportResource::getUrl('index'));
    }

    public function submitReportDismissal(): void
    {
        if (! ReportResource::cmsAllows('update')) {
            Notification::make()->title('Không có quyền')->danger()->send();

            return;
        }

        if (! $this->record->isPending()) {
            Notification::make()->title('Báo cáo đã được xử lý')->warning()->send();

            return;
        }

        $note = trim((string) $this->dismiss_note);
        if ($note === '') {
            Notification::make()
                ->title('Vui lòng nhập lý do bác bỏ')
                ->warning()
                ->send();

            return;
        }

        app(ReportService::class)->dismissReport($this->record, $note);

        Notification::make()
            ->title('Đã bác bỏ báo cáo')
            ->info()
            ->send();

        $this->redirect(ReportResource::getUrl('index'));
    }
}

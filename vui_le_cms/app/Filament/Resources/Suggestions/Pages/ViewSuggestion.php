<?php

namespace App\Filament\Resources\Suggestions\Pages;

use App\Filament\Pages\CmsViewRecord;
use App\Filament\Resources\Suggestions\SuggestionResource;
use App\Filament\Support\CmsActionConfirmations;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;

class ViewSuggestion extends CmsViewRecord
{
    protected static string $resource = SuggestionResource::class;

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Chi tiết góp ý';
    }

    protected function getViewHeaderActions(): array
    {
        return $this->getProcessingActions();
    }


    protected function getProcessingActions(): array
    {
        if (! SuggestionResource::cmsAllows('update')) {
            return [];
        }

        return [
            CmsActionConfirmations::confirm(
                Action::make('start_progress')
                    ->label('Nhận xử lý')
                    ->hidden()
                    ->action(function (): void {
                        $this->record->update(['status' => 'in_progress']);

                        Notification::make()
                            ->title('Đã chuyển sang đang xử lý')
                            ->success()
                            ->send();

                        $this->redirect(SuggestionResource::getUrl('view', ['record' => $this->record]));
                    }),
                'Nhận xử lý góp ý',
                'Xác nhận bạn đang tiếp nhận và xử lý góp ý này.',
                'Nhận xử lý',
            )->visible(fn (): bool => $this->record->isOpen()),

            CmsActionConfirmations::confirm(
                Action::make('close_suggestion')
                    ->label('Đóng góp ý')
                    ->hidden()
                    ->action(function (): void {
                        $this->record->update(['status' => 'closed']);

                        Notification::make()
                            ->title('Đã đóng góp ý')
                            ->success()
                            ->send();

                        $this->redirect(SuggestionResource::getUrl('index'));
                    }),
                'Đóng góp ý',
                'Xác nhận góp ý đã được xử lý xong.',
                'Đóng góp ý',
            )->visible(fn (): bool => $this->record->isOpen() || $this->record->isInProgress()),

            CmsActionConfirmations::confirm(
                Action::make('reopen_suggestion')
                    ->label('Mở lại')
                    ->hidden()
                    ->action(function (): void {
                        $this->record->update(['status' => 'open']);

                        Notification::make()
                            ->title('Đã mở lại góp ý')
                            ->info()
                            ->send();

                        $this->redirect(SuggestionResource::getUrl('view', ['record' => $this->record]));
                    }),
                'Mở lại góp ý',
                'Chuyển góp ý về trạng thái chờ xử lý.',
                'Mở lại',
            )->visible(fn (): bool => $this->record->isClosed()),
        ];
    }
}

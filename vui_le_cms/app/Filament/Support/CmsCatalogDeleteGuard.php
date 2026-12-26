<?php

namespace App\Filament\Support;

use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;

final class CmsCatalogDeleteGuard
{
    public static function deleteAction(string $entityLabel, string $relation = 'audios'): DeleteAction
    {
        return DeleteAction::make()
            ->before(function (Model $record) use ($entityLabel, $relation): void {
                self::abortIfInUse($record, $entityLabel, $relation);
            });
    }

    public static function deleteBulkAction(string $entityLabel, string $relation = 'audios'): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->before(function (EloquentCollection $records) use ($entityLabel, $relation): void {
                foreach ($records as $record) {
                    self::abortIfInUse($record, $entityLabel, $relation);
                }
            });
    }

    public static function abortIfInUse(Model $record, string $entityLabel, string $relation = 'audios'): void
    {
        if (! method_exists($record, $relation)) {
            return;
        }

        if ($record->{$relation}()->exists()) {
            Notification::make()
                ->title('Không thể xóa ' . $entityLabel)
                ->body('Còn bài nghe đang sử dụng mục này. Hãy gỡ liên kết hoặc đổi sang mục khác trước khi xóa.')
                ->danger()
                ->send();

            throw new Halt();
        }
    }
}

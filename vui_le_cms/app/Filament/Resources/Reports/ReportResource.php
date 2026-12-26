<?php

namespace App\Filament\Resources\Reports;

use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\Reports\Pages;
use App\Filament\Resources\Reports\Schemas\ReportForm;
use App\Filament\Resources\Reports\Tables\ReportsTable;
use App\Models\Comment;
use App\Models\Report;
use App\Enums\NavigationGroup;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use UnitEnum;

class ReportResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static function cmsModule(): ?string
    {
        return 'reports';
    }

    protected static ?string $model = Report::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::FEEDBACK;
    protected static ?string $modelLabel = 'Báo cáo vi phạm';
    protected static ?string $pluralModelLabel = 'Báo cáo vi phạm';
    protected static ?string $navigationLabel = 'Báo cáo vi phạm';

    public static function form(Schema $schema): Schema
    {
        return ReportForm::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'reporter',
                'reportable' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([
                        Comment::class => ['user', 'audio'],
                        \App\Models\Audio::class => ['user'],
                        \App\Models\Playlist::class => ['user'],
                    ]);
                },
            ])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'resolved' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at');
    }

    public static function table(Table $table): Table
    {
        return ReportsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReports::route('/'),
            'view' => Pages\ViewReport::route('/{record}'),
        ];
    }
}

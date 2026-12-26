<?php

namespace App\Filament\Resources\Suggestions;

use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\Suggestions\Pages\ListSuggestions;
use App\Filament\Resources\Suggestions\Pages\ViewSuggestion;
use App\Filament\Resources\Suggestions\Schemas\SuggestionForm;
use App\Filament\Resources\Suggestions\Tables\SuggestionsTable;
use App\Enums\NavigationGroup;
use App\Models\Suggestion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SuggestionResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static function cmsModule(): ?string
    {
        return 'suggestions';
    }

    protected static ?string $model = Suggestion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;
    protected static ?string $modelLabel = 'Góp ý ứng dụng';
    protected static ?string $pluralModelLabel = 'Góp ý ứng dụng';
    protected static ?string $navigationLabel = 'Góp ý';
    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::FEEDBACK;

    public static function form(Schema $schema): Schema
    {
        return SuggestionForm::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['user'])
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 WHEN status = 'in_progress' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at');
    }

    public static function table(Table $table): Table
    {
        return SuggestionsTable::configure($table);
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
            'index' => ListSuggestions::route('/'),
            'view' => ViewSuggestion::route('/{record}'),
        ];
    }
}

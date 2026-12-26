<?php

namespace App\Filament\Resources\Comments;

use App\Filament\Concerns\AuthorizesCmsPermission;
use App\Filament\Resources\Comments\Pages\ListComments;
use App\Filament\Resources\Comments\Tables\CommentsTable;
use App\Enums\NavigationGroup;
use App\Models\Comment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CommentResource extends Resource
{
    use AuthorizesCmsPermission;

    protected static function cmsModule(): ?string
    {
        return 'comments';
    }


    protected static function cmsViewAnyActions(): array
    {
        return ['view', 'update', 'delete'];
    }

    protected static ?string $model = Comment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::FEEDBACK;

    protected static ?string $modelLabel = 'Bình luận';

    protected static ?string $pluralModelLabel = 'Bình luận';

    protected static ?string $navigationLabel = 'Bình luận';

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['user', 'audio'])
            ->withCount('reports')
            ->latest('created_at');
    }

    public static function table(Table $table): Table
    {
        return CommentsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return static::cmsAllows('update');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListComments::route('/'),
        ];
    }
}

<?php

namespace App\Filament\Resources\Suggestions\Tables;

use App\Filament\Resources\Suggestions\SuggestionResource;
use App\Filament\Support\CmsEntityUrls;
use App\Models\Suggestion;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SuggestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Suggestion $record): string => SuggestionResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->sortable()
                    ->color(fn (Suggestion $record): string => $record->statusBadgeTone())
                    ->formatStateUsing(fn (Suggestion $record): string => $record->statusLabel()),
                TextColumn::make('user.name')
                    ->label('Người gửi')
                    ->searchable()
                    ->url(fn (Suggestion $record): ?string => CmsEntityUrls::user($record->user))
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->weight('semibold'),
                TextColumn::make('title')
                    ->label('Tiêu đề')
                    ->searchable()
                    ->wrap()
                    ->limit(40),
                TextColumn::make('content')
                    ->label('Nội dung')
                    ->wrap()
                    ->limit(60)
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Ngày gửi')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'open' => 'Chờ xử lý',
                        'in_progress' => 'Đang xử lý',
                        'closed' => 'Đã đóng',
                    ]),
            ])
            ->actions([
                ViewAction::make()
                    ->label('Xử lý'),
            ])
            ->bulkActions([]);
    }
}

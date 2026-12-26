<?php

namespace App\Filament\Resources\Reports\Tables;

use App\Filament\Resources\Reports\ReportResource;
use App\Filament\Support\CmsEntityUrls;
use App\Models\Report;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Report $record): string => ReportResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->sortable()
                    ->color(fn (Report $record): string => $record->statusBadgeTone())
                    ->formatStateUsing(fn (Report $record): string => $record->statusLabel()),
                TextColumn::make('reportable_type')
                    ->label('Loại')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (Report $record): string => $record->typeLabel()),
                TextColumn::make('reason')
                    ->label('Lý do')
                    ->formatStateUsing(fn (Report $record): string => $record->reasonLabel())
                    ->searchable(),
                TextColumn::make('target_summary')
                    ->label('Nội dung bị báo cáo')
                    ->wrap()
                    ->limit(48)
                    ->getStateUsing(function (Report $record): string {
                        $reportable = $record->reportable;

                        if (! $reportable) {
                            return '—';
                        }

                        return match ($record->typeKey()) {
                            'audio' => (string) ($reportable->title ?? '—'),
                            'comment' => (string) ($reportable->content ?? '—'),
                            'playlist' => (string) ($reportable->name ?? '—'),
                            default => '—',
                        };
                    }),
                TextColumn::make('reporter.name')
                    ->label('Người báo cáo')
                    ->searchable()
                    ->url(fn (Report $record): ?string => CmsEntityUrls::user($record->reporter))
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->weight('semibold'),
                TextColumn::make('reportable.user.name')
                    ->label('Chủ nội dung')
                    ->searchable()
                    ->placeholder('—')
                    ->url(fn (Report $record): ?string => CmsEntityUrls::user($record->reportable?->user))
                    ->openUrlInNewTab()
                    ->color('primary'),
                TextColumn::make('created_at')
                    ->label('Ngày báo cáo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'pending' => 'Đang chờ',
                        'resolved' => 'Đã xử lý',
                        'ignored' => 'Bác bỏ',
                    ]),
                SelectFilter::make('reportable_type')
                    ->label('Loại nội dung')
                    ->options([
                        'audio' => 'Bài nghe',
                        'comment' => 'Bình luận',
                        'playlist' => 'Playlist',
                    ]),
            ])
            ->actions([
                ViewAction::make()
                    ->label('Xử lý'),
            ])
            ->bulkActions([]);
    }
}

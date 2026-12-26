<?php

namespace App\Filament\Resources\ClozeExerciseResource\Pages;

use App\Filament\Pages\CmsResourcePage;
use App\Filament\Resources\ClozeExerciseResource;
use App\Models\Audio;
use Filament\Tables\Table;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Contracts\Support\Htmlable;

class SelectAudio extends CmsResourcePage implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = ClozeExerciseResource::class;

    protected string $view = 'filament.resources.cloze-exercise-resource.pages.select-audio';

    public function getTitle(): string | Htmlable
    {
        return 'Spotify-style: Chọn Audio để bắt đầu';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Audio::query()
                    ->with(['clozeExercises'])
                    ->whereNotNull('current_snapshot_id')
                    ->latest()
            )
            ->contentGrid([
                'md' => 2,
                'xl' => 4,
            ])
            ->recordUrl(null)
            ->columns([
                \Filament\Tables\Columns\Layout\Stack::make([
                    \Filament\Tables\Columns\ImageColumn::make('thumbnail_url')
                        ->defaultImageUrl(fn () => 'https://via.placeholder.com/400x400?text=VuiLe+Audio')
                        ->height('200px')
                        ->width('100%')
                        ->extraAttributes(['class' => 'object-cover']),

                    \Filament\Tables\Columns\Layout\Stack::make([
                        TextColumn::make('title')
                            ->weight('bold')
                            ->size('lg')
                            ->searchable()
                            ->extraAttributes(['class' => 'line-clamp-1 leading-tight mt-1']),

                        TextColumn::make('duration')
                            ->formatStateUsing(fn ($state) => floor($state / 60) . ':' . str_pad($state % 60, 2, '0', STR_PAD_LEFT))
                            ->icon('heroicon-m-clock')
                            ->color('gray')
                            ->size('xs'),

                        \Filament\Tables\Columns\Layout\Grid::make(2)->schema([
                            TextColumn::make('easy_btn')
                                ->label('')
                                ->default(fn (Audio $record) => $record->clozeExercises->where('level', 'easy')->first() ? 'Sửa bài Dễ' : 'Tạo bài Dễ')
                                ->badge()
                                ->color(fn (Audio $record) => $record->clozeExercises->where('level', 'easy')->first() ? 'gray' : 'success')
                                ->alignCenter()
                                ->url(fn (Audio $record) => ClozeExerciseResource::getUrl('create', ['audio_id' => $record->id, 'level' => 'easy']))
                                ->extraAttributes(['class' => 'w-full block text-center py-1']),

                            TextColumn::make('hard_btn')
                                ->label('')
                                ->default(function (Audio $record) {
                                    if ($record->clozeExercises->where('level', 'hard')->first()) {
                                        return 'Sửa bài Khó';
                                    }
                                    if (config('app.require_easy_before_hard', true) && ! $record->clozeExercises->where('level', 'easy')->first()) {
                                        return 'Khóa (Thiếu bài Dễ)';
                                    }

                                    return 'Tạo bài Khó';
                                })
                                ->badge()
                                ->color(function (Audio $record) {
                                    if ($record->clozeExercises->where('level', 'hard')->first()) {
                                        return 'gray';
                                    }
                                    if (config('app.require_easy_before_hard', true) && ! $record->clozeExercises->where('level', 'easy')->first()) {
                                        return 'danger';
                                    }

                                    return 'danger';
                                })
                                ->alignCenter()
                                ->url(function (Audio $record) {
                                    if (config('app.require_easy_before_hard', true) && ! $record->clozeExercises->where('level', 'easy')->first()) {
                                        return null;
                                    }

                                    return ClozeExerciseResource::getUrl('create', ['audio_id' => $record->id, 'level' => 'hard']);
                                })
                                ->tooltip(function (Audio $record) {
                                    if (config('app.require_easy_before_hard', true) && ! $record->clozeExercises->where('level', 'easy')->first()) {
                                        return 'Cần tạo bài dễ trước';
                                    }

                                    return null;
                                })
                                ->extraAttributes(fn (Audio $record) => [
                                    'class' => 'w-full block text-center py-1 ' .
                                        (config('app.require_easy_before_hard', true) && ! $record->clozeExercises->where('level', 'easy')->first() ? 'opacity-50 cursor-not-allowed' : ''),
                                ]),
                        ])->extraAttributes(['class' => 'mt-4']),
                    ])->space(1)->extraAttributes(['class' => 'p-4']),
                ])->extraAttributes(['class' => 'bg-white dark:bg-gray-800 rounded-2xl shadow-sm hover:shadow-md transition-all border dark:border-gray-700 overflow-hidden']),
            ])
            ->actions([])
            ->emptyStateHeading('Chọn một Audio')
            ->emptyStateDescription('Click vào card để bắt đầu tạo bài tập.');
    }
}

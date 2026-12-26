<?php

namespace App\Filament\Resources\AudioTopics\Pages;

use App\Filament\Resources\AudioCategories\AudioCategoryResource;
use App\Filament\Resources\AudioDifficulties\AudioDifficultyResource;
use App\Filament\Resources\AudioSources\AudioSourceResource;
use App\Filament\Resources\AudioTags\AudioTagResource;
use App\Filament\Resources\AudioTopics\AudioTopicResource;
use App\Filament\Support\CmsCatalogDeleteGuard;
use App\Models\AudioCategory;
use App\Models\AudioDifficulty;
use App\Models\AudioSource;
use App\Models\AudioTag;
use App\Models\AudioTopic;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

class ListAudioTopics extends ListRecords
{
    protected static string $resource = AudioTopicResource::class;


    private const TAB_RESOURCES = [
        'topics'       => AudioTopicResource::class,
        'categories'   => AudioCategoryResource::class,
        'sources'      => AudioSourceResource::class,
        'difficulties' => AudioDifficultyResource::class,
        'tags'         => AudioTagResource::class,
    ];

    private function activeExploreTab(): string
    {
        $tab = $this->activeTab ?? 'topics';

        return array_key_exists($tab, self::TAB_RESOURCES) ? $tab : 'topics';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Khám phá';
    }

    public function getTabs(): array
    {
        return [
            'topics' => Tab::make('Chủ đề')
                ->icon('heroicon-o-squares-2x2')
                ->badge(fn (): int => AudioTopic::query()->count()),
            'categories' => Tab::make('Thể loại')
                ->icon('heroicon-o-rectangle-stack')
                ->badge(fn (): int => AudioCategory::query()->count()),
            'sources' => Tab::make('Nguồn')
                ->icon('heroicon-o-globe-alt')
                ->badge(fn (): int => AudioSource::query()->count()),
            'difficulties' => Tab::make('Độ khó')
                ->icon('heroicon-o-chart-bar')
                ->badge(fn (): int => AudioDifficulty::query()->count()),
            'tags' => Tab::make('Thẻ lọc')
                ->icon('heroicon-o-tag')
                ->badge(fn (): int => AudioTag::query()->whereIn('type', AudioTag::FILTER_TYPES)->count()),
        ];
    }

    public function getTabsContentComponent(): Component
    {
        return parent::getTabsContentComponent()->scrollable();
    }

    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        $this->isTableReordering = false;
        $this->resetTable();
    }

    public function getSubheading(): ?string
    {
        return match ($this->activeExploreTab()) {
            'categories' => 'Quản lý thể loại bài (Tin tức, Hội thoại…) — dùng khi tạo bài và lọc trên app.',
            'sources' => 'Quản lý nguồn phát hành (BBC, VOA, VuiLe Original…).',
            'difficulties' => 'Quản lý mức độ khó (Dễ, Khó).',
            'tags' => 'Thẻ lọc cố định 4 nhóm: Giọng, Kỳ thi, Tốc độ, Thời lượng — hiển thị trên tab Khám phá.',
            default => $this->isTableReordering()
                ? 'Kéo thả biểu tượng ≡ ở đầu mỗi dòng để đổi thứ tự tile. Bấm「Xong」khi hoàn tất.'
                : 'Quản lý chủ đề tile có ảnh trên tab Khám phá. Bấm「Sắp xếp thứ tự」để kéo thả.',
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleReorder')
                ->label(fn (): string => $this->isTableReordering() ? 'Xong' : 'Sắp xếp thứ tự')
                ->icon(fn (): string => $this->isTableReordering() ? 'heroicon-o-check' : 'heroicon-o-bars-arrow-up')
                ->color(fn (): string => $this->isTableReordering() ? 'success' : 'gray')
                ->button()
                ->visible(fn (): bool => $this->activeExploreTab() === 'topics'
                    && AudioTopicResource::cmsAllows('update'))
                ->action(fn (): mixed => $this->toggleTableReordering()),
            Action::make('create')
                ->label(fn (): string => match ($this->activeExploreTab()) {
                    'categories' => 'Tạo thể loại',
                    'sources' => 'Tạo nguồn',
                    'difficulties' => 'Tạo độ khó',
                    'tags' => 'Tạo thẻ lọc',
                    default => 'Tạo chủ đề',
                })
                ->icon('heroicon-m-plus')
                ->color('primary')
                ->button()
                ->url(fn (): string => self::TAB_RESOURCES[$this->activeExploreTab()]::getUrl('create'))
                ->visible(fn (): bool => self::TAB_RESOURCES[$this->activeExploreTab()]::cmsAllows('create')),
        ];
    }

    protected function getTableQuery(): Builder | Relation | null
    {
        return match ($this->activeExploreTab()) {
            'categories' => AudioCategory::query()->withCount('audios'),
            'sources' => AudioSource::query()->withCount('audios'),
            'difficulties' => AudioDifficulty::query()->withCount('audios'),
            'tags' => AudioTag::query()->whereIn('type', AudioTag::FILTER_TYPES)->withCount('audios'),
            default => AudioTopic::query()->withCount('audios'),
        };
    }

    protected function makeTable(): Table
    {
        $tab = $this->activeExploreTab();
        $resourceClass = self::TAB_RESOURCES[$tab];

        $table = $this->makeBaseTable()
            ->query(fn (): Builder => $this->getTableQuery())
            ->modifyQueryUsing($this->modifyQueryWithActiveTab(...))
            ->recordUrl(fn (Model $record): string => $resourceClass::getUrl('edit', ['record' => $record]));

        $resourceClass::configureTable($table);

        $entityLabel = match ($tab) {
            'categories' => 'thể loại',
            'sources' => 'nguồn phát hành',
            'difficulties' => 'độ khó',
            'tags' => 'thẻ lọc',
            default => 'chủ đề',
        };

        $table
            ->headerActions([])
            ->emptyStateActions([])
            ->recordActions([
                EditAction::make()
                    ->url(fn (Model $record): string => $resourceClass::getUrl('edit', ['record' => $record])),
                CmsCatalogDeleteGuard::deleteAction($entityLabel),
            ]);

        if ($tab === 'topics') {
            $table
                ->reorderable('sort_order')
                ->authorizeReorder(fn (): bool => AudioTopicResource::cmsAllows('update'))
                ->reorderRecordsTriggerAction(fn (Action $action) => $action->hidden())
                ->paginatedWhileReordering(false);
        } else {
            $table
                ->reorderable(null)
                ->defaultSort(match ($tab) {
                    'difficulties' => 'level',
                    'tags' => 'type',
                    default => 'name',
                });
        }

        return $table;
    }
}

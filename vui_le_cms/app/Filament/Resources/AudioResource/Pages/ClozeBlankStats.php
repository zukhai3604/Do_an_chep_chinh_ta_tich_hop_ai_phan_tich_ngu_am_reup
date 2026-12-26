<?php

namespace App\Filament\Resources\AudioResource\Pages;

use App\Filament\Pages\CmsResourcePage;
use App\Filament\Resources\AudioResource;
use App\Services\Cloze\AudioClozeBlankStatsService;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

class ClozeBlankStats extends CmsResourcePage
{
    use InteractsWithRecord;

    protected static string $resource = AudioResource::class;

    protected string $view = 'filament.resources.audio-resource.pages.cloze-blank-stats';


    public Collection $rows;

    public array $summary = [];

    #[Url(as: 'sort')]
    public string $sortBy = AudioClozeBlankStatsService::SORT_WRONG_DESC;

    public function mount(int | string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->sortBy = AudioClozeBlankStatsService::normalizeSort($this->sortBy);
        $this->loadStats();
    }

    public function updatedSortBy(): void
    {
        $this->sortBy = AudioClozeBlankStatsService::normalizeSort($this->sortBy);
        $this->loadStats();
    }

    public function getTitle(): string
    {
        return 'Thống kê từ hay sai';
    }

    public function getSubheading(): ?string
    {
        return $this->record->title;
    }

    protected function customBackUrl(): ?string
    {
        return AudioResource::getUrl('edit', ['record' => $this->record]);
    }

    protected function customBackLabel(): ?string
    {
        return 'Quay lại bài nghe';
    }

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    protected function loadStats(): void
    {
        $service = app(AudioClozeBlankStatsService::class);
        $this->summary = $service->summaryForAudioAllExercises($this->record->id, wrongOnly: true);
        $this->rows = $service->detailedRowsForAudioAllExercises(
            $this->record->id,
            null,
            $this->sortBy,
            wrongOnly: true,
        );
    }
}

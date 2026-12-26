<?php

namespace App\Services\Analytics;

use App\Filament\Resources\AudioResource;
use App\Filament\Resources\Reports\ReportResource;
use App\Filament\Resources\Suggestions\SuggestionResource;
use App\Models\Audio;
use App\Models\Report;
use App\Models\Suggestion;
use Illuminate\Support\Facades\Cache;

final class OperationalAlertsService
{
    private const CACHE_TTL = 120;


    public function getSummary(): array
    {
        return Cache::remember('analytics:operational_alerts', self::CACHE_TTL, function (): array {
            return [
                'pending_audios' => Audio::query()->where('status', 'pending')->count(),
                'pending_reports' => Report::query()->where('status', 'pending')->count(),
                'open_suggestions' => Suggestion::query()
                    ->whereIn('status', ['open', 'in_progress'])
                    ->count(),
                'audios_url' => AudioResource::getUrl('index'),
                'reports_url' => ReportResource::getUrl('index'),
                'suggestions_url' => SuggestionResource::getUrl('index'),
            ];
        });
    }
}

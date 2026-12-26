<?php

namespace App\Filament\Resources\Reports\Schemas;

use App\Filament\Resources\Reports\ReportResource;
use App\Filament\Support\FeedbackReviewRenderer;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Schema;

class ReportForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Placeholder::make('feedback_review')
                    ->hiddenLabel()
                    ->content(fn ($record) => FeedbackReviewRenderer::report(
                        $record,
                        ReportResource::cmsAllows('update'),
                    ))
                    ->columnSpanFull()
                    ->extraAttributes(['class' => 'cms-cloze-review-shell']),
            ]);
    }
}

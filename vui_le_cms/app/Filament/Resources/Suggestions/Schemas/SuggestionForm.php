<?php

namespace App\Filament\Resources\Suggestions\Schemas;

use App\Filament\Resources\Suggestions\SuggestionResource;
use App\Filament\Support\FeedbackReviewRenderer;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Schema;

class SuggestionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Placeholder::make('feedback_review')
                    ->hiddenLabel()
                    ->html()
                    ->content(fn ($record) => FeedbackReviewRenderer::suggestion(
                        $record,
                        SuggestionResource::cmsAllows('update'),
                    ))
                    ->columnSpanFull()
                    ->extraAttributes(['class' => 'cms-cloze-review-shell']),
            ]);
    }
}

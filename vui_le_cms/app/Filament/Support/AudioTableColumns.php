<?php

namespace App\Filament\Support;

use App\Models\Audio;
use Filament\Tables\Columns\ImageColumn;

class AudioTableColumns
{
    public static function thumbnail(int $size = 56): ImageColumn
    {
        return ImageColumn::make('thumbnail_display')
            ->label('Ảnh bìa')
            ->circular(false)
            ->square()
            ->imageSize($size)
            ->checkFileExistence(false)
            ->defaultImageUrl(CmsEntityUrls::audioThumbnailPlaceholder())
            ->extraImgAttributes(['class' => 'cms-audio-table-thumb'])
            ->state(fn (Audio $record): ?string => CmsEntityUrls::audioThumbnailUrl($record))
            ->url(fn (Audio $record): ?string => CmsEntityUrls::audio($record));
    }
}

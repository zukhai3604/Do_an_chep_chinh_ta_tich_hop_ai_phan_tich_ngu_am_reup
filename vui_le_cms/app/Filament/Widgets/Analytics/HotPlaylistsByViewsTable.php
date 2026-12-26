<?php

namespace App\Filament\Widgets\Analytics;

class HotPlaylistsByViewsTable extends TopPlaylistsTable
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = true;

    protected static ?string $heading = 'Playlist — lượt mở';

    protected int|string|array $columnSpan = 1;

    protected int $rowLimit = 10;

    protected string $mode = 'views';
}

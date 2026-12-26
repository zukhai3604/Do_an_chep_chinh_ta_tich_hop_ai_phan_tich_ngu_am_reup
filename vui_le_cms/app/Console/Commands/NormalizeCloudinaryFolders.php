<?php

namespace App\Console\Commands;

use App\Models\Audio;
use App\Models\AudioTopic;
use App\Models\Banner;
use App\Models\Playlist;
use App\Models\User;
use App\Services\Media\CloudinaryMediaService;
use Illuminate\Console\Command;

class NormalizeCloudinaryFolders extends Command
{
    protected $signature = 'media:normalize-cloudinary-folders';

    protected $description = 'Move CMS media on Cloudinary into standard vuile/* folders (audios/files, audios/thumbnails, …)';

    public function handle(CloudinaryMediaService $media): int
    {
        $moved = 0;

        $models = [
            Audio::query()
                ->withTrashed()
                ->where(function ($q) {
                    $q->whereNotNull('audio_public_id')->orWhereNotNull('thumbnail_public_id');
                })
                ->cursor(),
            AudioTopic::query()->whereNotNull('cover_public_id')->cursor(),
            Playlist::query()->whereNotNull('cover_public_id')->cursor(),
            Banner::query()->whereNotNull('image_public_id')->cursor(),
            User::query()->whereNotNull('avatar_public_id')->cursor(),
        ];

        foreach ($models as $cursor) {
            foreach ($cursor as $record) {
                try {
                    $before = $this->snapshotPaths($record);
                    $media->normalizeRegisteredAssets($record);
                    $record->refresh();
                    $after = $this->snapshotPaths($record);

                    if ($before !== $after) {
                        $moved++;
                        $this->line("  • {$this->labelFor($record)}");
                        foreach ($before as $column => $path) {
                            if (($after[$column] ?? null) !== $path) {
                                $this->line("      {$column}: {$path} → {$after[$column]}");
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    $this->warn("  ✗ {$this->labelFor($record)}: {$e->getMessage()}");
                }
            }
        }

        $this->info("Normalized {$moved} record(s).");

        return self::SUCCESS;
    }

    private function labelFor(object $record): string
    {
        return match (true) {
            $record instanceof Audio => "Audio #{$record->id} — {$record->title}",
            $record instanceof AudioTopic => "Topic #{$record->id} — {$record->name}",
            $record instanceof Playlist => "Playlist #{$record->id} — {$record->title}",
            $record instanceof Banner => "Banner #{$record->id}",
            $record instanceof User => "User #{$record->id} — {$record->email}",
            default => get_class($record) . " #{$record->id}",
        };
    }


    private function snapshotPaths(object $record): array
    {
        $paths = [];

        foreach (['audio_public_id', 'thumbnail_public_id', 'cover_public_id', 'image_public_id', 'avatar_public_id'] as $column) {
            if (isset($record->{$column})) {
                $paths[$column] = $record->{$column};
            }
        }

        return $paths;
    }
}

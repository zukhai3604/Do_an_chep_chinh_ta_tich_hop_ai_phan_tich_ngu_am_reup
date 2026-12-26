<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\AudioSnapshot;
use Exception;
use Illuminate\Support\Facades\DB;


class AudioPublishService
{

    public function publish(Audio $audio): AudioSnapshot
    {
        $startTime = microtime(true);
        $result = DB::transaction(function () use ($audio) {
            $script = $audio->currentScript;

            if (!$script) {
                throw new Exception("Cannot publish: Audio has no current script.");
            }

            $sourceText = $script->content;
            $tokens = $this->buildInitialTokensFromText($sourceText);

            $publisher = app(\App\Services\Audio\SnapshotPublisher::class);
            $snapshot = $publisher->generateDraft($audio, $sourceText, $tokens);
            $publisher->promoteToPublished($snapshot);

            DB::afterCommit(function () use ($audio, $snapshot) {
                event(new \App\Events\SnapshotSwitched($audio, $snapshot));
                event(new \App\Events\SnapshotPublished($snapshot));
            });

            $script->update(['status' => 'published']);

            return $snapshot;
        });

        $duration = microtime(true) - $startTime;
        \Illuminate\Support\Facades\Log::info("Snapshot publish latency: {$duration}s", [
            'audio_id' => $audio->id,
            'metric' => 'snapshot_publish_latency_sec',
            'value' => $duration
        ]);

        return $result;
    }


    public function generateDraftSnapshot(Audio $audio): AudioSnapshot
    {
        return DB::transaction(function () use ($audio) {
            $script = $audio->currentScript;

            if (!$script) {
                throw new Exception("Cannot generate draft snapshot: Audio has no current script.");
            }

            $sourceText = $script->content;
            $tokens = $this->buildInitialTokensFromText($sourceText);

            $publisher = app(\App\Services\Audio\SnapshotPublisher::class);

            return $publisher->generateDraft($audio, $sourceText, $tokens);
        });
    }


    private function buildInitialTokensFromText(string $sourceText): array
    {
        $rawWords = preg_split('/(\s+)/u', $sourceText, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $tokens = [];
        $wordCounter = 0;

        foreach ($rawWords as $rawWord) {
            if (trim($rawWord) === '' && !str_contains($rawWord, "\n")) {
                continue;
            }

            if (str_contains($rawWord, "\n")) {
                $newlinesCount = substr_count($rawWord, "\n");
                for ($i = 0; $i < $newlinesCount; $i++) {
                    $tokens[] = [
                        'id' => 'nl_' . $wordCounter++,
                        'o' => "\n",
                        't' => "\n",
                    ];
                }
                continue;
            }

            $tokens[] = [
                'id' => 'w_' . $wordCounter++,
                'o' => $rawWord,
                't' => Audio::hardenNormalize($rawWord),
            ];
        }

        return $tokens;
    }
}

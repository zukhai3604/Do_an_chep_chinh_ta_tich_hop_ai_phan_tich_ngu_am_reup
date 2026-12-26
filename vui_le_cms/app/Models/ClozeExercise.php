<?php

namespace App\Models;

use App\Support\Cloze\ClozeLevel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClozeExercise extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected static function boot()
    {
        parent::boot();

        static::updating(function ($model) {
            if ($model->isDirty('audio_snapshot_id') && $model->getOriginal('audio_snapshot_id') !== null) {
                throw new \InvalidArgumentException('Hệ thống từ chối: Bản chụp của bài tập điền từ là bất biến sau khi đã tạo.');
            }
        });
    }

    public const DEFAULT_LEVEL = ClozeLevel::EASY;

    protected $table = 'cloze_exercises';
    protected $fillable = [
        'audio_id',
        'audio_snapshot_id',
        'frozen_tokens',
        'masked_text',
        'blank_map',
        'snapshot_version',
        'total_attempts',
        'creator_id',
    ];

    protected $casts = [
        'audio_snapshot_id' => 'string',
        'frozen_tokens' => 'array',
        'masked_text' => 'array',
        'blank_map' => 'array',
        'snapshot_version' => 'integer',
        'total_attempts' => 'integer',
    ];


    public function getCachedMaskedText(string $level): string
    {
        $map = ClozeLevel::normalizeMaskedTextMap($this->masked_text ?? []);

        return $map[ClozeLevel::normalize($level)] ?? '';
    }


    public function generateMaskedTextForLevel(string $level): string
    {
        $snapshot = $this->audioSnapshot;
        if (!$snapshot) return '';

        $tokenData = collect($this->frozen_tokens ?? $snapshot->getCachedTokens());
        $blankMap = ClozeLevel::normalizeBlankMap($this->blank_map ?? []);
        $level = ClozeLevel::normalize($level);
        $blankWordIds = $blankMap[$level] ?? [];
        $originalWords = $tokenData->pluck('o')->toArray();

        foreach ($originalWords as $index => $word) {
            if (in_array((int)$index, $blankWordIds)) {
                if (preg_match('/^(.*?)([.,!?;:]+)$/', $word, $matches)) {
                    $originalWords[$index] = "[blank]" . $matches[2];
                } else {
                    $originalWords[$index] = "[blank]";
                }
            }
        }

        return str_replace(' \n ', "\n", implode(' ', $originalWords));
    }

    public function audioSnapshot(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(AudioSnapshot::class, 'audio_snapshot_id');
    }

    public function audio(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Audio::class, 'audio_id');
    }

    public function attempts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClozeAttempt::class, 'cloze_exercise_id');
    }

    public function userProgress(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UserClozeProgress::class, 'exercise_id');
    }


    public function updateAggregatedStats(float $newAccuracy): void
    {
        $this->increment('total_attempts');
    }


    public function isOutOfSyncWithSnapshot(): bool
    {
        $snapshot = $this->audioSnapshot;
        if (!$snapshot) {
            return false;
        }

        $currentCores = $this->wordCoresFromSnapshot($snapshot);
        $frozenCores = $this->wordCoresFromFrozen($this->frozen_tokens ?? []);

        if ($currentCores !== $frozenCores) {
            return true;
        }

        $tokenCount = count($currentCores);
        $blankMap = ClozeLevel::normalizeBlankMap($this->blank_map ?? []);
        $blankIndexes = array_merge($blankMap[ClozeLevel::EASY], $blankMap[ClozeLevel::HARD]);

        foreach ($blankIndexes as $idx) {
            if ($idx < 0 || $idx >= $tokenCount) {
                return true;
            }
        }

        return false;
    }


    private function wordCoresFromSnapshot(AudioSnapshot $snapshot): array
    {
        return array_map(
            fn (array $token) => $this->extractTokenCore((string) ($token['word'] ?? $token['core'] ?? '')),
            $snapshot->getNormalizedTokens()
        );
    }


    private function wordCoresFromFrozen(array $frozen): array
    {
        if (isset($frozen['o']) && is_array($frozen['o'])) {
            return array_map(
                fn ($word) => $this->extractTokenCore((string) $word),
                $frozen['o']
            );
        }

        $cores = [];
        foreach ($frozen as $token) {
            if (! is_array($token)) {
                continue;
            }

            $cores[] = $this->extractTokenCore((string) ($token['word'] ?? $token['o'] ?? ''));
        }

        return $cores;
    }

    private function extractTokenCore(string $word): string
    {
        preg_match('/^([\p{P}\p{S}]*)(.*?)([\p{P}\p{S}]*)$/u', $word, $matches);

        return (string) ($matches[2] ?? $word);
    }
}

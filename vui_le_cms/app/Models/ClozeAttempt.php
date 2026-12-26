<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

use App\Support\Cloze\ClozeLevel;

class ClozeAttempt extends Model
{
    use HasFactory, HasUuids, Prunable;


    public function prunable()
    {
        return static::where('created_at', '<=', now()->subDays(90));
    }

    protected $table = 'cloze_attempts';

    protected $fillable = [
        'user_id',
        'cloze_exercise_id',
        'audio_snapshot_id',
        'level',
        'accuracy_score',
        'wrong_indexes',
        'answers_json',
        'completed_at',
        'blank_stats_recorded_at',
    ];

    protected $casts = [
        'accuracy_score' => 'decimal:2',
        'wrong_indexes'  => 'array',
        'answers_json'   => 'array',
        'completed_at'   => 'datetime',
        'blank_stats_recorded_at' => 'datetime',
    ];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function exercise(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ClozeExercise::class, 'cloze_exercise_id');
    }

    public function getTotalWordsAttribute(): int
    {
        if ($this->exercise) {
            $blankMap = ClozeLevel::normalizeBlankMap($this->exercise->blank_map ?? []);
            $level = ClozeLevel::normalize($this->level);
            if (isset($blankMap[$level])) {
                return count($blankMap[$level]);
            }
        }

        $wrongCount = is_array($this->wrong_indexes) ? count($this->wrong_indexes) : 0;
        $answersCount = is_array($this->answers_json) ? count($this->answers_json) : 0;
        return max($wrongCount, $answersCount);
    }

    public function getCorrectWordsAttribute(): int
    {
        $total = $this->total_words;
        $wrong = is_array($this->wrong_indexes) ? count($this->wrong_indexes) : 0;
        return max(0, $total - $wrong);
    }

    public function audioSnapshot(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(AudioSnapshot::class, 'audio_snapshot_id');
    }

    public function aiFeedbacks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AttemptAiFeedback::class, 'attempt_id');
    }
}

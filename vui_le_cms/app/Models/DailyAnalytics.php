<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyAnalytics extends Model
{
    protected $table = 'daily_analytics';

    protected $fillable = [
        'audio_id',
        'date',
        'hour',
        'plays',
        'unique_listeners',
        'cloze_attempts',
        'cloze_completions',
        'unique_learners',
        'attempt_count',
        'total_accuracy_score',
        'total_wrong_answers',
        'retry_count',
    ];

    protected $casts = [
        'date'  => 'date',
        'hour'  => 'integer',
        'plays' => 'integer',
        'unique_listeners'     => 'integer',
        'cloze_attempts'       => 'integer',
        'cloze_completions'    => 'integer',
        'unique_learners'      => 'integer',
        'attempt_count'        => 'integer',
        'total_accuracy_score' => 'integer',
        'total_wrong_answers'  => 'integer',
        'retry_count'          => 'integer',
    ];


    public function getAvgAccuracyAttribute(): float
    {
        if ($this->attempt_count === 0) return 0;
        return round($this->total_accuracy_score / $this->attempt_count, 2);
    }

    public function audio(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Audio::class, 'audio_id');
    }
}

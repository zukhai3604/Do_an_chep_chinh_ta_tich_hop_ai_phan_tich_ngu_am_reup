<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClozeBlankStatistic extends Model
{
    protected $table = 'cloze_blank_statistics';

    protected $fillable = [
        'audio_id',
        'cloze_exercise_id',
        'blank_index',
        'correct_answer',
        'attempt_count',
        'wrong_count',
        'success_rate',
    ];

    protected $casts = [
        'blank_index'    => 'integer',
        'attempt_count'  => 'integer',
        'wrong_count'    => 'integer',
        'success_rate'   => 'decimal:2',
    ];

    public function audio(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Audio::class, 'audio_id');
    }

    public function exercise(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ClozeExercise::class, 'cloze_exercise_id');
    }


    public function refreshSuccessRate(): void
    {
        $this->success_rate = $this->attempt_count > 0
            ? round((($this->attempt_count - $this->wrong_count) / $this->attempt_count) * 100, 2)
            : 100.00;
        $this->save();
    }
}

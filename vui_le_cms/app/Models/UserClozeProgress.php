<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class UserClozeProgress extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'user_cloze_progress';

    protected $fillable = [
        'user_id',
        'exercise_id',
        'draft_answers',
        'current_blank_index',
        'level',
        'started_at',
    ];

    protected $casts = [
        'draft_answers'      => 'array',
        'started_at'         => 'datetime',
        'current_blank_index'=> 'integer',
    ];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function exercise(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ClozeExercise::class, 'exercise_id');
    }
}
